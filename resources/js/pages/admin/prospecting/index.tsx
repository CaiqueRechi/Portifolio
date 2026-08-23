import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ComponentType, FormEvent, ReactNode } from 'react';
import {
    Activity,
    ArrowRight,
    MapPin,
    MessageCircle,
    Target,
    Trophy,
    Users,
} from '@/components/bootstrap-icons';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';

type Lead = {
    id: number;
    companyName: string | null;
    domain: string | null;
    segment: string | null;
    location: string;
    status: string;
    statusLabel: string;
    score: number;
    searchName: string | null;
    updatedAt: string | null;
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type ProspectingSearch = {
    id: number;
    name: string;
    segment: string;
    location: string;
    dailyLimit: number;
    enabled: boolean;
    lastRunAt: string | null;
};
type Props = {
    leads: {
        data: Lead[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search: string; status: string; minimumScore: number | null };
    statuses: Array<{ value: string; label: string }>;
    metrics: {
        total: number;
        qualified: number;
        inContact: number;
        won: number;
    };
    canManage: boolean;
    searches: ProspectingSearch[];
};

export default function ProspectingIndex({
    leads,
    filters,
    statuses,
    metrics,
    canManage,
    searches,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [minimumScore, setMinimumScore] = useState(
        filters.minimumScore?.toString() ?? '',
    );
    const searchForm = useForm({
        name: '',
        segment: '',
        city: '',
        state: '',
        queries: '',
        dailyLimit: '10',
    });
    const [runningSearchId, setRunningSearchId] = useState<number | null>(null);
    const [runMessage, setRunMessage] = useState('');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            '/admin/prospecting',
            { search, status, minimumScore },
            { preserveState: true, replace: true },
        );
    }
    function clearFilters() {
        setSearch('');
        setStatus('');
        setMinimumScore('');
        router.get('/admin/prospecting', {}, { replace: true });
    }
    function createSearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        searchForm.transform((data) => ({
            ...data,
            state: data.state.toUpperCase(),
            dailyLimit: Number(data.dailyLimit),
            queries: data.queries
                .split(/[,\n]/)
                .map((query) => query.trim())
                .filter(Boolean),
        }));
        searchForm.post('/admin/prospecting/searches', {
            preserveScroll: true,
            onSuccess: () => searchForm.reset(),
        });
    }
    function runSearch(prospectingSearch: ProspectingSearch) {
        setRunMessage('');
        setRunningSearchId(prospectingSearch.id);
        router.post(
            `/admin/prospecting/searches/${prospectingSearch.id}/run`,
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setRunMessage(
                        `A rotina ${prospectingSearch.name} foi adicionada à fila.`,
                    ),
                onError: () =>
                    setRunMessage(
                        'Não foi possível enfileirar a rotina. Tente novamente em alguns minutos.',
                    ),
                onFinish: () => setRunningSearchId(null),
            },
        );
    }

    return (
        <>
            <Head title="Prospecção">
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <div className="grid gap-6 p-4 md:p-8">
                <header className="flex items-start gap-4 border-b pb-6">
                    <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-violet-500/10 text-violet-500 ring-1 ring-violet-500/20">
                        <Target className="size-5" />
                    </div>
                    <div>
                        <p className="font-mono text-[11px] font-semibold tracking-[0.2em] text-violet-500 uppercase">
                            Algoritmo RECHI
                        </p>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight">
                            Prospecção
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Empresas descobertas, auditadas e ordenadas por
                            oportunidade comercial.
                        </p>
                    </div>
                </header>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric
                        icon={Users}
                        label="Total de leads"
                        value={metrics.total}
                        context="mapeados pelo algoritmo"
                    />
                    <Metric
                        icon={Activity}
                        label="Qualificados"
                        value={metrics.qualified}
                        context={percentage(metrics.qualified, metrics.total)}
                        tone="violet"
                    />
                    <Metric
                        icon={MessageCircle}
                        label="Em contato"
                        value={metrics.inContact}
                        context="no funil comercial"
                        tone="amber"
                    />
                    <Metric
                        icon={Trophy}
                        label="Ganhos"
                        value={metrics.won}
                        context="oportunidades convertidas"
                        tone="emerald"
                    />
                </section>

                {canManage && (
                    <section className="grid gap-5 rounded-2xl border bg-card p-5 shadow-sm xl:grid-cols-[minmax(0,1fr)_minmax(420px,0.8fr)]">
                        <div>
                            <p className="font-mono text-[10px] font-semibold tracking-[0.18em] text-violet-500 uppercase">
                                Fonte gratuita · OpenStreetMap
                            </p>
                            <h2 className="mt-1 text-lg font-semibold">
                                Rotinas de descoberta
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Cadastre uma região e execute uma coleta
                                limitada de empresas públicas.
                            </p>
                            <div className="mt-4 grid gap-3">
                                <p
                                    aria-live="polite"
                                    className="text-xs text-muted-foreground"
                                >
                                    {runMessage}
                                </p>
                                {searches.length === 0 ? (
                                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                        Nenhuma rotina cadastrada. Crie a
                                        primeira busca no formulário.
                                    </p>
                                ) : (
                                    searches.map((prospectingSearch) => (
                                        <article
                                            key={prospectingSearch.id}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background/50 p-4"
                                        >
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <strong className="text-sm">
                                                        {prospectingSearch.name}
                                                    </strong>
                                                    <Badge variant="outline">
                                                        {prospectingSearch.enabled
                                                            ? 'Ativa'
                                                            : 'Pausada'}
                                                    </Badge>
                                                </div>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {prospectingSearch.segment}{' '}
                                                    ·{' '}
                                                    {prospectingSearch.location}{' '}
                                                    · até{' '}
                                                    {
                                                        prospectingSearch.dailyLimit
                                                    }{' '}
                                                    por dia
                                                </p>
                                                <p className="mt-1 text-[11px] text-muted-foreground">
                                                    Última execução:{' '}
                                                    {formatDate(
                                                        prospectingSearch.lastRunAt,
                                                    )}
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    runSearch(prospectingSearch)
                                                }
                                                disabled={
                                                    !prospectingSearch.enabled ||
                                                    runningSearchId ===
                                                        prospectingSearch.id
                                                }
                                            >
                                                {runningSearchId ===
                                                prospectingSearch.id
                                                    ? 'Enfileirando…'
                                                    : 'Executar agora'}
                                            </Button>
                                        </article>
                                    ))
                                )}
                            </div>
                        </div>

                        <form
                            onSubmit={createSearch}
                            className="grid gap-3 rounded-xl bg-muted/35 p-4 sm:grid-cols-2"
                        >
                            <FilterField label="Nome da rotina">
                                <Input
                                    required
                                    value={searchForm.data.name}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Indústrias de Curitiba"
                                />
                                <InputError message={searchForm.errors.name} />
                            </FilterField>
                            <FilterField label="Segmento">
                                <Input
                                    required
                                    value={searchForm.data.segment}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'segment',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Indústria"
                                />
                                <InputError
                                    message={searchForm.errors.segment}
                                />
                            </FilterField>
                            <FilterField label="Cidade">
                                <Input
                                    required
                                    value={searchForm.data.city}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'city',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Curitiba"
                                />
                                <InputError message={searchForm.errors.city} />
                            </FilterField>
                            <FilterField label="UF">
                                <Input
                                    required
                                    minLength={2}
                                    maxLength={2}
                                    value={searchForm.data.state}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'state',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="PR"
                                />
                                <InputError message={searchForm.errors.state} />
                            </FilterField>
                            <label className="grid gap-1.5 text-xs font-medium text-muted-foreground sm:col-span-2">
                                <span>
                                    Até 5 termos, separados por vírgula ou linha
                                </span>
                                <textarea
                                    required
                                    value={searchForm.data.queries}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'queries',
                                            event.target.value,
                                        )
                                    }
                                    className="min-h-20 rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground"
                                    placeholder="indústria, logística, transportadora"
                                />
                                <InputError
                                    message={searchForm.errors.queries}
                                />
                            </label>
                            <FilterField label="Limite diário">
                                <Input
                                    required
                                    type="number"
                                    min="1"
                                    max="20"
                                    value={searchForm.data.dailyLimit}
                                    onChange={(event) =>
                                        searchForm.setData(
                                            'dailyLimit',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={searchForm.errors.dailyLimit}
                                />
                            </FilterField>
                            <Button
                                type="submit"
                                className="self-end"
                                disabled={searchForm.processing}
                            >
                                {searchForm.processing
                                    ? 'Criando…'
                                    : 'Criar rotina'}
                            </Button>
                        </form>
                    </section>
                )}

                <form
                    onSubmit={submit}
                    className="grid gap-4 rounded-xl border bg-card p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[1fr_220px_160px_auto] lg:items-end"
                >
                    <FilterField label="Buscar leads">
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Empresa, domínio, cidade ou segmento"
                        />
                    </FilterField>
                    <FilterField label="Status">
                        <select
                            value={status}
                            onChange={(event) => setStatus(event.target.value)}
                            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="">Todos os status</option>
                            {statuses.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </FilterField>
                    <FilterField label="Score mínimo">
                        <Input
                            type="number"
                            min="0"
                            max="500"
                            value={minimumScore}
                            onChange={(event) =>
                                setMinimumScore(event.target.value)
                            }
                            placeholder="Ex.: 45"
                        />
                    </FilterField>
                    <div className="flex gap-2 sm:col-span-2 lg:col-span-1">
                        <Button type="submit" className="flex-1 lg:flex-none">
                            Aplicar filtros
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={clearFilters}
                        >
                            Limpar
                        </Button>
                    </div>
                </form>

                <section className="overflow-hidden rounded-xl border bg-card shadow-sm">
                    {leads.data.length === 0 ? (
                        <div className="p-12 text-center">
                            <Target className="mx-auto size-8 text-muted-foreground/50" />
                            <h2 className="mt-4 font-medium">
                                Nenhum lead encontrado
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Ajuste os filtros ou aguarde a próxima rotina de
                                descoberta.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-5"
                                onClick={clearFilters}
                            >
                                Limpar filtros
                            </Button>
                        </div>
                    ) : (
                        leads.data.map((lead) => (
                            <article
                                key={lead.id}
                                className="group grid gap-5 border-b p-5 transition-colors last:border-b-0 hover:bg-muted/35 md:grid-cols-[minmax(0,1fr)_180px_120px_auto] md:items-center"
                            >
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="truncate font-semibold">
                                            {lead.companyName ??
                                                'Empresa sem nome'}
                                        </h2>
                                        <StatusBadge
                                            status={lead.status}
                                            label={lead.statusLabel}
                                        />
                                    </div>
                                    <p className="mt-1 truncate text-sm text-muted-foreground">
                                        {[lead.domain, lead.segment]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                            'Sem dados adicionais'}
                                    </p>
                                    {lead.location && (
                                        <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                                            <MapPin className="size-3" />
                                            {lead.location}
                                        </p>
                                    )}
                                    {lead.searchName && (
                                        <p className="mt-2 font-mono text-[10px] tracking-wide text-muted-foreground uppercase">
                                            Busca · {lead.searchName}
                                        </p>
                                    )}
                                </div>
                                <ScoreIndicator score={lead.score} />
                                <div className="text-xs text-muted-foreground">
                                    Atualizado
                                    <strong className="mt-1 block text-sm font-medium text-foreground">
                                        {formatDate(lead.updatedAt)}
                                    </strong>
                                </div>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="w-full md:w-auto"
                                >
                                    <Link
                                        href={`/admin/prospecting/${lead.id}`}
                                    >
                                        Ver análise{' '}
                                        <ArrowRight className="size-3.5 transition-transform group-hover:translate-x-0.5" />
                                    </Link>
                                </Button>
                            </article>
                        ))
                    )}
                </section>

                {leads.links.length > 3 && (
                    <nav
                        aria-label="Paginação de leads"
                        className="flex flex-wrap items-center justify-between gap-3 text-sm"
                    >
                        <span className="text-muted-foreground">
                            {leads.from ?? 0}–{leads.to ?? 0} de {leads.total}
                        </span>
                        <div className="flex flex-wrap gap-1">
                            {leads.links.map((link, index) => (
                                <Button
                                    key={`${link.label}-${index}`}
                                    asChild={Boolean(link.url)}
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    size="sm"
                                    disabled={!link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                >
                                    {link.url ? (
                                        <Link
                                            href={link.url}
                                            preserveScroll
                                            preserveState
                                        >
                                            {paginationLabel(link.label)}
                                        </Link>
                                    ) : (
                                        <span>
                                            {paginationLabel(link.label)}
                                        </span>
                                    )}
                                </Button>
                            ))}
                        </div>
                    </nav>
                )}

                <p className="text-center text-xs text-muted-foreground">
                    Dados de descoberta ©{' '}
                    <a
                        href="https://www.openstreetmap.org/copyright"
                        target="_blank"
                        rel="noreferrer"
                        className="underline underline-offset-4"
                    >
                        OpenStreetMap contributors
                    </a>
                </p>
            </div>
        </>
    );
}

