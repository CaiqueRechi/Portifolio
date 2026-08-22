<?php

namespace Tests\Feature;

use App\Models\DeviceProfile;
use App\Models\ManagedDevice;
use App\Services\DeviceManagement\DeviceIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class DeviceConfigurationApiTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKeyPem;

    private string $publicKeyPem;

    protected function setUp(): void
    {
        parent::setUp();

        $opensslOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $localOpenSslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';

        if (is_file($localOpenSslConfig)) {
            $opensslOptions['config'] = $localOpenSslConfig;
        }

        $keyPair = openssl_pkey_new($opensslOptions);

        if ($keyPair === false || ! openssl_pkey_export($keyPair, $privateKeyPem, null, $opensslOptions)) {
            throw new RuntimeException('Unable to generate the test RSA private key.');
        }

        $details = openssl_pkey_get_details($keyPair);

        if ($details === false) {
            throw new RuntimeException('Unable to extract the test RSA public key.');
        }

        $this->privateKeyPem = $privateKeyPem;
        $this->publicKeyPem = $details['key'];

        config()->set([
            'device-management.device_lookup_key' => 'base64:'.base64_encode(random_bytes(32)),
            'device-management.jwt.private_key_base64' => base64_encode($this->privateKeyPem),
            'device-management.jwt.private_key_path' => null,
            'device-management.jwt.private_key_passphrase' => null,
            'device-management.jwt.issuer' => 'rechi-mdm-api',
            'device-management.jwt.audience' => 'rechi-mdm-device',
            'device-management.jwt.ttl_seconds' => 300,
        ]);
    }

    public function test_unknown_revoked_and_inactive_devices_fail_closed(): void
    {
        $unknownId = strtolower((string) Str::uuid());

        $this->getJson(route('api.v1.devices.configuration', $unknownId))
            ->assertNotFound();

        $revoked = ManagedDevice::factory()->revoked()->create();
        $this->getJson(route('api.v1.devices.configuration', $revoked->device_uuid))
            ->assertNotFound();

        $inactiveProfile = DeviceProfile::factory()->inactive()->create();
        $inactiveDevice = ManagedDevice::factory()
            ->for($inactiveProfile, 'profile')
            ->create();
        $this->getJson(route('api.v1.devices.configuration', $inactiveDevice->device_uuid))
            ->assertNotFound();
    }

    public function test_http_profile_url_is_allowed_in_device_configuration(): void
    {
        [$profile, $device] = $this->activeDevice('http://portal.example.com/');

        $response = $this->withHeader('Accept', 'application/jwt')
            ->get(route('api.v1.devices.configuration', $device->device_uuid))
            ->assertOk();

        [, $claims] = $this->decodeToken($response->getContent());

        $this->assertSame($profile->config['url'], $claims['url']);
    }

    public function test_bare_profile_domain_is_normalized_in_device_configuration(): void
    {
        [, $device] = $this->activeDevice('portal.example.com');

        $response = $this->withHeader('Accept', 'application/jwt')
            ->get(route('api.v1.devices.configuration', $device->device_uuid))
            ->assertOk();

        [, $claims] = $this->decodeToken($response->getContent());

        $this->assertSame('http://portal.example.com', $claims['url']);
    }

    public function test_tampered_invalid_profile_url_fails_closed(): void
    {
        [$profile, $device] = $this->activeDevice('https://portal.example.com/');

        DeviceProfile::withoutEvents(fn () => $profile->update([
            'config' => ['url' => 'ftp://portal.example.com/'],
        ]));

        $this->get(route('api.v1.devices.configuration', $device->device_uuid))
            ->assertServiceUnavailable()
            ->assertContent('');

        $this->assertNull($device->fresh()->first_connection_date);
    }

    public function test_api_returns_short_lived_rs256_jwt_with_required_claims(): void
    {
        $this->travelTo(Carbon::parse('2026-07-30 12:00:00', 'UTC'));
        [$profile, $device] = $this->activeDevice('https://portal.example.com/');

        $response = $this->withHeader('Accept', 'application/jwt')
            ->get(route('api.v1.devices.configuration', $device->device_uuid))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/jwt')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        [$header, $claims, $signature, $signingInput] = $this->decodeToken($response->getContent());

        $this->assertSame('RS256', $header['alg']);
        $this->assertSame('JWT', $header['typ']);
        $this->assertSame('rechi-mdm-api', $claims['iss']);
        $this->assertSame('rechi-mdm-device', $claims['aud']);
        $this->assertSame($device->device_uuid, $claims['sub']);
        $this->assertSame('2026-07-30', $claims['firstConnectionDate']);
        $this->assertSame($profile->config['url'], $claims['url']);
        $this->assertSame(1785412800, $claims['iat']);
        $this->assertSame($claims['iat'], $claims['nbf']);
        $this->assertSame($claims['iat'] + 300, $claims['exp']);
        $this->assertTrue(Str::isUuid($claims['jti']));
        $this->assertSame(
            1,
            openssl_verify($signingInput, $signature, $this->publicKeyPem, OPENSSL_ALGO_SHA256),
        );

        $device->refresh();
        $this->assertSame('2026-07-30', $device->first_connection_date?->format('Y-m-d'));
        $this->assertSame(hash('sha256', $claims['jti']), $device->last_token_jti_hash);
        $this->assertNotNull($device->last_connected_at);
    }

    public function test_first_connection_date_remains_stable_and_jti_rotates(): void
    {
        $this->travelTo(Carbon::parse('2026-07-30 23:59:00', 'UTC'));
        [, $device] = $this->activeDevice();
        [, $firstClaims] = $this->decodeToken(
            $this->get(route('api.v1.devices.configuration', $device->device_uuid))->getContent(),
        );

        $this->travelTo(Carbon::parse('2026-07-31 00:01:00', 'UTC'));
        [, $secondClaims] = $this->decodeToken(
            $this->get(route('api.v1.devices.configuration', $device->device_uuid))->getContent(),
        );

        $this->assertSame('2026-07-30', $firstClaims['firstConnectionDate']);
        $this->assertSame($firstClaims['firstConnectionDate'], $secondClaims['firstConnectionDate']);
        $this->assertNotSame($firstClaims['jti'], $secondClaims['jti']);
    }

    public function test_missing_signing_key_returns_generic_service_unavailable(): void
    {
        [, $device] = $this->activeDevice();
        config()->set('device-management.jwt.private_key_base64', null);

        $this->get(route('api.v1.devices.configuration', $device->device_uuid))
            ->assertServiceUnavailable()
            ->assertContent('')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertNull($device->refresh()->first_connection_date);
    }

    /** @return array{DeviceProfile, ManagedDevice} */
    private function activeDevice(string $url = 'https://portal.example.com/'): array
    {
        $profile = DeviceProfile::factory()->create([
            'config' => ['url' => $url],
            'is_active' => true,
        ]);
        $deviceId = strtolower((string) Str::uuid());
        $device = ManagedDevice::factory()->for($profile, 'profile')->create([
            'device_uuid' => $deviceId,
            'device_uuid_hash' => app(DeviceIdentifier::class)->blindIndex($deviceId),
        ]);

        return [$profile, $device];
    }

    /**
     * @return array{
     *     0: array<string, mixed>,
     *     1: array<string, mixed>,
     *     2: string,
     *     3: string
     * }
     */
    private function decodeToken(string $token): array
    {
        $parts = explode('.', trim($token));
        $this->assertCount(3, $parts);
        $header = json_decode($this->base64UrlDecode($parts[0]), true, flags: JSON_THROW_ON_ERROR);
        $claims = json_decode($this->base64UrlDecode($parts[1]), true, flags: JSON_THROW_ON_ERROR);

        return [
            $header,
            $claims,
            $this->base64UrlDecode($parts[2]),
            "{$parts[0]}.{$parts[1]}",
        ];
    }

    private function base64UrlDecode(string $value): string
    {
        $padding = (4 - strlen($value) % 4) % 4;
        $decoded = base64_decode(strtr($value.str_repeat('=', $padding), '-_', '+/'), true);
        $this->assertIsString($decoded);

        return $decoded;
    }
}
