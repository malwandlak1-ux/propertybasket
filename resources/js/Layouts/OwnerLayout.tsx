import { ReactNode } from 'react';
import Shell, { ShellNavItem } from '@/Components/Dashboard/Shell';

/** Property Owner portal (owners invited by their agent). */
type Props = { children: ReactNode; crumb?: string; agencies?: string[] };

const svg = (d: ReactNode) => <svg className="nav-icon w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2}>{d}</svg>;
const I = {
    dashboard: svg(<><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></>),
    home:      svg(<><path d="M3 11l9-8 9 8" /><path d="M5 10v10h14V10" /></>),
    money:     svg(<><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" /></>),
    maint:     svg(<path d="M14 6.5a2 2 0 1 0-4 0M9 12l-7 7 3 3 7-7M14 12l4-4 4 4-4 4z" />),
    docs:      svg(<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>),
    bank:      svg(<><path d="M3 10h18M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18M12 3l9 5H3z" /></>),
    messages:  svg(<path d="M21 11.5a8.38 8.38 0 0 1-8.5 8.5 8.5 8.5 0 0 1-3.6-.8L3 21l1.9-5.7a8.5 8.5 0 0 1 16.1-3.8z" />),
};

export default function OwnerLayout({ children, crumb = 'Dashboard', agencies = [] }: Props) {
    const path = typeof window !== 'undefined' ? window.location.pathname : '';
    const isActive = (p: string) => (p === '/owner' ? path === p : path.startsWith(p));

    const mine: ShellNavItem[] = [
        { label: 'Dashboard', href: '/owner', icon: I.dashboard },
        { label: 'My Properties', href: '/owner/properties', icon: I.home },
        { label: 'Income & Expenses', href: '/owner/finance', icon: I.money },
    ];
    const manage: ShellNavItem[] = [
        { label: 'Maintenance', href: '/owner/maintenance', icon: I.maint },
        { label: 'Documents', href: '/owner/documents', icon: I.docs },
        { label: 'Messages', href: '/owner/messages', icon: I.messages },
    ];
    const account: ShellNavItem[] = [{ label: 'Banking Details', href: '/owner/banking', icon: I.bank }];

    return (
        <Shell
            sections={[{ label: 'My property', items: mine }, { label: 'With my agent', items: manage }, { label: 'Account', items: account }]}
            isActive={isActive}
            crumb={crumb}
            crumbPrefix="Property Owner"
            accountSubtitle={agencies.length ? `Managed by ${agencies.join(', ')}` : 'Property Owner'}
            searchPlaceholder="Search…"
        >
            {children}
        </Shell>
    );
}
