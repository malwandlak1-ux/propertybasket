import { Head, Link } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader, SummaryStrip } from '@/Components/Dashboard/Charts';
import { MandateBadge, MandateRow } from '@/Components/OwnerMandates';
import { Card, Flash, OwnerHeader, Pill, fmtR } from '@/Components/Owner/shared';

type Totals = { gross: number; commission: number; maintenance: number; expenses: number; net: number; paid_to_you: number };
type Property = { id: number; title: string; suburb: string | null; image: string | null; type: string; status: string; rent: number | null; tenant: string | null; mandate: MandateRow | null };

type Props = {
    owner: OwnerHeader;
    ytd: Totals;
    this_month: Totals & { label?: string };
    trend: { label: string; gross: number; net: number }[];
    properties: Property[];
    approvals: number;
    mandates: MandateRow[];
    bank: { has: boolean; masked: string | null; bank: string | null; awaiting_verification: boolean };
};

export default function OwnerOverview({ owner, ytd, this_month, trend, properties, approvals, mandates, bank }: Props) {
    const max = Math.max(1, ...trend.map((t) => t.gross));
    const firstName = owner.name.split(' ')[0];

    return (
        <OwnerLayout crumb="Dashboard" agencies={owner.agencies}>
            <Head title="My property" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader title={`Welcome, ${firstName}`} subtitle={`Your property${properties.length === 1 ? '' : 'ies'} managed by ${owner.agencies.join(', ') || 'your agency'}`} />
                <Flash />

                {approvals > 0 && (
                    <Link href="/owner/maintenance" className="mb-4 flex items-center justify-between gap-3 rounded-2xl bg-warning/10 border border-warning/30 px-5 py-3 text-[13px] hover:bg-warning/15 transition">
                        <span><b>{approvals} maintenance quote{approvals === 1 ? '' : 's'}</b> waiting for your approval.</span>
                        <span className="font-semibold text-brand-700">Review →</span>
                    </Link>
                )}
                {bank.awaiting_verification && (
                    <div className="mb-4 rounded-2xl bg-ink-50 border border-ink-200 px-5 py-3 text-[13px] text-ink-700">
                        Your new bank details are being verified by your agency. Payouts resume once they confirm them.
                    </div>
                )}
                {!bank.has && (
                    <Link href="/owner/banking" className="mb-4 block rounded-2xl bg-danger/5 border border-danger/30 px-5 py-3 text-[13px] text-danger hover:bg-danger/10">
                        Add your banking details so the agency can pay you. →
                    </Link>
                )}

                <SummaryStrip
                    title="Income this year"
                    cells={[
                        { label: 'Net income (year to date)', value: fmtR(ytd.net), sub: 'Gross rent less all deductions' },
                        { label: 'Gross rent (YTD)', value: fmtR(ytd.gross), sub: `${fmtR(this_month.gross)} this month` },
                        { label: 'Deductions (YTD)', value: fmtR(ytd.commission + ytd.maintenance + ytd.expenses), sub: `Commission ${fmtR(ytd.commission)} · Maintenance ${fmtR(ytd.maintenance)}`, tone: 'muted' },
                        { label: 'Your expenses (YTD)', value: fmtR(ytd.expenses), sub: 'Rates, levies, insurance…', tone: 'muted' },
                    ]}
                />

                <div className="grid lg:grid-cols-[1.4fr_1fr] gap-4">
                    <Card title="Monthly income" subtitle="Gross rent and what you keep after deductions" action={<Link href="/owner/finance" className="text-[12.5px] font-semibold text-brand-700">Details →</Link>}>
                        {trend.length === 0 ? <p className="text-[13px] text-ink-500">No income recorded yet this year.</p> : (
                            <div className="flex items-end gap-3 h-44">
                                {trend.map((t) => (
                                    <div key={t.label} className="flex-1 flex flex-col items-center gap-1.5 min-w-0">
                                        <div className="w-full h-36 flex items-end justify-center gap-1" title={`${t.label}: gross ${fmtR(t.gross)}, net ${fmtR(t.net)}`}>
                                            <div className="w-3 rounded-t bg-brand-200" style={{ height: `${(t.gross / max) * 100}%` }} />
                                            <div className="w-3 rounded-t bg-brand-600" style={{ height: `${(Math.max(0, t.net) / max) * 100}%` }} />
                                        </div>
                                        <span className="text-[11px] text-ink-500">{t.label}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                        <div className="flex gap-4 mt-3 text-[11px] text-ink-500">
                            <span className="flex items-center gap-1.5"><i className="w-2.5 h-2.5 rounded-sm bg-brand-200" /> Gross rent</span>
                            <span className="flex items-center gap-1.5"><i className="w-2.5 h-2.5 rounded-sm bg-brand-600" /> Net income</span>
                        </div>
                    </Card>

                    <Card title="Mandates" subtitle="What you signed with your agency">
                        {mandates.length === 0 ? <p className="text-[13px] text-ink-500">Your agent hasn’t captured a mandate yet.</p> : (
                            <ul className="space-y-3">
                                {mandates.map((m) => (
                                    <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                                        <div className="min-w-0">
                                            <div className="font-semibold truncate">{m.listing ?? 'General mandate'}</div>
                                            <div className="text-[11.5px] text-ink-500">{m.kind_label ?? 'Mandate'} · {m.type_label}{m.expires_label ? ` · until ${m.expires_label}` : ''}</div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <MandateBadge m={m} />
                                            {m.document_url && <a href={m.document_url} target="_blank" rel="noopener" className="text-[12px] font-semibold text-brand-700 hover:underline">View</a>}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>

                <Card title="My properties" action={<Link href="/owner/properties" className="text-[12.5px] font-semibold text-brand-700">All details →</Link>}>
                    <div className="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
                        {properties.map((p) => (
                            <Link key={p.id} href="/owner/properties" className="rounded-xl border border-ink-200 overflow-hidden hover:shadow-lift transition">
                                {p.image ? <img src={p.image} alt="" className="w-full h-32 object-cover" /> : <div className="w-full h-32 bg-ink-100" />}
                                <div className="p-3">
                                    <div className="font-semibold text-[13.5px] truncate">{p.title}</div>
                                    <div className="text-[12px] text-ink-500">{p.suburb ?? ''}</div>
                                    <div className="flex items-center justify-between mt-2 text-[12px]">
                                        {p.type === 'for_sale'
                                            ? <Pill tone={p.status === 'sold' ? 'success' : 'brand'}>{p.status === 'sold' ? 'Sold' : 'For sale'}</Pill>
                                            : p.tenant ? <Pill tone="success">Let</Pill> : <Pill tone="warning">Vacant</Pill>}
                                        {p.rent ? <span className="font-semibold">{fmtR(p.rent)} pm</span> : null}
                                    </div>
                                </div>
                            </Link>
                        ))}
                    </div>
                </Card>
            </section>
        </OwnerLayout>
    );
}
