<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Access\AccessManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Rechi\Prospect\Enums\LeadStatus;
use Rechi\Prospect\Jobs\DiscoverCompaniesJob;
use Rechi\Prospect\Models\Lead;
use Rechi\Prospect\Models\ProspectingSearch;

class ProspectingController extends Controller
{
    public function index(Request $request, AccessManager $accessManager): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:'.collect(LeadStatus::cases())->pluck('value')->implode(',')],
            'minimumScore' => ['nullable', 'integer', 'min:0', 'max:500'],
        ]);

        $query = Lead::query()
            ->with(['company', 'search'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->whereHas('company', function (Builder $companyQuery) use ($search): void {
                    $companyQuery->where(function (Builder $matchQuery) use ($search): void {
                        $matchQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('website_domain', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('segment', 'like', "%{$search}%");
                    });
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when(isset($filters['minimumScore']), fn (Builder $query): Builder => $query->where('score', '>=', $filters['minimumScore']))
            ->orderByDesc('score')
            ->orderByDesc('updated_at');

        $leads = $query->paginate(20)->withQueryString()->toArray();
        $leads['data'] = array_map(function (array $lead): array {
            $status = LeadStatus::from((string) $lead['status']);
            $company = is_array($lead['company'] ?? null) ? $lead['company'] : [];
            $search = is_array($lead['search'] ?? null) ? $lead['search'] : [];

            return [
                'id' => (int) $lead['id'],
                'companyName' => $company['name'] ?? null,
                'domain' => $company['website_domain'] ?? null,
                'segment' => $company['segment'] ?? null,
                'location' => collect([$company['city'] ?? null, $company['state'] ?? null])->filter()->implode(' · '),
                'status' => $status->value,
                'statusLabel' => $this->statusLabel($status),
                'score' => (int) $lead['score'],
                'searchName' => $search['name'] ?? null,
                'qualifiedAt' => $lead['qualified_at'] ?? null,
                'updatedAt' => $lead['updated_at'] ?? null,
            ];
        }, $leads['data']);

        $user = $request->user();
        $canManage = $user instanceof User && $accessManager->allows($user, 'prospecting.manage');
        $searches = $canManage
            ? array_map(fn (array $search): array => [
                'id' => (int) $search['id'],
                'name' => (string) $search['name'],
                'segment' => (string) $search['segment'],
                'location' => "{$search['city']}/{$search['state']}",
                'dailyLimit' => (int) $search['daily_limit'],
                'enabled' => (bool) $search['enabled'],
                'lastRunAt' => $search['last_run_at'] ?? null,
            ], ProspectingSearch::query()->latest()->get()->toArray())
            : [];

        return Inertia::render('admin/prospecting/index', [
            'leads' => $leads,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'minimumScore' => $filters['minimumScore'] ?? null,
            ],
            'statuses' => collect(LeadStatus::cases())->map(fn (LeadStatus $status): array => [
                'value' => $status->value,
                'label' => $this->statusLabel($status),
            ])->values(),
            'metrics' => [
                'total' => Lead::query()->count(),
                'qualified' => Lead::query()->where('status', LeadStatus::Qualified)->count(),
                'inContact' => Lead::query()->whereIn('status', [
                    LeadStatus::Contacted,
                    LeadStatus::Responded,
                    LeadStatus::Meeting,
                    LeadStatus::Proposal,
                ])->count(),
                'won' => Lead::query()->where('status', LeadStatus::Won)->count(),
            ],
            'canManage' => $canManage,
            'searches' => $searches,
        ]);
    }

    public function storeSearch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'segment' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'size:2'],
            'queries' => ['required', 'array', 'min:1', 'max:5'],
            'queries.*' => ['required', 'string', 'max:80'],
            'dailyLimit' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        ProspectingSearch::query()->create([
            'name' => $data['name'],
            'segment' => $data['segment'],
            'city' => $data['city'],
            'state' => strtoupper($data['state']),
            'queries' => $data['queries'],
            'providers' => ['openstreetmap'],
            'daily_limit' => $data['dailyLimit'],
            'enabled' => true,
        ]);

        return back()->with('success', 'Busca de prospecção criada.');
    }

    public function runSearch(ProspectingSearch $prospectingSearch): RedirectResponse
    {
        if (! (bool) $prospectingSearch->getAttribute('enabled')) {
            return back()->withErrors(['search' => 'Ative a busca antes de executá-la.']);
        }

        if (! Cache::add("prospecting:search:{$prospectingSearch->id}:queued", true, now()->addMinutes(5))) {
            return back()->withErrors(['search' => 'Esta busca já foi enfileirada recentemente.']);
        }

        DiscoverCompaniesJob::dispatch();

        return back()->with('success', 'Descoberta enfileirada. Os resultados aparecerão após o processamento.');
    }

    public function show(Lead $lead): Response
    {
        $lead->load(['company', 'search', 'audit', 'signals', 'followUps', 'scoreHistory']);
        $leadData = $lead->toArray();
        $status = LeadStatus::from((string) $leadData['status']);
        $signals = is_array($leadData['signals'] ?? null) ? $leadData['signals'] : [];
        $scoreReasons = is_array($leadData['score_reasons'] ?? null) ? $leadData['score_reasons'] : [];

        return Inertia::render('admin/prospecting/show', [
            'lead' => [
                'id' => (int) $leadData['id'],
                'status' => $status->value,
                'statusLabel' => $this->statusLabel($status),
                'score' => (int) $leadData['score'],
                'scoreReasons' => collect($scoreReasons)
                    ->map(fn (mixed $reason): ?string => is_array($reason)
                        ? (isset($reason['label']) ? (string) $reason['label'] : null)
                        : (is_string($reason) ? $reason : null))
                    ->filter()
                    ->values(),
                'aiAnalysis' => $leadData['ai_analysis'] ?? null,
                'aiConfidence' => $leadData['ai_confidence'] ?? null,
                'qualifiedAt' => $leadData['qualified_at'] ?? null,
                'lastAuditedAt' => $leadData['last_audited_at'] ?? null,
                'company' => $leadData['company'] ?? null,
                'search' => $leadData['search'] ?? null,
                'audit' => $leadData['audit'] ?? null,
                'signals' => array_map(fn (array $signal): array => [
                    'id' => (int) $signal['id'],
                    'label' => (string) $signal['label'],
                    'category' => (string) $signal['category'],
                    'weight' => (int) $signal['weight'],
                    'evidence' => $signal['evidence'] ?? null,
                    'observedAt' => $signal['observed_at'] ?? null,
                ], $signals),
                'followUps' => $leadData['follow_ups'] ?? [],
                'scoreHistory' => $leadData['score_history'] ?? [],
            ],
        ]);
    }

    private function statusLabel(LeadStatus $status): string
    {
        return match ($status) {
            LeadStatus::New => 'Novo',
            LeadStatus::Analyzed => 'Analisado',
            LeadStatus::Qualified => 'Qualificado',
            LeadStatus::Contacted => 'Contatado',
            LeadStatus::Responded => 'Respondeu',
            LeadStatus::Meeting => 'Reunião',
            LeadStatus::Proposal => 'Proposta',
            LeadStatus::Won => 'Ganho',
            LeadStatus::Lost => 'Perdido',
            LeadStatus::Ignore => 'Ignorado',
        };
    }
}
