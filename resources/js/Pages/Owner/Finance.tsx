import { FormEvent, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader, SummaryStrip, btnPrimary, selectCls, thRowCls } from '@/Components/Dashboard/Charts';
import { Spinner } from '@/Components/Skeleton';
import { Card, Flash, OwnerHeader, fmtR, inputCls } from '@/Components/Owner/shared';

type Month = { month: string; label: string; gross: number; commission: number; maintenance: number; expenses: number; net: number; paid_to_you: number };
type Expense = { id: number; date: string; date_label: string; category: string; category_label: string; description: string | null; property: string | null; amount: number; receipt_url: string | null };

type Props = {
    owner: OwnerHeader;
    statement: { year: number; months: Month[]; ytd: Omit<Month, 'month' | 'label'> };
    years: number[];
    filters: { year: number; property: number | null };
    properties: { id: number; title: string }[];
    expenses: Expense[];
    categories: Record<string, string>;
};

export default function OwnerFinance({ owner, statement, years, filters, properties, expenses, categories }: Props) {
    const t = statement.ytd;
    const go = (patch: Partial<Props['filters']>) => router.get('/owner/finance', { ...filters, ...patch }, { preserveState: true, preserveScroll: true });

    return (
        <OwnerLayout crumb="Income & Expenses" agencies={owner.agencies}>
            <Head title="Income & expenses" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader
                    title="Income & Expenses"
                    subtitle="Gross rent with every deduction listed, and the expenses you pay yourself"
                    actions={<>
                        <select className={selectCls} value={filters.year} onChange={(e) => go({ year: Number(e.target.value) })}>{years.map((y) => <option key={y}>{y}</option>)}</select>
                        {properties.length > 1 && (
                            <select className={selectCls} value={filters.property ?? ''} onChange={(e) => go({ property: e.target.value ? Number(e.target.value) : null })}>
                                <option value="">All properties</option>
                                {properties.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}
                            </select>
                        )}
                        <a href={`/owner/statements/${filters.year}.pdf`} target="_blank" rel="noopener" className="inline-flex items-center rounded-full border border-ink-900/70 px-4 py-2 text-[13px] font-semibold hover:bg-white">Year summary PDF</a>
                    </>}
                />
                <Flash />

                <SummaryStrip
                    title={`${statement.year} totals`}
                    cells={[
                        { label: `Net income ${statement.year}`, value: fmtR(t.net), sub: 'Gross rent less all deductions' },
                        { label: 'Gross rent', value: fmtR(t.gross), sub: `Paid to you ${fmtR(t.paid_to_you)}` },
                        { label: 'Agency commission', value: fmtR(t.commission), tone: 'muted', sub: 'Agency + agent share' },
                        { label: 'Maintenance', value: fmtR(t.maintenance), tone: 'muted', sub: 'Repairs paid' },
                        { label: 'Your expenses', value: fmtR(t.expenses), tone: 'muted', sub: 'Captured below' },
                    ]}
                />

                <Card title="Month by month" subtitle="Download any month as a statement">
                    <div className="overflow-x-auto -mx-5">
                        <table className="w-full min-w-[720px] text-[13px]">
                            <thead><tr className={thRowCls}>
                                <th className="px-5 py-2.5">Month</th><th className="px-3 py-2.5 text-right">Gross rent</th><th className="px-3 py-2.5 text-right">− Commission</th>
                                <th className="px-3 py-2.5 text-right">− Maintenance</th><th className="px-3 py-2.5 text-right">− Your expenses</th><th className="px-3 py-2.5 text-right">Net</th><th className="px-5 py-2.5" />
                            </tr></thead>
                            <tbody>
                                {statement.months.slice().reverse().map((m) => (
                                    <tr key={m.month} className="border-b border-ink-100">
                                        <td className="px-5 py-2.5 font-semibold">{m.label} {statement.year}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{fmtR(m.gross)}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-ink-500">{fmtR(m.commission)}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-ink-500">{fmtR(m.maintenance)}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-ink-500">{fmtR(m.expenses)}</td>
                                        <td className={`px-3 py-2.5 text-right tabular-nums font-semibold ${m.net < 0 ? 'text-danger' : ''}`}>{fmtR(m.net)}</td>
                                        <td className="px-5 py-2.5 text-right"><a href={`/owner/statements/${m.month}.pdf`} target="_blank" rel="noopener" className="text-[12px] font-semibold text-brand-700 hover:underline">Statement</a></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <div className="grid lg:grid-cols-[1fr_1.4fr] gap-4">
                    <AddExpense properties={properties} categories={categories} />
                    <Card title="Your expenses" subtitle="Expenses you pay yourself, e.g. rates & taxes when the tenant doesn’t">
                        {expenses.length === 0 ? <p className="text-[13px] text-ink-500">Nothing captured yet.</p> : (
                            <ul className="divide-y divide-ink-100">
                                {expenses.map((e) => (
                                    <li key={e.id} className="py-2.5 flex flex-wrap items-center gap-3 text-[13px]">
                                        <div className="flex-1 min-w-[180px]">
                                            <div className="font-semibold">{e.category_label}{e.description ? ` · ${e.description}` : ''}</div>
                                            <div className="text-[11.5px] text-ink-500">{e.date_label}{e.property ? ` · ${e.property}` : ''}</div>
                                        </div>
                                        {e.receipt_url && <a href={e.receipt_url} target="_blank" rel="noopener" className="text-[12px] text-brand-700 hover:underline">Receipt</a>}
                                        <span className="font-semibold tabular-nums">{fmtR(e.amount, 2)}</span>
                                        <button type="button" className="text-[12px] text-ink-400 hover:text-danger"
                                            onClick={() => confirm('Remove this expense?') && router.delete(`/owner/expenses/${e.id}`, { preserveScroll: true })}>Remove</button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </section>
        </OwnerLayout>
    );
}

function AddExpense({ properties, categories }: { properties: { id: number; title: string }[]; categories: Record<string, string> }) {
    const blank = { category: 'rates_taxes', listing_id: properties.length === 1 ? String(properties[0].id) : '', description: '', amount: '', incurred_on: new Date().toISOString().slice(0, 10) };
    const [form, setForm] = useState(blank);
    const [receipt, setReceipt] = useState<File | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(e: FormEvent) {
        e.preventDefault();
        setSaving(true);
        router.post('/owner/expenses', { ...form, receipt }, {
            forceFormData: true, preserveScroll: true,
            onSuccess: () => { setForm(blank); setReceipt(null); setErrors({}); },
            onError: (er) => setErrors(er as Record<string, string>), onFinish: () => setSaving(false),
        });
    }

    return (
        <Card title="Add an expense">
            <form onSubmit={submit} className="space-y-3">
                <div className="grid grid-cols-2 gap-3">
                    <label className="text-[12px] font-semibold">Category
                        <select className={inputCls + ' mt-1'} value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                            {Object.entries(categories).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                    </label>
                    <label className="text-[12px] font-semibold">Property
                        <select className={inputCls + ' mt-1'} value={form.listing_id} onChange={(e) => setForm({ ...form, listing_id: e.target.value })}>
                            {properties.length > 1 && <option value="">All / general</option>}
                            {properties.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}
                        </select>
                    </label>
                    <label className="text-[12px] font-semibold">Amount (R)
                        <input type="number" min="0" step="0.01" className={inputCls + ' mt-1'} value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} required />
                        {errors.amount && <span className="text-danger text-[11px]">{errors.amount}</span>}
                    </label>
                    <label className="text-[12px] font-semibold">Date paid
                        <input type="date" className={inputCls + ' mt-1'} value={form.incurred_on} onChange={(e) => setForm({ ...form, incurred_on: e.target.value })} required />
                        {errors.incurred_on && <span className="text-danger text-[11px]">{errors.incurred_on}</span>}
                    </label>
                </div>
                <label className="block text-[12px] font-semibold">Description (optional)
                    <input className={inputCls + ' mt-1'} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} placeholder="e.g. City of Tshwane, March" />
                </label>
                <label className="block text-[12px] font-semibold">Receipt (optional, PDF or photo)
                    <input type="file" accept=".pdf,image/jpeg,image/png" className="mt-1 w-full text-[12px]" onChange={(e) => setReceipt(e.target.files?.[0] ?? null)} />
                </label>
                <button type="submit" disabled={saving} className={btnPrimary}>{saving && <Spinner size={14} />}Add expense</button>
            </form>
        </Card>
    );
}
