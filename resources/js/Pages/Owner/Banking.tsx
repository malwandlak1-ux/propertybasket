import { FormEvent, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader, btnPrimary } from '@/Components/Dashboard/Charts';
import { Spinner } from '@/Components/Skeleton';
import { Card, Flash, OwnerHeader, Pill, inputCls } from '@/Components/Owner/shared';

type Bank = {
    bank_name: string | null; bank_account_holder: string | null; bank_account_masked: string | null; bank_branch_code: string | null;
    bank_account_type: string | null; awaiting_verification: boolean; changed_at: string | null; verified_at: string | null;
} | null;

export default function OwnerBanking({ owner, bank }: { owner: OwnerHeader; bank: Bank }) {
    const [form, setForm] = useState({
        bank_name: bank?.bank_name ?? '', bank_account_holder: bank?.bank_account_holder ?? '', bank_account_number: '',
        bank_branch_code: bank?.bank_branch_code ?? '', bank_account_type: bank?.bank_account_type ?? '', current_password: '',
    });
    const [letter, setLetter] = useState<File | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (k: keyof typeof form, v: string) => setForm((f) => ({ ...f, [k]: v }));

    function submit(e: FormEvent) {
        e.preventDefault();
        setSaving(true);
        router.post('/owner/banking', { ...form, confirmation_letter: letter }, {
            forceFormData: true, preserveScroll: true,
            onSuccess: () => { setForm((f) => ({ ...f, bank_account_number: '', current_password: '' })); setLetter(null); setErrors({}); },
            onError: (er) => setErrors(er as Record<string, string>), onFinish: () => setSaving(false),
        });
    }
    const err = (k: string) => errors[k] && <span className="text-danger text-[11px] block mt-1">{errors[k]}</span>;

    return (
        <OwnerLayout crumb="Banking Details" agencies={owner.agencies}>
            <Head title="Banking details" />
            <section className="px-4 sm:px-7 py-6 max-w-3xl">
                <PageHeader title="Banking Details" subtitle="Where your agency pays your rental income" />
                <Flash />

                <Card title="On file">
                    {bank?.bank_account_masked ? (
                        <div className="flex flex-wrap items-center gap-3 text-[14px]">
                            <b>{bank.bank_name}</b> · {bank.bank_account_holder} · {bank.bank_account_masked} · {bank.bank_account_type}
                            {bank.awaiting_verification
                                ? <Pill tone="warning">Being verified by your agency</Pill>
                                : <Pill tone="success">Verified{bank.verified_at ? ` ${bank.verified_at}` : ''}</Pill>}
                        </div>
                    ) : <p className="text-[13px] text-ink-500">No banking details yet.</p>}
                    {bank?.awaiting_verification && (
                        <p className="text-[12.5px] text-ink-600 mt-2">You changed these on {bank.changed_at}. To protect you from payment fraud, payouts are held until your agency checks them against your bank letter.</p>
                    )}
                </Card>

                <Card title={bank?.bank_account_masked ? 'Change banking details' : 'Add banking details'}
                    subtitle="For your protection: confirm with your password and upload a bank confirmation letter. Your agency is alerted and verifies the change before the next payout.">
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid sm:grid-cols-2 gap-3">
                            <label className="text-[12px] font-semibold">Bank<input className={inputCls + ' mt-1'} value={form.bank_name} onChange={(e) => set('bank_name', e.target.value)} required />{err('bank_name')}</label>
                            <label className="text-[12px] font-semibold">Account holder<input className={inputCls + ' mt-1'} value={form.bank_account_holder} onChange={(e) => set('bank_account_holder', e.target.value)} required />{err('bank_account_holder')}</label>
                            <label className="text-[12px] font-semibold">Account number<input inputMode="numeric" className={inputCls + ' mt-1'} value={form.bank_account_number} onChange={(e) => set('bank_account_number', e.target.value.replace(/\D/g, ''))} required />{err('bank_account_number')}</label>
                            <label className="text-[12px] font-semibold">Branch code<input inputMode="numeric" className={inputCls + ' mt-1'} value={form.bank_branch_code} onChange={(e) => set('bank_branch_code', e.target.value.replace(/\D/g, ''))} required />{err('bank_branch_code')}</label>
                            <label className="text-[12px] font-semibold">Account type
                                <select className={inputCls + ' mt-1'} value={form.bank_account_type} onChange={(e) => set('bank_account_type', e.target.value)} required>
                                    <option value="">Select…</option><option>Cheque / Current</option><option>Savings</option><option>Transmission</option>
                                </select>{err('bank_account_type')}
                            </label>
                            <label className="text-[12px] font-semibold">Bank confirmation letter (PDF or photo)
                                <input type="file" accept=".pdf,image/jpeg,image/png" className="mt-2 w-full text-[12px]" onChange={(e) => setLetter(e.target.files?.[0] ?? null)} required />{err('confirmation_letter')}
                            </label>
                        </div>
                        <label className="block text-[12px] font-semibold max-w-sm">Your Property Basket password
                            <input type="password" autoComplete="current-password" className={inputCls + ' mt-1'} value={form.current_password} onChange={(e) => set('current_password', e.target.value)} required />{err('current_password')}
                        </label>
                        <button type="submit" disabled={saving} className={btnPrimary}>{saving && <Spinner size={14} />}Save banking details</button>
                    </form>
                </Card>
            </section>
        </OwnerLayout>
    );
}
