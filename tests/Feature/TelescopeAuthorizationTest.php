<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TelescopeAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_users_with_telescope_access_pass_the_gate(): void
    {
        $user = User::factory()->create();

        $this->assertFalse(Gate::forUser($user)->allows('viewTelescope'));

        $authorizedUser = User::factory()->create();
        $this->grantAccess($authorizedUser, ['telescope.view']);

        $this->assertTrue(Gate::forUser($authorizedUser)->allows('viewTelescope'));
    }
}
