import { FormEvent, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader, btnOutline, btnPrimary } from '@/Components/Dashboard/Charts';
import { Spinner } from '@/Components/Skeleton';
import { Card, Flash, OwnerHeader, Pill, fmtR, inputCls } from '@/Components/Owner/shared';

type Quote = {
    id: number; reference: string; contractor: string | null; total: number; vat: number;
    lines: { label: string; qty: number; amount: number }[]; notes: string | null;
    status: string; owner_status: string | null; owner_comment: string | null; awaiting_you: boolean;
};
type Req = { id: number; title: string; description: string; property: string | null; category: string; urgency: string; status: string; photos: string[]; created: string | null; quotes: Quote[] };

export default function OwnerMaintenance({ owner, requests, pending, limit }: { owner: OwnerHeader; requests: Req[]; pending: number; limit: number | null }) {
    const waiting = requests.filter((r) => r.quotes.some((q) => q.awaiting_you));
    const others = requests.filter((r) => !r.quotes.some((q) => q.awaiting_you));

    return (
        <OwnerLayout crumb="Maintenance" agencies={owner.agencies}>
            <Head title="Maintenance" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader title="Maintenance" subtitle="Approve repair quotes your agency sends you, and follow every job on your property" />
                <Flash />
                <LimitCard limit={limit} />

                <h2 className="text-[15px] font-semibold mb-3">Waiting for your approval {pending > 0 && <Pill tone="warning">{pending}</Pill>}</h2>
                {waiting.length === 0 ? <Card><p className="text-[13px] text-ink-500">Nothing to approve right now.</p></Card> : waiting.map((r) => <RequestCard key={r.id} r={r} />)}

                <h2 className="text-[15px] font-semibold mb-3 mt-6">All maintenance</h2>
                {others.length === 0 ? <Card><p className="text-[13px] text-ink-500">No maintenance requests yet.</p></Card> : others.map((r) => <RequestCard key={r.id} r={r} />)}
            </section>
        </OwnerLayout>
    );
}

function LimitCard({ limit }: { limit: number | null }) {
    const [value, setValue] = useState(limit !== null ? String(limit) : '');
    const [saving, setSaving] = useState(false);
    function save(e: FormEvent) {
        e.preventDefault();
        setSaving(true);
        router.post('/owner/approval-limit', { approval_limit: value === '' ? null : value }, { preserveScroll: true, onFinish: () => setSaving(false) });
    }
    return (
        <Card title="Your approval limit" subtitle="Repairs up to this amount can go ahead without asking you first. Emergencies (burst geyser, no water or power, security) always go ahead, and you’re told straight away.">
            <form onSubmit={save} className="flex flex-wrap items-end gap-3">
                <label className="text-[12px] font-semibold">Approve automatically up to (R)
                    <input type="number" min="0" step="100" className={inputCls + ' mt-1 w-48'} value={value} onChange={(e) => setValue(e.target.value)} placeholder="Ask me every time" />
                </label>
                <button type="submit" disabled={saving} className={btnOutline}>{saving && <Spinner size={14} />}Save limit</button>
                <span className="text-[12px] text-ink-500">{limit === null ? 'Currently: every non-emergency quote comes to you.' : `Currently: up to ${fmtR(limit)} goes ahead automatically.`}</span>
            </form>
        </Card>
    );
}

function RequestCard({ r }: { r: Req }) {
    return (
        <Card>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="text-[15px] font-semibold">{r.title}</h3>
                    <p className="text-[12px] text-ink-500">{r.property} · {r.category} · reported {r.created}</p>
                </div>
                <div className="flex gap-1.5">
                    {r.urgency === 'emergency' && <Pill tone="danger">Emergency</Pill>}
                    <Pill tone={r.status === 'completed' || r.status === 'paid' ? 'success' : 'muted'}>{r.status.replace('_', ' ')}</Pill>
                </div>
            </div>
            <p className="text-[13px] text-ink-700 mt-2">{r.description}</p>
            {r.photos.length > 0 && (
                <div className="flex gap-2 mt-3 overflow-x-auto">{r.photos.map((p) => <a key={p} href={p} target="_blank" rel="noopener"><img src={p} alt="" className="w-24 h-20 object-cover rounded-lg border border-ink-200" /></a>)}</div>
            )}
            {r.quotes.map((q) => <QuoteBox key={q.id} q={q} />)}
        </Card>
    );
}

function QuoteBox({ q }: { q: Quote }) {
    const [comment, setComment] = useState('');
    const [busy, setBusy] = useState<'' | 'approve' | 'decline'>('');
    const [error, setError] = useState('');
    function decide(decision: 'approve' | 'decline') {
        if (decision === 'decline' && !comment.trim()) { setError('Tell the agency why you are declining.'); return; }
        setBusy(decision);
        router.post(`/owner/maintenance/quotes/${q.id}/decide`, { decision, comment }, { preserveScroll: true, onError: (e) => setError(Object.values(e)[0] as string), onFinish: () => setBusy('') });
    }
    return (
        <div className={`mt-4 rounded-xl border p-4 ${q.awaiting_you ? 'border-warning/40 bg-warning/5' : 'border-ink-200 bg-ink-50'}`}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="text-[13px]"><b>{q.contractor ?? 'Contractor'}</b> · {q.reference}</div>
                <div className="flex items-center gap-2">
                    {q.owner_status === 'approved' && <Pill tone="success">You approved</Pill>}
                    {q.owner_status === 'declined' && <Pill tone="danger">You declined</Pill>}
                    {q.status === 'accepted' && <Pill tone="brand">Contractor appointed</Pill>}
                    <span className="text-[16px] font-semibold tabular-nums">{fmtR(q.total, 2)}</span>
                </div>
            </div>
            {q.lines.length > 0 && (
                <ul className="mt-2 text-[12.5px] text-ink-600 space-y-0.5">
                    {q.lines.map((l, i) => <li key={i} className="flex justify-between gap-3"><span>{l.qty} × {l.label}</span><span className="tabular-nums">{fmtR(l.amount, 2)}</span></li>)}
                    {q.vat > 0 && <li className="flex justify-between gap-3"><span>VAT</span><span className="tabular-nums">{fmtR(q.vat, 2)}</span></li>}
                </ul>
            )}
            {q.notes && <p className="text-[12px] text-ink-500 mt-2">{q.notes}</p>}
            {q.owner_comment && <p className="text-[12px] text-ink-600 mt-2">Your comment: “{q.owner_comment}”</p>}
            {q.awaiting_you && (
                <div className="mt-3 space-y-2">
                    <textarea className={inputCls + ' text-[13px]'} rows={2} value={comment} onChange={(e) => { setComment(e.target.value); setError(''); }} placeholder="Comment for the agency (required if you decline)" />
                    {error && <p className="text-[12px] text-danger">{error}</p>}
                    <div className="flex gap-2">
                        <button type="button" disabled={!!busy} onClick={() => decide('approve')} className={btnPrimary}>{busy === 'approve' && <Spinner size={14} />}Approve quote</button>
                        <button type="button" disabled={!!busy} onClick={() => decide('decline')} className={btnOutline}>{busy === 'decline' && <Spinner size={14} />}Decline</button>
                    </div>
                </div>
            )}
        </div>
    );
}
