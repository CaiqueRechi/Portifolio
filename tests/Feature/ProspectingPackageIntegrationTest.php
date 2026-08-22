<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Rechi\Prospect\Models\Company;
use Tests\TestCase;

class ProspectingPackageIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_package_tables_coexist_with_portfolio_leads(): void
    {
        $this->assertTrue(Schema::hasTable('leads'));
        $this->assertTrue(Schema::hasTable('prospecting_leads'));
        $this->assertTrue(Schema::hasTable('prospecting_companies'));

        Company::query()->create([
            'name' => 'RECHI Test Company',
            'source' => 'manual_seed',
        ]);

        $this->assertDatabaseHas('prospecting_companies', [
            'name' => 'RECHI Test Company',
        ]);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_prospecting_routes_require_authentication_and_read_access(): void
    {
        $this->getJson('/api/prospecting/v1/dashboard')->assertUnauthorized();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/prospecting/v1/dashboard')
            ->assertForbidden();

        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);

        $this->actingAs($viewer)
            ->getJson('/api/prospecting/v1/dashboard')
            ->assertOk();
    }

    public function test_write_routes_require_manage_access(): void
    {
        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);

        $this->actingAs($viewer)
            ->patchJson('/api/prospecting/v1/settings', ['enabled' => false])
            ->assertForbidden();

        $manager = User::factory()->create();
        $this->grantAccess($manager, ['prospecting.manage']);

        $this->actingAs($manager)
            ->patchJson('/api/prospecting/v1/settings', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('enabled', false);
    }
}
