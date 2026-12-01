import { Head, Link, router, usePage } from '@inertiajs/react';
import AgentLayout from '@/Layouts/AgentLayout';
import { FlashBanners, PageHeader, SummaryStrip } from '@/Components/Dashboard/Charts';
import { MandateList, MandateRow } from '@/Components/OwnerMandates';

type Owner = { id: number; name: string; email: string | null; phone: string | null; portal: 'none' | 'invited' | 'active'; mandates: MandateRow[] };

type Props = {
    agency: { id: number; name: string };
    owners: Owner[];
    mandate_types: Record<string, string>;
    mandate_kinds: Record<string, string>;
    counts: { owners: number; expiring: number; expired: number; no_document: number };
};

export default function AgentOwners({ agency, owners, mandate_types, mandate_kinds, counts }: Props) {
    const { flash } = usePage<{ flash?: { success?: string | null; error?: string | null } }>().props;

    function invite(o: Owner) {
        const email = o.email || prompt(`Email address for ${o.name}:`) || '';
        if (!email) return;
        if (!confirm(`Invite ${o.name} (${email}) to the Property Owner portal? They'll see their property, statements and signed mandate, and approve repair quotes.`)) return;
        router.post(`/owners/${o.id}/invite`, { email }, { preserveScroll: true });
    }

    return (
        <AgentLayout crumb="Property Owners" agencyName={agency.name}>
            <Head title="Property Owners" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader
                    title="Property Owners"
                    subtitle="The owners of your listings and the mandates they signed. Shared with your agency, never shown on published listings."
                    actions={<Link href="/agent/listings/create" className="inline-flex items-center gap-2 rounded-full bg-brand-700 text-white px-4 py-2.5 text-[13px] font-semibold hover:bg-brand-800">+ New listing</Link>}
                />
                <FlashBanners flash={flash} />

                <SummaryStrip
                    title="Mandates"
                    cells={[
                        { label: 'Owners', value: String(counts.owners), sub: 'On your listings' },
                        { label: 'Expiring', value: String(counts.expiring), sub: 'In the next 30 days', tone: counts.expiring ? 'warning' : 'muted' },
                        { label: 'Expired', value: String(counts.expired), sub: 'Renew with the owner', tone: counts.expired ? 'danger' : 'muted' },
                        { label: 'No signed copy', value: String(counts.no_document), sub: 'Upload the mandate', tone: counts.no_document ? 'warning' : 'muted' },
                    ]}
                />

                {owners.length === 0 ? (
                    <div className="bg-white rounded-2xl border border-ink-200/60 shadow-soft p-10 text-center text-ink-500 text-[14px]">
                        No property owners yet. When you create a listing, step 7 captures the owner and their mandate, and they appear here.
                    </div>
                ) : (
                    <div className="space-y-4">
                        {owners.map((o) => (
                            <div key={o.id} className="bg-white rounded-2xl border border-ink-200/60 shadow-soft p-5 pb-rise">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="text-[15px] font-semibold tracking-tight flex items-center gap-2">
                                        {o.name}
                                        {o.portal === 'active' && <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-success/15 text-success">PORTAL ACTIVE</span>}
                                        {o.portal === 'invited' && <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-brand-50 text-brand-700">INVITED</span>}
                                    </h3>
                                    {o.portal !== 'active' && (
                                        <button type="button" onClick={() => invite(o)}
                                            className="px-3.5 py-1.5 text-[12px] rounded-full bg-brand-700 text-white font-semibold hover:bg-brand-800">
                                            {o.portal === 'invited' ? 'Resend invite' : 'Invite to owner portal'}
                                        </button>
                                    )}
                                </div>
                                <p className="text-[12.5px] text-ink-500 mt-0.5 mb-3">
                                    {o.phone ? <a href={`tel:${o.phone}`} className="hover:underline">{o.phone}</a> : 'no phone'}
                                    {' · '}
                                    {o.email ? <a href={`mailto:${o.email}`} className="hover:underline">{o.email}</a> : 'no email'}
                                </p>
                                <MandateList mandates={o.mandates} types={mandate_types} kinds={mandate_kinds} />
                            </div>
                        ))}
                    </div>
                )}
            </section>
        </AgentLayout>
    );
}
