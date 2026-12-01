import { FormEvent, useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { PageHeader } from '@/Components/Dashboard/Charts';
import { Spinner } from '@/Components/Skeleton';

type Conv = { id: number; title: string; subtitle: string | null; preview: string | null; unread: number };
type Msg = { id: number; body: string; sender: string | null; mine: boolean; at: string | null };

export default function OwnerMessages({ conversations, active, messages }: { conversations: Conv[]; active: { id: number; title: string; subtitle: string | null } | null; messages: Msg[] }) {
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);
    const end = useRef<HTMLDivElement>(null);
    useEffect(() => end.current?.scrollIntoView({ block: 'end' }), [messages.length]);

    function send(e: FormEvent) {
        e.preventDefault();
        if (!active || !body.trim()) return;
        setSending(true);
        router.post(`/owner/messages/${active.id}`, { body }, { preserveScroll: true, onSuccess: () => setBody(''), onFinish: () => setSending(false) });
    }

    return (
        <OwnerLayout crumb="Messages">
            <Head title="Messages" />
            <section className="px-4 sm:px-7 py-6">
                <PageHeader title="Messages" subtitle="Talk to your agent about your property" />
                <div className="bg-white rounded-2xl border border-ink-200/60 shadow-soft overflow-hidden grid md:grid-cols-[260px_1fr] min-h-[480px]">
                    <ul className="border-r border-ink-100 divide-y divide-ink-100">
                        {conversations.length === 0 && <li className="p-4 text-[13px] text-ink-500">No conversations yet.</li>}
                        {conversations.map((c) => (
                            <li key={c.id}>
                                <Link href={`/owner/messages?conversation_id=${c.id}`} preserveScroll className={`block px-4 py-3 hover:bg-ink-50 ${active?.id === c.id ? 'bg-brand-50' : ''}`}>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold text-[13.5px] truncate">{c.title}</span>
                                        {c.unread > 0 && <span className="text-[10px] font-bold bg-brand-600 text-white rounded-full px-1.5">{c.unread}</span>}
                                    </div>
                                    <div className="text-[11.5px] text-ink-500 truncate">{c.subtitle}{c.preview ? ` · ${c.preview}` : ''}</div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <div className="flex flex-col">
                        {active ? <>
                            <div className="px-5 py-3 border-b border-ink-100"><div className="font-semibold">{active.title}</div><div className="text-[12px] text-ink-500">{active.subtitle}</div></div>
                            <div className="flex-1 overflow-y-auto p-5 space-y-2 max-h-[420px]">
                                {messages.length === 0 && <p className="text-[13px] text-ink-500">Say hello to your agent.</p>}
                                {messages.map((m) => (
                                    <div key={m.id} className={`flex ${m.mine ? 'justify-end' : 'justify-start'}`}>
                                        <div className={`max-w-[75%] rounded-2xl px-3.5 py-2 text-[13.5px] ${m.mine ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-900'}`}>
                                            <div className="whitespace-pre-wrap">{m.body}</div>
                                            <div className={`text-[10.5px] mt-1 ${m.mine ? 'text-white/70' : 'text-ink-500'}`}>{m.at}</div>
                                        </div>
                                    </div>
                                ))}
                                <div ref={end} />
                            </div>
                            <form onSubmit={send} className="border-t border-ink-100 p-3 flex gap-2">
                                <textarea rows={1} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Type a message"
                                    onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(e as unknown as FormEvent); } }}
                                    className="flex-1 resize-none border border-ink-200 rounded-xl px-3 py-2 text-[13.5px] focus:outline-none focus:border-brand-300" />
                                <button type="submit" disabled={sending || !body.trim()} className="px-4 rounded-xl bg-brand-600 text-white text-[13px] font-semibold disabled:opacity-50 inline-flex items-center gap-2">{sending && <Spinner size={14} />}Send</button>
                            </form>
                        </> : <div className="p-6 text-[13px] text-ink-500">Choose a conversation.</div>}
                    </div>
                </div>
            </section>
        </OwnerLayout>
    );
}
