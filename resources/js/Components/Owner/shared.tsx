/** Small pieces shared by the Property Owner portal pages. */
import { ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { FlashBanners } from '@/Components/Dashboard/Charts';

export type OwnerHeader = { name: string; agencies: string[] };

export const fmtR = (n: number | null | undefined, decimals = 0) =>
    'R ' + (n ?? 0).toLocaleString('en-ZA', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).replace(/,/g, ' ');

export function Flash() {
    const { flash } = usePage<{ flash?: { success?: string | null; error?: string | null } }>().props;
    return <FlashBanners flash={flash} />;
}

export function Card({ title, subtitle, action, children, className = '' }: { title?: ReactNode; subtitle?: ReactNode; action?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={`bg-white rounded-2xl border border-ink-200/60 shadow-soft p-5 mb-4 pb-rise ${className}`}>
            {(title || action) && (
                <div className="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div>
                        {title && <h2 className="text-[16px] font-semibold tracking-tight">{title}</h2>}
                        {subtitle && <p className="text-[12px] text-ink-500 mt-0.5">{subtitle}</p>}
                    </div>
                    {action}
                </div>
            )}
            {children}
        </section>
    );
}

export function Pill({ tone, children }: { tone: 'success' | 'warning' | 'danger' | 'brand' | 'muted'; children: ReactNode }) {
    const cls = { success: 'bg-success/15 text-success', warning: 'bg-warning/15 text-amber-700', danger: 'bg-danger/10 text-danger', brand: 'bg-brand-50 text-brand-700', muted: 'bg-ink-100 text-ink-600' }[tone];
    return <span className={`text-[10.5px] font-bold px-2 py-0.5 rounded-full uppercase tracking-wide whitespace-nowrap ${cls}`}>{children}</span>;
}

export const inputCls = 'w-full text-[14px] px-3.5 py-2.5 border border-ink-200 rounded-xl bg-white focus:outline-none focus:border-brand-300 focus:ring-4 focus:ring-brand-100 transition';
