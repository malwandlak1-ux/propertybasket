import { Head, Link } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader } from '@/Components/Dashboard/Charts';
import { MandateBadge, MandateRow } from '@/Components/OwnerMandates';
import { Card, Flash, OwnerHeader, Pill, fmtR } from '@/Components/Owner/shared';

type Property = {
    id: number; title: string; suburb: string | null; image: string | null; type: string; status: string; address: string;
    rent: number | null; tenant: string | null; mandate: MandateRow | null;
    agent: { name: string; email: string | null; phone: string | null } | null;
    lease: { tenant: string | null; start: string | null; end: string | null; rent: number; deposit: number; escalation: number | null;
        rent_status: { period: string | null; status: string } | null; ends_in_days: number | null } | null;
    activity: { views: number; enquiries: number; viewings: number; offers: number; last_30_days: number };
};

export default function OwnerProperties({ owner, properties }: { owner: OwnerHeader; properties: Property[] }) {
    return (
        <OwnerLayout crumb="My Properties" agencies={owner.agencies}>
            <Head title="My properties" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader title="My Properties" subtitle="Lease, rent and marketing activity for each property" />
                <Flash />
                {properties.length === 0 && <Card><p className="text-[13px] text-ink-500">No properties linked to you yet.</p></Card>}
                {properties.map((p) => (
                    <Card key={p.id}>
                        <div className="flex flex-wrap gap-5">
                            {p.image ? <img src={p.image} alt="" className="w-full sm:w-56 h-40 object-cover rounded-xl" /> : <div className="w-full sm:w-56 h-40 rounded-xl bg-ink-100" />}
                            <div className="flex-1 min-w-[260px]">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-[17px] font-semibold tracking-tight">{p.title}</h2>
                                    {p.type === 'for_sale' ? <Pill tone={p.status === 'sold' ? 'success' : 'brand'}>{p.status === 'sold' ? 'Sold' : 'For sale'}</Pill>
                                        : p.lease ? <Pill tone="success">Let</Pill> : <Pill tone="warning">Vacant</Pill>}
                                </div>
                                <p className="text-[12.5px] text-ink-500 mt-0.5">{p.address}</p>
                                {p.agent && (
                                    <p className="text-[12.5px] mt-2">Your agent: <b>{p.agent.name}</b>
                                        {p.agent.phone && <> · <a className="text-brand-700 hover:underline" href={`tel:${p.agent.phone}`}>{p.agent.phone}</a></>}
                                        {' · '}<Link href="/owner/messages" className="text-brand-700 hover:underline">Message</Link>
                                    </p>
                                )}
                                {p.mandate && (
                                    <p className="text-[12.5px] mt-1 flex flex-wrap items-center gap-2">
                                        {p.mandate.kind_label ?? 'Mandate'} · {p.mandate.type_label}{p.mandate.expires_label ? ` · until ${p.mandate.expires_label}` : ''}
                                        <MandateBadge m={p.mandate} />
                                        {p.mandate.document_url && <a href={p.mandate.document_url} target="_blank" rel="noopener" className="font-semibold text-brand-700 hover:underline">Signed mandate</a>}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="grid md:grid-cols-2 gap-4 mt-5">
                            {p.type !== 'for_sale' && (
                                <div className="rounded-xl bg-ink-50 border border-ink-100 p-4">
                                    <p className="text-[11px] uppercase tracking-wider text-ink-400 mb-2">Lease</p>
                                    {p.lease ? (
                                        <dl className="grid grid-cols-2 gap-y-1.5 text-[13px]">
                                            <dt className="text-ink-500">Tenant</dt><dd className="font-semibold">{p.lease.tenant ?? '—'}</dd>
                                            <dt className="text-ink-500">Period</dt><dd>{p.lease.start} – {p.lease.end ?? 'open'}</dd>
                                            <dt className="text-ink-500">Rent</dt><dd className="font-semibold">{fmtR(p.lease.rent)} pm</dd>
                                            <dt className="text-ink-500">Deposit (in trust)</dt><dd>{fmtR(p.lease.deposit)}</dd>
                                            {p.lease.escalation !== null && <><dt className="text-ink-500">Annual increase</dt><dd>{p.lease.escalation}%</dd></>}
                                            <dt className="text-ink-500">Rent status</dt>
                                            <dd>{p.lease.rent_status
                                                ? <Pill tone={p.lease.rent_status.status === 'paid' ? 'success' : p.lease.rent_status.status === 'overdue' ? 'danger' : 'warning'}>{p.lease.rent_status.period} · {p.lease.rent_status.status}</Pill>
                                                : '—'}</dd>
                                        </dl>
                                    ) : <p className="text-[13px] text-ink-500">No current tenant. Your agent is letting it.</p>}
                                    {p.lease?.ends_in_days !== null && p.lease?.ends_in_days !== undefined && p.lease.ends_in_days <= 60 && p.lease.ends_in_days >= 0 && (
                                        <p className="mt-3 text-[12.5px] text-amber-700 font-semibold">The lease ends in {p.lease.ends_in_days} days. Tell your agent whether to renew.</p>
                                    )}
                                </div>
                            )}
                            <div className="rounded-xl bg-ink-50 border border-ink-100 p-4">
                                <p className="text-[11px] uppercase tracking-wider text-ink-400 mb-2">Marketing activity</p>
                                <div className="grid grid-cols-4 gap-2 text-center">
                                    {[['Views', p.activity.views], ['Enquiries', p.activity.enquiries], ['Viewings', p.activity.viewings], ['Offers', p.activity.offers]].map(([l, v]) => (
                                        <div key={l as string}><div className="text-[20px] font-semibold">{v}</div><div className="text-[11px] text-ink-500">{l}</div></div>
                                    ))}
                                </div>
                                <p className="text-[11.5px] text-ink-500 mt-2">{p.activity.last_30_days} new enquir{p.activity.last_30_days === 1 ? 'y' : 'ies'} in the last 30 days. Buyers’ and tenants’ details stay with your agent.</p>
                            </div>
                        </div>
                    </Card>
                ))}
            </section>
        </OwnerLayout>
    );
}
