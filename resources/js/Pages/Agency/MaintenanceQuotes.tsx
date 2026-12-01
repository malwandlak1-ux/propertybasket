import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AgencyLayout from '@/Layouts/AgencyLayout';

type Quote = {
    id: number;
    reference: string;
    job_id: number;
    job_title: string;
    property: string;
    property_suburb: string | null;
    tenant: string;
    contractor: string;
    subtotal: number;
    vat: number;
    total: number;
    status: 'sent' | 'accepted' | 'rejected' | string;
    sent_at: string | null;
    expires_at: string | null;
    line_count: number;
    owner_rule: 'none' | 'emergency' | 'within_limit' | 'required' | null;
    owner_name: string | null;
    owner_status: 'pending' | 'approved' | 'declined' | null;
    owner_comment: string | null;
    can_accept: boolean;
};

type Props = {
    agency: { id: number; name: string };
    quotes: Quote[];
};

type SharedProps = { flash?: { success?: string | null; error?: string | null } };

function fmtMoney(n: number) {
    return 'R ' + n.toLocaleString('en-ZA', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const STATUS_CFG: Record<string, string> = {
    sent:     'bg-warning/15 text-warning',
    accepted: 'bg-success/15 text-success',
    rejected: 'bg-danger/15 text-danger',
};

export default function AgencyMaintenanceQuotes({ agency, quotes }: Props) {
    const { flash } = usePage<SharedProps>().props;
    const [busy, setBusy] = useState<number | null>(null);

    const pending  = quotes.filter((q) => q.status === 'sent');
    const decided  = quotes.filter((q) => q.status !== 'sent');

    function accept(q: Quote) {
        if (! confirm(`Accept ${q.reference} from ${q.contractor} for ${fmtMoney(q.total)}? Any competing quote on this job will be rejected.`)) return;
        setBusy(q.id);
        router.post(`/agency/maintenance/quotes/${q.id}/accept`, {}, { preserveScroll: true, onFinish: () => setBusy(null) });
    }
    function sendToOwner(q: Quote) {
        if (! confirm(`Send ${q.reference} (${fmtMoney(q.total)}) to ${q.owner_name ?? 'the owner'} for approval?`)) return;
        setBusy(q.id);
        router.post(`/agency/maintenance/quotes/${q.id}/send-to-owner`, {}, { preserveScroll: true, onFinish: () => setBusy(null) });
    }
    function reject(q: Quote) {
        if (! confirm(`Reject ${q.reference} from ${q.contractor}?`)) return;
        setBusy(q.id);
        router.post(`/agency/maintenance/quotes/${q.id}/reject`, {}, { preserveScroll: true, onFinish: () => setBusy(null) });
    }

    return (
        <AgencyLayout crumb="Maintenance quotes" agencyName={agency.name}>
            <Head title="Maintenance quotes" />

            <div className="px-4 sm:px-8 py-6 sm:py-7">
                <div className="mb-6">
                    <h1 className="text-[28px] sm:text-[32px] leading-tight tracking-tight">Maintenance quotes</h1>
                    <p className="text-[14px] text-ink-500 mt-1">
                        Review and approve contractor quotes before they schedule work on your properties.
                    </p>
                </div>

                {flash?.success && (
                    <div className="mb-4 rounded-lg bg-success/10 border border-success/30 text-success px-4 py-3 text-[13px]">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="mb-4 rounded-lg bg-danger/10 border border-danger/30 text-danger px-4 py-3 text-[13px]">
                        {flash.error}
                    </div>
                )}

                <Section title="Awaiting approval" subtitle={`${pending.length} quote${pending.length === 1 ? '' : 's'} need a decision`}>
                    {pending.length === 0 ? (
                        <p className="text-[13px] text-ink-500">Nothing waiting. Contractors will appear here once they submit quotes.</p>
                    ) : (
                        <div className="space-y-3">
                            {pending.map((q) => (
                                <div key={q.id} className="bg-white rounded-2xl border border-ink-200/60 shadow-soft p-4 flex items-center gap-4 flex-wrap">
                                    <div className="flex-1 min-w-[200px]">
                                        <p className="text-[10px] uppercase tracking-wider text-ink-400 font-semibold font-mono">{q.reference}</p>
                                        <p className="text-[14px] font-bold mt-0.5">{q.job_title}</p>
                                        <p className="text-[12px] text-ink-500">
                                            {q.property}{q.property_suburb ? ` · ${q.property_suburb}` : ''} · Tenant: {q.tenant}
                                        </p>
                                        <p className="text-[12px] text-ink-700 mt-1">
                                            Contractor: <span className="font-semibold">{q.contractor}</span>
                                        </p>
                                        <OwnerLine q={q} />
                                    </div>
                                    <div className="text-right">
                                        <p className="text-[10px] uppercase tracking-wider text-ink-400 font-semibold">Total</p>
                                        <p className="text-[18px] font-bold font-mono">{fmtMoney(q.total)}</p>
                                        <p className="text-[11px] text-ink-500">{q.line_count} line{q.line_count === 1 ? '' : 's'} · Sent {q.sent_at}</p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            onClick={() => reject(q)}
                                            disabled={busy === q.id}
                                            className="px-3 py-1.5 text-[12px] border border-ink-200 rounded-lg hover:bg-ink-100 disabled:opacity-50 font-semibold"
                                        >
                                            Reject
                                        </button>
                                        {q.owner_rule === 'required' && q.owner_status !== 'approved' && q.owner_status !== 'pending' && (
                                            <button
                                                onClick={() => sendToOwner(q)}
                                                disabled={busy === q.id}
                                                className="px-3 py-1.5 text-[12px] bg-brand-700 text-white rounded-lg hover:bg-brand-800 disabled:opacity-50 font-semibold"
                                            >
                                                {q.owner_status === 'declined' ? 'Send to owner again' : 'Send to owner'}
                                            </button>
                                        )}
                                        <button
                                            onClick={() => accept(q)}
                                            disabled={busy === q.id || ! q.can_accept}
                                            title={q.can_accept ? undefined : 'The property owner must approve this quote first'}
                                            className="px-3 py-1.5 text-[12px] bg-success text-white rounded-lg hover:bg-success/90 disabled:opacity-40 disabled:cursor-not-allowed font-semibold"
                                        >
                                            {busy === q.id ? 'Working…' : 'Accept & appoint'}
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </Section>

                <Section title="Recently decided" subtitle="Accepted or rejected in the last review">
                    {decided.length === 0 ? (
                        <p className="text-[13px] text-ink-500">No decisions made yet.</p>
                    ) : (
                        <div className="space-y-2">
                            {decided.map((q) => (
                                <div key={q.id} className="bg-white rounded-lg border border-ink-200 p-3 flex items-center gap-3 text-[13px]">
                                    <span className={`text-[10px] px-2 py-0.5 rounded-full font-bold uppercase ${STATUS_CFG[q.status] ?? 'bg-ink-100 text-ink-700'}`}>
                                        {q.status}
                                    </span>
                                    <span className="font-mono text-[12px] text-ink-500">{q.reference}</span>
                                    <span className="flex-1 truncate">{q.job_title} · {q.contractor}</span>
                                    <span className="font-mono font-semibold">{fmtMoney(q.total)}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </Section>
            </div>
        </AgencyLayout>
    );
}

function Section({ title, subtitle, children }: { title: string; subtitle?: string; children: React.ReactNode }) {
    return (
        <section className="mb-6">
            <div className="mb-3">
                <h2 className="text-base font-bold">{title}</h2>
                {subtitle && <p className="text-[12px] text-ink-500">{subtitle}</p>}
            </div>
            {children}
        </section>
    );
}

/** Where the property owner stands on this quote. */
function OwnerLine({ q }: { q: Quote }) {
    if (! q.owner_rule || q.owner_rule === 'none') return null;
    const who = q.owner_name ?? 'The owner';
    const [tone, text] =
        q.owner_rule === 'emergency' ? ['text-ink-600', `Emergency: you can appoint now. ${who} is told automatically.`]
        : q.owner_rule === 'within_limit' ? ['text-ink-600', `Within ${who}'s approval limit: you can appoint now. They are told automatically.`]
        : q.owner_status === 'approved' ? ['text-success', `${who} approved this quote.`]
        : q.owner_status === 'pending' ? ['text-amber-700', `Waiting for ${who} to approve.`]
        : q.owner_status === 'declined' ? ['text-danger', `${who} declined${q.owner_comment ? `: "${q.owner_comment}"` : '.'}`]
        : ['text-amber-700', `${who} must approve this quote before you appoint the contractor.`];
    return <p className={`text-[12px] font-semibold mt-1 ${tone}`}>Owner: {text}</p>;
}
