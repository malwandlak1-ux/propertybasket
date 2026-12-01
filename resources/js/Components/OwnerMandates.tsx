/**
 * Property owners' mandates (one per listing), shared by Agency → Property
 * Owners and Agent → Property Owners. The signed document opens through
 * /mandates/{id}/document, which checks who is asking.
 */
import { FormEvent, useState } from 'react';
import { router } from '@inertiajs/react';
import { createPortal } from 'react-dom';
import { Spinner } from '@/Components/Skeleton';

export type MandateRow = {
    id: number;
    listing_id: number | null;
    listing: string | null;
    listing_type: string | null;
    type: string;
    type_label: string;
    kind: 'sole' | 'open' | null;
    kind_label: string | null;
    starts_on: string | null;
    expires_on: string | null;
    expires_label: string | null;
    has_document: boolean;
    document_name: string | null;
    document_url: string | null;
    captured_by: string | null;
    status: 'active' | 'expiring' | 'expired';
    days_left: number | null;
};

export function MandateBadge({ m }: { m: MandateRow }) {
    if (m.status === 'expired') return <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-danger/10 text-danger whitespace-nowrap">EXPIRED</span>;
    if (m.status === 'expiring') return <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-warning/15 text-warning whitespace-nowrap">EXPIRES IN {m.days_left}D</span>;
    return <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-success/15 text-success whitespace-nowrap">ACTIVE</span>;
}

export function MandateList({ mandates, types, kinds }: { mandates: MandateRow[]; types: Record<string, string>; kinds: Record<string, string> }) {
    const [editing, setEditing] = useState<MandateRow | null>(null);
    if (mandates.length === 0) {
        return <p className="text-[12.5px] text-ink-400">No mandate captured yet. It’s added when an agent lists a property for this owner.</p>;
    }

    return (
        <>
            <ul className="divide-y divide-ink-100 border border-ink-100 rounded-xl">
                {mandates.map((m) => (
                    <li key={m.id} className="px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                        <div className="min-w-[200px] flex-1">
                            <div className="text-[13px] font-semibold">{m.listing ?? 'General mandate'}</div>
                            <div className="text-[11.5px] text-ink-500">
                                {m.kind_label ?? 'Mandate'} · {m.type_label}
                                {m.starts_on ? ` · from ${m.starts_on}` : ''}
                                {m.captured_by ? ` · captured by ${m.captured_by}` : ''}
                            </div>
                        </div>
                        <div className="text-[12px] text-ink-600 whitespace-nowrap">{m.expires_label ? `Until ${m.expires_label}` : 'No expiry date'}</div>
                        <MandateBadge m={m} />
                        {m.document_url ? (
                            <a href={m.document_url} target="_blank" rel="noopener" className="text-[12px] font-semibold text-brand-700 hover:underline whitespace-nowrap">View signed mandate</a>
                        ) : (
                            <span className="text-[12px] text-warning font-semibold whitespace-nowrap">No signed copy</span>
                        )}
                        <button type="button" onClick={() => setEditing(m)} className="text-[12px] px-3 py-1 rounded-full border border-ink-300 font-semibold hover:bg-ink-50">
                            {m.has_document ? 'Edit' : 'Edit / upload'}
                        </button>
                    </li>
                ))}
            </ul>
            {editing && <MandateModal m={editing} types={types} kinds={kinds} onClose={() => setEditing(null)} />}
        </>
    );
}

const inputCls = 'w-full text-[14px] px-3.5 py-2.5 border border-ink-200 rounded-xl bg-white focus:outline-none focus:border-brand-300 focus:ring-4 focus:ring-brand-100 transition';

function MandateModal({ m, types, kinds, onClose }: { m: MandateRow; types: Record<string, string>; kinds: Record<string, string>; onClose: () => void }) {
    const [form, setForm] = useState({ mandate_type: m.type, mandate_kind: m.kind ?? '', mandate_start: m.starts_on ?? '', mandate_end: m.expires_on ?? '' });
    const [file, setFile] = useState<File | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(e: FormEvent) {
        e.preventDefault();
        setSaving(true);
        router.post(`/mandates/${m.id}`, { ...form, mandate_document: file }, {
            forceFormData: true, preserveScroll: true,
            onSuccess: onClose, onError: (er) => setErrors(er as Record<string, string>), onFinish: () => setSaving(false),
        });
    }

    return createPortal(
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink-900/50" onClick={onClose} role="dialog" aria-modal="true">
            <form onSubmit={submit} onClick={(e) => e.stopPropagation()} className="bg-white rounded-2xl shadow-lift w-full max-w-lg p-6 space-y-4">
                <div>
                    <h2 className="text-[18px] font-semibold tracking-tight">Mandate · {m.listing ?? 'General'}</h2>
                    <p className="text-[12px] text-ink-500 mt-0.5">Private between the agent and the agency.</p>
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <label className="block text-[12px] font-semibold">Mandate
                        <select className={inputCls + ' mt-1.5'} value={form.mandate_kind} onChange={(e) => setForm({ ...form, mandate_kind: e.target.value })}>
                            <option value="">Select…</option>
                            {Object.entries(kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                    </label>
                    <label className="block text-[12px] font-semibold">Mandate for
                        <select className={inputCls + ' mt-1.5'} value={form.mandate_type} onChange={(e) => setForm({ ...form, mandate_type: e.target.value })}>
                            {Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                    </label>
                    <label className="block text-[12px] font-semibold">Start date
                        <input type="date" className={inputCls + ' mt-1.5'} value={form.mandate_start} onChange={(e) => setForm({ ...form, mandate_start: e.target.value })} />
                    </label>
                    <label className="block text-[12px] font-semibold">Expiry date
                        <input type="date" className={inputCls + ' mt-1.5'} value={form.mandate_end} min={form.mandate_start || undefined} onChange={(e) => setForm({ ...form, mandate_end: e.target.value })} />
                    </label>
                </div>
                {errors.mandate_end && <p className="text-[12px] text-danger">{errors.mandate_end}</p>}
                <label className="block text-[12px] font-semibold">{m.has_document ? 'Replace the signed mandate' : 'Upload the signed mandate'} (PDF or photo, max 10 MB)
                    <input type="file" accept=".pdf,image/jpeg,image/png" className="mt-1.5 w-full text-[12px]" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                </label>
                {m.document_name && !file && <p className="text-[11.5px] text-ink-500 -mt-2">On file: {m.document_name}</p>}
                {errors.mandate_document && <p className="text-[12px] text-danger">{errors.mandate_document}</p>}
                <div className="flex justify-end gap-2 pt-1">
                    <button type="button" onClick={onClose} className="px-4 py-2.5 text-[13px] rounded-full border border-ink-200 font-semibold hover:bg-ink-50">Cancel</button>
                    <button type="submit" disabled={saving} className="inline-flex items-center gap-2 rounded-full bg-brand-700 text-white px-4 py-2.5 text-[13px] font-semibold hover:bg-brand-800 disabled:opacity-60">
                        {saving && <Spinner size={14} />}Save
                    </button>
                </div>
            </form>
        </div>,
        document.body,
    );
}
