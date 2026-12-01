import { Head } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader } from '@/Components/Dashboard/Charts';
import { MandateBadge, MandateRow } from '@/Components/OwnerMandates';
import { Card, Flash, OwnerHeader } from '@/Components/Owner/shared';

type Doc = { label: string; url: string };
type Props = {
    owner: OwnerHeader;
    mandates: MandateRow[];
    leases: { id: number; property: string | null; status: string; period: string; url: string }[];
    inspections: { id: number; property: string | null; type: string; date: string | null; url: string }[];
    statements: Doc[];
    year_summaries: Doc[];
};

const Row = ({ title, meta, url, right }: { title: string; meta?: string; url: string | null; right?: React.ReactNode }) => (
    <li className="py-2.5 flex flex-wrap items-center gap-3 text-[13px]">
        <div className="flex-1 min-w-[200px]"><div className="font-semibold">{title}</div>{meta && <div className="text-[11.5px] text-ink-500">{meta}</div>}</div>
        {right}
        {url ? <a href={url} target="_blank" rel="noopener" className="text-[12.5px] font-semibold text-brand-700 hover:underline">Open</a> : <span className="text-[12px] text-ink-400">Not uploaded yet</span>}
    </li>
);

export default function OwnerDocuments({ owner, mandates, leases, inspections, statements, year_summaries }: Props) {
    return (
        <OwnerLayout crumb="Documents" agencies={owner.agencies}>
            <Head title="Documents" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader title="Documents" subtitle="Your mandate, leases, inspection reports and statements" />
                <Flash />
                <div className="grid lg:grid-cols-2 gap-4">
                    <Card title="Signed mandates" subtitle="Available once your agent uploads the signed copy">
                        <ul className="divide-y divide-ink-100">
                            {mandates.length === 0 && <li className="py-2 text-[13px] text-ink-500">No mandate yet.</li>}
                            {mandates.map((m) => <Row key={m.id} title={m.listing ?? 'General mandate'} meta={`${m.kind_label ?? 'Mandate'} · ${m.type_label}${m.expires_label ? ` · until ${m.expires_label}` : ''}`} url={m.document_url} right={<MandateBadge m={m} />} />)}
                        </ul>
                    </Card>
                    <Card title="Lease agreements">
                        <ul className="divide-y divide-ink-100">
                            {leases.length === 0 && <li className="py-2 text-[13px] text-ink-500">No leases yet.</li>}
                            {leases.map((l) => <Row key={l.id} title={l.property ?? 'Lease'} meta={`${l.period} · ${l.status}`} url={l.url} />)}
                        </ul>
                    </Card>
                    <Card title="Inspection reports" subtitle="Move-in and move-out inspections">
                        <ul className="divide-y divide-ink-100">
                            {inspections.length === 0 && <li className="py-2 text-[13px] text-ink-500">No completed inspections yet.</li>}
                            {inspections.map((i) => <Row key={i.id} title={`${i.property ?? 'Property'} · ${i.type.replace('_', '-')}`} meta={i.date ?? undefined} url={i.url} />)}
                        </ul>
                    </Card>
                    <Card title="Statements" subtitle="Monthly statements and year summaries for your tax return">
                        <ul className="divide-y divide-ink-100">
                            {year_summaries.map((s) => <Row key={s.url} title={s.label} url={s.url} />)}
                            {statements.map((s) => <Row key={s.url} title={`Statement · ${s.label}`} url={s.url} />)}
                        </ul>
                    </Card>
                </div>
            </section>
        </OwnerLayout>
    );
}