function Metric({
    icon: Icon,
    label,
    value,
    context,
    tone = 'default',
}: {
    icon: ComponentType<{ className?: string }>;
    label: string;
    value: number;
    context: string;
    tone?: 'default' | 'violet' | 'amber' | 'emerald';
}) {
    const tones = {
        default: 'bg-muted text-foreground',
        violet: 'bg-violet-500/10 text-violet-500',
        amber: 'bg-amber-500/10 text-amber-500',
        emerald: 'bg-emerald-500/10 text-emerald-500',
    };

    return (
        <div className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <span className="text-xs text-muted-foreground">
                        {label}
                    </span>
                    <strong className="mt-1 block text-3xl tabular-nums">
                        {value}
                    </strong>
                </div>
                <div
                    className={`flex size-9 items-center justify-center rounded-lg ${tones[tone]}`}
                >
                    <Icon className="size-4" />
                </div>
            </div>
            <p className="mt-3 text-xs text-muted-foreground">{context}</p>
        </div>
    );
}
function FilterField({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            <span>{label}</span>
            {children}
        </label>
    );
}
function ScoreIndicator({ score }: { score: number }) {
    const highPriorityThreshold = 65;
    const level =
        score >= 65
            ? 'Alta prioridade'
            : score >= 45
              ? 'Em observação'
              : 'Baixa prioridade';
    const color =
        score >= 65
            ? 'bg-emerald-500'
            : score >= 45
              ? 'bg-amber-500'
              : 'bg-muted-foreground/40';

    return (
        <div aria-label={`Score ${score}, ${level}`}>
            <div className="flex items-baseline justify-between">
                <span className="text-xs text-muted-foreground">Score</span>
                <strong className="text-2xl tabular-nums">{score}</strong>
            </div>
            <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                <div
                    className={`h-full rounded-full ${color}`}
                    style={{
                        width: `${Math.min((score / highPriorityThreshold) * 100, 100)}%`,
                    }}
                />
            </div>
            <span className="mt-1.5 block text-[10px] font-medium text-muted-foreground uppercase">
                {level}
            </span>
        </div>
    );
}
function StatusBadge({ status, label }: { status: string; label: string }) {
    const styles: Record<string, string> = {
        QUALIFIED:
            'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        WON: 'border-violet-500/30 bg-violet-500/10 text-violet-600 dark:text-violet-400',
        CONTACTED:
            'border-blue-500/30 bg-blue-500/10 text-blue-600 dark:text-blue-400',
        RESPONDED:
            'border-blue-500/30 bg-blue-500/10 text-blue-600 dark:text-blue-400',
        MEETING:
            'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400',
        PROPOSAL:
            'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400',
        LOST: 'border-red-500/30 bg-red-500/10 text-red-600 dark:text-red-400',
    };

    return (
        <Badge variant="outline" className={styles[status] ?? 'bg-muted/50'}>
            {label}
        </Badge>
    );
}
function percentage(value: number, total: number): string {
    return total > 0
        ? `${Math.round((value / total) * 100)}% da base`
        : 'nenhum lead processado';
}
function paginationLabel(label: string): string {
    return label.replace('&laquo;', 'Anterior').replace('&raquo;', 'Próxima');
}
function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short' }).format(date);
}

ProspectingIndex.layout = {
    breadcrumbs: [{ title: 'Prospecção', href: '/admin/prospecting' }],
};
