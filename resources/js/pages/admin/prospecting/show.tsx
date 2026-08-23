import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    BarChart3,
    CheckCircle2,
    ChevronLeft,
    Clock3,
    ExternalLink,
    Mail,
    MapPin,
    Monitor,
    Smartphone,
    Sparkles,
    Target,
} from '@/components/bootstrap-icons';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Company = {
    name: string;
    legal_name: string | null;
    segment: string | null;
    city: string | null;
    state: string | null;
    website_url: string | null;
    website_domain: string | null;
    phone: string | null;
    email: string | null;
};

type Audit = {
    http_status: number | null;
    uses_https: boolean;
    response_time_ms: number | null;
    performance_mobile: number | null;
    accessibility: number | null;
    best_practices: number | null;
    seo: number | null;
    broken_links: string[] | null;
    technologies: string[] | null;
    error: string | null;
} | null;

type Lead = {
    id: number;
    status: string;
    statusLabel: string;
    score: number;
    scoreReasons: string[] | null;
    aiAnalysis: Record<string, unknown> | null;
    aiConfidence: string | null;
    lastAuditedAt: string | null;
    qualifiedAt: string | null;
    company: Company;
    search: { name: string } | null;
    audit: Audit;
    signals: Array<{
        id: number;
        label: string;
        category: string;
        weight: number;
        observedAt: string | null;
    }>;
};

const aiSectionOrder = [
    'summary',
    'executive_summary',
    'opportunities',
    'facts',
    'inferences',
    'hypotheses',
    'recommendations',
    'next_steps',
];

