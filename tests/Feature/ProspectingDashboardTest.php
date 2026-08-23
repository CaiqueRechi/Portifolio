<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Rechi\Prospect\Enums\LeadStatus;
use Rechi\Prospect\Jobs\DiscoverCompaniesJob;
use Rechi\Prospect\Models\Company;
use Rechi\Prospect\Models\Lead;
use Rechi\Prospect\Models\LeadSignal;
use Rechi\Prospect\Models\ProspectingSearch;
use Tests\TestCase;

class ProspectingDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_can_open_the_prospecting_list(): void
    {
        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);
        $company = Company::query()->create([
            'name' => 'Acme Logística',
            'city' => 'Curitiba',
            'state' => 'PR',
            'source' => 'manual_seed',
        ]);
        Lead::query()->create([
            'company_id' => $company->id,
            'status' => LeadStatus::Qualified,
            'score' => 75,
        ]);

        $this->actingAs($viewer)
            ->get('/admin/prospecting')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/prospecting/index')
                ->where('metrics.total', 1)
                ->where('leads.data.0.companyName', 'Acme Logística')
                ->where('leads.data.0.score', 75));
    }

    public function test_list_filters_by_company_and_status(): void
    {
        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);
        $matchingCompany = Company::query()->create(['name' => 'Alpha Indústria', 'source' => 'manual_seed']);
        $otherCompany = Company::query()->create(['name' => 'Beta Comércio', 'source' => 'manual_seed']);
        Lead::query()->create(['company_id' => $matchingCompany->id, 'status' => LeadStatus::Qualified, 'score' => 80]);
        Lead::query()->create(['company_id' => $otherCompany->id, 'status' => LeadStatus::New, 'score' => 10]);

        $this->actingAs($viewer)
            ->get('/admin/prospecting?search=Alpha&status=QUALIFIED')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('leads.data', 1)
                ->where('leads.data.0.companyName', 'Alpha Indústria'));
    }

    public function test_user_without_access_cannot_open_prospecting_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin/prospecting')
            ->assertForbidden();
    }

    public function test_viewer_can_open_a_lead_analysis(): void
    {
        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);
        $company = Company::query()->create([
            'name' => 'Gamma Transportes',
            'website_domain' => 'gamma.test',
            'source' => 'manual_seed',
        ]);
        $lead = Lead::query()->create([
            'company_id' => $company->id,
            'status' => LeadStatus::Analyzed,
            'score' => 50,
            'score_reasons' => [[
                'key' => 'site_offline',
                'label' => 'Site offline',
                'category' => 'technical',
                'weight' => 50,
                'evidence' => ['url' => 'https://gamma.test'],
            ]],
        ]);
        LeadSignal::query()->create([
            'lead_id' => $lead->id,
            'key' => 'site_offline',
            'label' => 'Site offline',
            'category' => 'technical',
            'weight' => 50,
            'observed_at' => now(),
        ]);

        $this->actingAs($viewer)
            ->get("/admin/prospecting/{$lead->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/prospecting/show')
                ->where('lead.company.name', 'Gamma Transportes')
                ->where('lead.signals.0.label', 'Site offline')
                ->where('lead.scoreReasons.0', 'Site offline')
                ->where('lead.score', 50));
    }

    public function test_manager_can_create_an_openstreetmap_search(): void
    {
        $manager = User::factory()->create();
        $this->grantAccess($manager, ['prospecting.view', 'prospecting.manage']);

        $this->actingAs($manager)
            ->post('/admin/prospecting/searches', [
                'name' => 'Indústrias de Curitiba',
                'segment' => 'Indústria',
                'city' => 'Curitiba',
                'state' => 'pr',
                'queries' => ['indústria', 'logística'],
                'dailyLimit' => 10,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('prospecting_searches', [
            'name' => 'Indústrias de Curitiba',
            'state' => 'PR',
            'daily_limit' => 10,
            'enabled' => true,
        ]);
        $this->assertSame(
            ['openstreetmap'],
            ProspectingSearch::query()->firstOrFail()->providers,
        );
    }

    public function test_manager_can_queue_discovery_once_per_cooldown(): void
    {
        Queue::fake();
        $manager = User::factory()->create();
        $this->grantAccess($manager, ['prospecting.view', 'prospecting.manage']);
        $search = ProspectingSearch::query()->create([
            'name' => 'Transportadoras',
            'segment' => 'Logística',
            'city' => 'Curitiba',
            'state' => 'PR',
            'queries' => ['transportadora'],
            'providers' => ['openstreetmap'],
            'daily_limit' => 10,
            'enabled' => true,
        ]);

        $this->actingAs($manager)
            ->post("/admin/prospecting/searches/{$search->id}/run")
            ->assertRedirect();
        $this->actingAs($manager)
            ->post("/admin/prospecting/searches/{$search->id}/run")
            ->assertSessionHasErrors('search');

        Queue::assertPushed(DiscoverCompaniesJob::class, 1);
    }

    public function test_viewer_cannot_manage_prospecting_searches(): void
    {
        $viewer = User::factory()->create();
        $this->grantAccess($viewer, ['prospecting.view']);

        $this->actingAs($viewer)
            ->post('/admin/prospecting/searches', [
                'name' => 'Busca bloqueada',
                'segment' => 'Indústria',
                'city' => 'Curitiba',
                'state' => 'PR',
                'queries' => ['indústria'],
                'dailyLimit' => 10,
            ])
            ->assertForbidden();
    }
}