export default function ProspectingShow({ lead }: { lead: Lead }) {
    const scoreTone = getScoreTone(lead.score);
    const location = [lead.company.city, lead.company.state]
        .filter(Boolean)
        .join(', ');

    return (
        <>
            <Head title={`${lead.company.name} · Prospecção`}>
                <meta name="robots" content="noindex,nofollow" />
            </Head>

            <div className="grid gap-6 p-4 md:p-8">
                <header className="relative overflow-hidden rounded-2xl border bg-card p-5 shadow-sm md:p-7">
                    <div className="absolute inset-y-0 right-0 w-1/2 bg-gradient-to-l from-violet-500/10 to-transparent" />
                    <div className="relative flex flex-wrap items-start justify-between gap-6">
                        <div className="min-w-0">
                            <Button
                                asChild
                                variant="ghost"
                                size="sm"
                                className="mb-4 -ml-3 text-muted-foreground"
                            >
                                <Link href="/admin/prospecting">
                                    <ChevronLeft className="size-4" />
                                    Voltar para a lista
                                </Link>
                            </Button>

                            <div className="flex items-center gap-3">
                                <div className="grid size-11 shrink-0 place-items-center rounded-xl bg-violet-500/15 text-violet-500">
                                    <Target className="size-5" />
                                </div>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="truncate text-2xl font-semibold tracking-tight md:text-3xl">
                                            {lead.company.name}
                                        </h1>
                                        <StatusBadge
                                            status={lead.status}
                                            label={lead.statusLabel}
                                        />
                                    </div>
                                    <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                        {lead.company.segment && (
                                            <span>{lead.company.segment}</span>
                                        )}
                                        {location && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPin className="size-3.5" />
                                                {location}
                                            </span>
                                        )}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="w-full rounded-xl border bg-background/70 p-4 backdrop-blur-sm sm:w-64">
                            <div className="flex items-end justify-between gap-4">
                                <div>
                                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                        Score RECHI
                                    </p>
                                    <strong
                                        className={`text-4xl tabular-nums ${scoreTone.text}`}
                                    >
                                        {lead.score}
                                    </strong>
                                    <span className="text-sm text-muted-foreground">
                                        pontos
                                    </span>
                                </div>
                                <Badge className={scoreTone.badge}>
                                    {scoreTone.label}
                                </Badge>
                            </div>
                            <ProgressBar
                                value={(lead.score / 65) * 100}
                                tone={scoreTone.bar}
                                label={`${lead.score} pontos; alta prioridade a partir de 65`}
                            />
                        </div>
                    </div>
                </header>

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.55fr)_minmax(310px,0.75fr)]">
                    <main className="grid min-w-0 gap-6">
                        <Section
                            icon={Activity}
                            title="Sinais e oportunidades"
                            description="Evidências que formaram a pontuação deste lead."
                        >
                            {lead.signals.length === 0 ? (
                                <EmptyState text="Este lead ainda não possui sinais calculados." />
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {lead.signals.map((signal) => (
                                        <article
                                            key={signal.id}
                                            className="group rounded-xl border bg-background/50 p-4 transition-colors hover:border-violet-500/40"
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <strong className="text-sm leading-snug">
                                                        {signal.label}
                                                    </strong>
                                                    <p className="mt-1 text-xs text-muted-foreground capitalize">
                                                        {signal.category}
                                                    </p>
                                                </div>
                                                <Badge className="bg-violet-500/15 text-violet-600 hover:bg-violet-500/15 dark:text-violet-300">
                                                    +{signal.weight}
                                                </Badge>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            )}

                            {lead.scoreReasons &&
                                lead.scoreReasons.length > 0 && (
                                    <div className="mt-4 rounded-xl bg-muted/45 p-4">
                                        <p className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Motivos do score
                                        </p>
                                        <ul className="grid gap-2 text-sm">
                                            {lead.scoreReasons.map((reason) => (
                                                <li
                                                    key={reason}
                                                    className="flex gap-2"
                                                >
                                                    <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                                    {reason}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                        </Section>

                        <Section
                            icon={BarChart3}
                            title="Auditoria do site"
                            description="Saúde técnica e experiência observadas na última varredura."
                        >
                            {!lead.audit ? (
                                <EmptyState text="A auditoria ainda não foi executada." />
                            ) : (
                                <AuditPanel audit={lead.audit} />
                            )}
                        </Section>

                        <Section
                            icon={Sparkles}
                            title="Leitura estratégica da IA"
                            description="Síntese editorial das evidências, sem esconder o grau de confiança."
                            action={
                                lead.aiConfidence ? (
                                    <Badge variant="outline">
                                        {formatConfidence(lead.aiConfidence)} de
                                        confiança
                                    </Badge>
                                ) : null
                            }
                        >
                            {lead.aiAnalysis ? (
                                <AiAnalysis analysis={lead.aiAnalysis} />
                            ) : (
                                <EmptyState text="O lead ainda não atingiu o estágio de análise por IA." />
                            )}
                        </Section>
                    </main>

                    <aside className="grid content-start gap-6">
                        <Section
                            icon={Monitor}
                            title="Empresa"
                            description="Dados úteis para qualificação e contato."
                        >
                            <dl className="grid gap-4 text-sm">
                                <Datum
                                    label="Razão social"
                                    value={lead.company.legal_name}
                                />
                                <Datum
                                    label="Domínio"
                                    value={lead.company.website_domain}
                                />
                                <ContactDatum
                                    icon={Mail}
                                    label="E-mail"
                                    value={lead.company.email}
                                    href={
                                        lead.company.email
                                            ? `mailto:${lead.company.email}`
                                            : null
                                    }
                                />
                                <ContactDatum
                                    icon={Smartphone}
                                    label="Telefone"
                                    value={lead.company.phone}
                                    href={
                                        lead.company.phone
                                            ? `tel:${lead.company.phone}`
                                            : null
                                    }
                                />
                                <Datum
                                    label="Busca de origem"
                                    value={lead.search?.name}
                                />
                            </dl>
                            {lead.company.website_url && (
                                <Button asChild className="mt-5 w-full">
                                    <a
                                        href={lead.company.website_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        Abrir site da empresa
                                        <ExternalLink className="size-4" />
                                    </a>
                                </Button>
                            )}
                        </Section>

                        <Section
                            icon={Clock3}
                            title="Contexto"
                            description="Marcos usados para interpretar esta oportunidade."
                        >
                            <dl className="grid gap-4 text-sm">
                                <Datum
                                    label="Última auditoria"
                                    value={formatDate(lead.lastAuditedAt)}
                                />
                                <Datum
                                    label="Qualificado em"
                                    value={formatDate(lead.qualifiedAt)}
                                />
                                <Datum
                                    label="Status atual"
                                    value={lead.statusLabel}
                                />
                            </dl>
                        </Section>
                    </aside>
                </div>
            </div>
        </>
    );
}

function Section({
    icon: Icon,
    title,
    description,
    action,
    children,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    description: string;
    action?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div className="flex gap-3">
                    <div className="grid size-9 shrink-0 place-items-center rounded-lg bg-violet-500/10 text-violet-500">
                        <Icon className="size-4" />
                    </div>
                    <div>
                        <h2 className="font-semibold">{title}</h2>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </p>
                    </div>
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

function AuditPanel({ audit }: { audit: NonNullable<Audit> }) {
    const metrics = [
        ['Performance mobile', audit.performance_mobile],
        ['Acessibilidade', audit.accessibility],
        ['Boas práticas', audit.best_practices],
        ['SEO', audit.seo],
    ] as const;

    return (
        <div className="grid gap-5">
            {audit.error && (
                <div className="flex gap-3 rounded-xl border border-red-500/25 bg-red-500/10 p-4 text-sm text-red-700 dark:text-red-300">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                    <span>{audit.error}</span>
                </div>
            )}

            <dl className="grid gap-3 sm:grid-cols-3">
                <AuditDatum
                    label="HTTP"
                    value={audit.http_status}
                    healthy={Boolean(
                        audit.http_status && audit.http_status < 400,
                    )}
                />
                <AuditDatum
                    label="HTTPS"
                    value={audit.uses_https ? 'Ativo' : 'Ausente'}
                    healthy={audit.uses_https}
                />
                <AuditDatum
                    label="Tempo de resposta"
                    value={
                        audit.response_time_ms
                            ? `${audit.response_time_ms} ms`
                            : null
                    }
                    healthy={Boolean(
                        audit.response_time_ms && audit.response_time_ms < 800,
                    )}
                />
            </dl>

            <div className="grid gap-4 sm:grid-cols-2">
                {metrics.map(([label, value]) => (
                    <div
                        key={label}
                        className="rounded-xl border bg-background/50 p-4"
                    >
                        <div className="flex items-center justify-between gap-3 text-sm">
                            <span className="text-muted-foreground">
                                {label}
                            </span>
                            <strong className="tabular-nums">
                                {value ?? '—'}
                                {value !== null && (
                                    <span className="font-normal text-muted-foreground">
                                        /100
                                    </span>
                                )}
                            </strong>
                        </div>
                        <ProgressBar
                            value={value ?? 0}
                            tone={getMetricTone(value)}
                        />
                    </div>
                ))}
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <InfoList
                    title="Tecnologias detectadas"
                    items={audit.technologies ?? []}
                    empty="Nenhuma tecnologia identificada."
                />
                <InfoList
                    title="Links quebrados"
                    items={audit.broken_links ?? []}
                    empty="Nenhum link quebrado detectado."
                    warning
                />
            </div>
        </div>
    );
}

function AiAnalysis({ analysis }: { analysis: Record<string, unknown> }) {
    const entries = Object.entries(analysis).sort(([left], [right]) => {
        const leftIndex = aiSectionOrder.indexOf(left);
        const rightIndex = aiSectionOrder.indexOf(right);

        return (
            (leftIndex === -1 ? 99 : leftIndex) -
            (rightIndex === -1 ? 99 : rightIndex)
        );
    });

    return (
        <div className="grid gap-4">
            {entries.map(([key, value]) => (
                <article
                    key={key}
                    className="rounded-xl border bg-background/50 p-4 md:p-5"
                >
                    <h3 className="mb-3 text-sm font-semibold text-violet-600 dark:text-violet-300">
                        {humanizeKey(key)}
                    </h3>
                    <AiValue value={value} />
                </article>
            ))}
        </div>
    );
}

function AiValue({ value }: { value: unknown }) {
    if (Array.isArray(value)) {
        return (
            <ul className="grid gap-2 text-sm leading-6">
                {value.map((item, index) => (
                    <li key={`${String(item)}-${index}`} className="flex gap-2">
                        <span className="mt-2 size-1.5 shrink-0 rounded-full bg-violet-500" />
                        <AiValue value={item} />
                    </li>
                ))}
            </ul>
        );
    }

    if (value && typeof value === 'object') {
        return (
            <dl className="grid gap-3">
                {Object.entries(value).map(([key, nestedValue]) => (
                    <div key={key}>
                        <dt className="text-xs font-medium text-muted-foreground">
                            {humanizeKey(key)}
                        </dt>
                        <dd className="mt-1 text-sm leading-6">
                            <AiValue value={nestedValue} />
                        </dd>
                    </div>
                ))}
            </dl>
        );
    }

    return (
        <p className="text-sm leading-6">
            {value === null ? '—' : String(value)}
        </p>
    );
}

function AuditDatum({
    label,
    value,
    healthy,
}: {
    label: string;
    value: string | number | null;
    healthy: boolean;
}) {
    return (
        <div className="rounded-xl border bg-background/50 p-4">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1 flex items-center gap-2 font-medium">
                {healthy ? (
                    <CheckCircle2 className="size-4 text-emerald-500" />
                ) : (
                    <AlertTriangle className="size-4 text-amber-500" />
                )}
                {value ?? '—'}
            </dd>
        </div>
    );
}

function InfoList({
    title,
    items,
    empty,
    warning = false,
}: {
    title: string;
    items: string[];
    empty: string;
    warning?: boolean;
}) {
    return (
        <div className="rounded-xl bg-muted/40 p-4">
            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title}
            </h3>
            {items.length > 0 ? (
                <ul className="mt-3 flex min-w-0 flex-wrap gap-2">
                    {items.map((item) => (
                        <li key={item}>
                            <Badge
                                variant="outline"
                                className={
                                    warning
                                        ? 'h-auto max-w-full border-amber-500/30 py-1 break-all whitespace-normal text-amber-700 dark:text-amber-300'
                                        : ''
                                }
                            >
                                {item}
                            </Badge>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="mt-2 text-sm text-muted-foreground">{empty}</p>
            )}
        </div>
    );
}

function Datum({
    label,
    value,
}: {
    label: string;
    value: string | number | null | undefined;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1 font-medium break-words">{value ?? '—'}</dd>
        </div>
    );
}

function ContactDatum({
    icon: Icon,
    label,
    value,
    href,
}: {
    icon: React.ComponentType<{ className?: string }>;
    label: string;
    value: string | null;
    href: string | null;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1">
                {href && value ? (
                    <a
                        href={href}
                        className="inline-flex items-center gap-2 font-medium break-all text-violet-600 hover:underline dark:text-violet-300"
                    >
                        <Icon className="size-4 shrink-0" />
                        {value}
                    </a>
                ) : (
                    '—'
                )}
            </dd>
        </div>
    );
}

function ProgressBar({
    value,
    tone,
    label,
}: {
    value: number;
    tone: string;
    label?: string;
}) {
    return (
        <div
            className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted"
            aria-label={label ?? `${value} de 100`}
            role="img"
        >
            <div
                className={`h-full rounded-full ${tone}`}
                style={{ width: `${Math.max(0, Math.min(100, value))}%` }}
            />
        </div>
    );
}

function EmptyState({ text }: { text: string }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
            {text}
        </p>
    );
}

function StatusBadge({ status, label }: { status: string; label: string }) {
    const styles: Record<string, string> = {
        QUALIFIED:
            'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        WON: 'border-violet-500/30 bg-violet-500/10 text-violet-700 dark:text-violet-300',
        CONTACTED:
            'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-300',
        RESPONDED:
            'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-300',
        MEETING:
            'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
        PROPOSAL:
            'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
        LOST: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300',
    };
    const className = styles[status] ?? 'bg-muted/50';

    return (
        <Badge variant="outline" className={className}>
            {label}
        </Badge>
    );
}

function getScoreTone(score: number) {
    if (score >= 65) {
        return {
            label: 'Alta prioridade',
            text: 'text-emerald-500',
            bar: 'bg-emerald-500',
            badge: 'bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/15 dark:text-emerald-300',
        };
    }

    if (score >= 45) {
        return {
            label: 'Em observação',
            text: 'text-amber-500',
            bar: 'bg-amber-500',
            badge: 'bg-amber-500/15 text-amber-700 hover:bg-amber-500/15 dark:text-amber-300',
        };
    }

    return {
        label: 'Baixa prioridade',
        text: 'text-slate-500',
        bar: 'bg-slate-500',
        badge: 'bg-slate-500/15 text-slate-700 hover:bg-slate-500/15 dark:text-slate-300',
    };
}

function getMetricTone(value: number | null) {
    if (value === null) {
        return 'bg-muted-foreground';
    }

    if (value >= 80) {
        return 'bg-emerald-500';
    }

    if (value >= 50) {
        return 'bg-amber-500';
    }

    return 'bg-red-500';
}

function humanizeKey(key: string) {
    const labels: Record<string, string> = {
        summary: 'Resumo executivo',
        executive_summary: 'Resumo executivo',
        opportunities: 'Oportunidades',
        facts: 'Fatos observados',
        inferences: 'Inferências',
        hypotheses: 'Hipóteses',
        recommendations: 'Recomendações',
        next_steps: 'Próximos passos',
    };

    return (
        labels[key] ??
        key
            .replaceAll('_', ' ')
            .replace(/^./, (character) => character.toUpperCase())
    );
}

function formatConfidence(value: string) {
    const parsed = Number(value);

    if (Number.isNaN(parsed)) {
        return value;
    }

    return `${Math.round(parsed <= 1 ? parsed * 100 : parsed)}%`;
}

function formatDate(value: string | null) {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? null
        : new Intl.DateTimeFormat('pt-BR', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(date);
}

ProspectingShow.layout = {
    breadcrumbs: [
        { title: 'Prospecção', href: '/admin/prospecting' },
        { title: 'Análise', href: '#' },
    ],
};
