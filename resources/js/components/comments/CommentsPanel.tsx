import { Fragment, useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Check, MapPin, MessageSquarePlus, RotateCcw, Trash2, X } from 'lucide-react';
import { commentsApi, MENTION_RE, mentionToken, type CommentThread, type Person } from '@/services/collaboration';
import { Avatar } from '@/components/ui/Avatar';
import { Button, IconButton } from '@/components/ui/Button';
import { ErrorState, Spinner } from '@/components/ui/Feedback';
import { toast } from '@/stores/toastStore';
import { formatRelative } from '@/utils/format';
import { cn } from '@/utils/cn';

/** Renders mention tokens as highlighted names. Text stays text — no HTML injection possible. */
export function CommentBody({ body }: { body: string }) {
    const parts: ReactNode[] = [];
    let last = 0;
    for (const match of body.matchAll(MENTION_RE)) {
        const index = match.index ?? 0;
        if (index > last) parts.push(body.slice(last, index));
        parts.push(
            <span key={index} className="rounded bg-accent-soft px-0.5 font-medium text-accent">
                @{match[1]}
            </span>,
        );
        last = index + match[0].length;
    }
    if (last < body.length) parts.push(body.slice(last));
    return <p className="whitespace-pre-wrap break-words text-[13px]">{parts.map((p, i) => (typeof p === 'string' ? <Fragment key={i}>{p}</Fragment> : p))}</p>;
}

/**
 * Textarea with @-mention suggestions (people who can view the document).
 * The visible text shows "@Name"; on submit names are converted to tokens.
 */
function Composer({ documentId, placeholder, onSubmit, autoFocus, submitLabel }: { documentId: string; placeholder: string; onSubmit: (body: string) => Promise<void>; autoFocus?: boolean; submitLabel: string }) {
    const { t } = useTranslation();
    const [text, setText] = useState('');
    const [mentions, setMentions] = useState<Person[]>([]);
    const [query, setQuery] = useState<string | null>(null);
    const [highlight, setHighlight] = useState(0);
    const [busy, setBusy] = useState(false);
    const ref = useRef<HTMLTextAreaElement>(null);
    const people = useQuery({ queryKey: ['people', documentId], queryFn: () => commentsApi.people(documentId), enabled: query !== null, staleTime: 60_000 });
    const suggestions = (people.data ?? []).filter((p) => query !== null && (p.name + p.email).toLowerCase().includes(query.toLowerCase())).slice(0, 6);

    const detect = (value: string, caret: number) => {
        const match = /(^|\s)@([\w.-]{0,30})$/.exec(value.slice(0, caret));
        setQuery(match ? match[2]! : null);
        setHighlight(0);
    };

    const pick = (person: Person) => {
        const el = ref.current!;
        const caret = el.selectionStart;
        const before = text.slice(0, caret).replace(/@([\w.-]{0,30})$/, `@${person.name} `);
        setText(before + text.slice(caret));
        setMentions((m) => (m.some((x) => x.id === person.id) ? m : [...m, person]));
        setQuery(null);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(before.length, before.length);
        });
    };

    const submit = async () => {
        let body = text.trim();
        if (!body) return;
        // Longest names first so "Ann Lee" wins over "Ann".
        for (const person of [...mentions].sort((a, b) => b.name.length - a.name.length)) {
            body = body.split(`@${person.name}`).join(mentionToken(person));
        }
        setBusy(true);
        try {
            await onSubmit(body);
            setText('');
            setMentions([]);
        } finally {
            setBusy(false);
        }
    };

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (query !== null && suggestions.length) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                setHighlight((h) => (h + (e.key === 'ArrowDown' ? 1 : -1) + suggestions.length) % suggestions.length);
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                pick(suggestions[highlight]!);
                return;
            }
            if (e.key === 'Escape') {
                setQuery(null);
                return;
            }
        }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            void submit();
        }
    };

    return (
        <div className="relative">
            <textarea
                ref={ref}
                value={text}
                autoFocus={autoFocus}
                aria-label={placeholder}
                placeholder={placeholder}
                rows={2}
                maxLength={5000}
                onChange={(e) => {
                    setText(e.target.value);
                    detect(e.target.value, e.target.selectionStart);
                }}
                onKeyDown={onKeyDown}
                className="w-full resize-y rounded-md border border-line bg-surface px-2.5 py-2 text-[13px] placeholder:text-subtle focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25"
            />
            {query !== null && suggestions.length > 0 && (
                <ul role="listbox" aria-label={t('comments.mention')} className="absolute bottom-full left-0 z-20 mb-1 w-64 rounded-lg border border-line bg-surface p-1 shadow-pop">
                    {suggestions.map((p, i) => (
                        <li key={p.id} role="option" aria-selected={i === highlight}>
                            <button
                                type="button"
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    pick(p);
                                }}
                                className={cn('flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-[13px]', i === highlight && 'bg-surface-2')}
                            >
                                <Avatar name={p.name} size="sm" />
                                <span className="min-w-0">
                                    <span className="block truncate">{p.name}</span>
                                    <span className="block truncate text-[11px] text-muted">{p.email}</span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="mt-1.5 flex items-center justify-between">
                <span className="text-[11px] text-subtle">{t('comments.hint')}</span>
                <Button size="sm" variant="primary" loading={busy} disabled={!text.trim()} onClick={() => void submit()}>
                    {submitLabel}
                </Button>
            </div>
        </div>
    );
}

function Thread({ thread, documentId, active, onFocus, refresh }: { thread: CommentThread; documentId: string; active: boolean; onFocus: () => void; refresh: () => void }) {
    const { t } = useTranslation();
    const [replying, setReplying] = useState(false);
    const ref = useRef<HTMLLIElement>(null);

    useEffect(() => {
        if (active) ref.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }, [active]);

    const act = (p: Promise<unknown>) => p.then(refresh, (e: Error) => toast.error(e.message));

    return (
        <li ref={ref} className={cn('rounded-lg border bg-surface p-3', active ? 'border-accent ring-2 ring-accent/20' : 'border-line')}>
            <div className="flex items-start gap-2">
                <Avatar name={thread.user?.name ?? '?'} size="sm" />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-baseline gap-x-1.5">
                        <span className="text-[13px] font-medium">{thread.user?.name}</span>
                        <span className="text-[11px] text-subtle">{formatRelative(thread.created_at)}</span>
                        {thread.page_number && (
                            <button type="button" onClick={onFocus} className="inline-flex items-center gap-0.5 text-[11px] text-accent hover:underline">
                                <MapPin className="size-3" aria-hidden="true" /> {t('comments.page', { page: thread.page_number })}
                            </button>
                        )}
                    </div>
                    <CommentBody body={thread.body} />
                </div>
                <div className="flex shrink-0">
                    {thread.can_reply && (
                        <IconButton size="sm" label={thread.resolved ? t('comments.reopen') : t('comments.resolve')} onClick={() => void act(commentsApi.resolve(thread.id, !thread.resolved))}>
                            {thread.resolved ? <RotateCcw className="size-3.5" /> : <Check className="size-3.5" />}
                        </IconButton>
                    )}
                    {thread.can_delete && (
                        <IconButton size="sm" label={t('app.delete')} className="hover:text-danger" onClick={() => void act(commentsApi.remove(thread.id))}>
                            <Trash2 className="size-3.5" />
                        </IconButton>
                    )}
                </div>
            </div>

            {thread.replies.length > 0 && (
                <ul className="mt-2 space-y-2 border-l-2 border-line pl-3">
                    {thread.replies.map((r) => (
                        <li key={r.id} className="group">
                            <div className="flex items-baseline gap-1.5">
                                <span className="text-[12.5px] font-medium">{r.user?.name}</span>
                                <span className="text-[11px] text-subtle">{formatRelative(r.created_at)}</span>
                                {r.can_delete && (
                                    <button type="button" aria-label={t('app.delete')} className="ml-auto text-subtle opacity-0 hover:text-danger group-hover:opacity-100 focus:opacity-100" onClick={() => void act(commentsApi.removeReply(r.id))}>
                                        <X className="size-3" />
                                    </button>
                                )}
                            </div>
                            <CommentBody body={r.body} />
                        </li>
                    ))}
                </ul>
            )}

            {thread.resolved && thread.resolved_by && <p className="mt-2 text-[11.5px] text-success">{t('comments.resolved_by', { name: thread.resolved_by.name })}</p>}

            {thread.can_reply &&
                (replying ? (
                    <div className="mt-2">
                        <Composer
                            documentId={documentId}
                            autoFocus
                            placeholder={t('comments.reply_placeholder')}
                            submitLabel={t('comments.reply')}
                            onSubmit={async (body) => {
                                await commentsApi.reply(thread.id, body);
                                setReplying(false);
                                refresh();
                            }}
                        />
                    </div>
                ) : (
                    <button type="button" onClick={() => setReplying(true)} className="mt-2 text-[12px] font-medium text-accent hover:underline">
                        {t('comments.reply')}
                    </button>
                ))}
        </li>
    );
}

export interface PendingPin {
    page: number;
    x: number;
    y: number;
}

export function CommentsPanel({
    documentId,
    canComment,
    activeId,
    onFocusThread,
    pinning,
    onTogglePinning,
    pendingPin,
    onClearPin,
    currentPage,
}: {
    documentId: string;
    canComment: boolean;
    activeId: string | null;
    onFocusThread: (thread: CommentThread) => void;
    pinning: boolean;
    onTogglePinning: () => void;
    pendingPin: PendingPin | null;
    onClearPin: () => void;
    currentPage: number;
}) {
    const { t } = useTranslation();
    const client = useQueryClient();
    const [status, setStatus] = useState<'open' | 'resolved'>('open');
    const threads = useQuery({ queryKey: ['comments', documentId, status], queryFn: () => commentsApi.list(documentId, status) });
    const refresh = () => void client.invalidateQueries({ queryKey: ['comments', documentId] });

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center gap-1 border-b border-line px-3 py-2">
                {(['open', 'resolved'] as const).map((s) => (
                    <button
                        key={s}
                        type="button"
                        aria-pressed={status === s}
                        onClick={() => setStatus(s)}
                        className={cn('rounded px-2 py-1 text-[12.5px] font-medium', status === s ? 'bg-surface-3 text-ink' : 'text-muted hover:text-ink')}
                    >
                        {t(`comments.${s}`)} {threads.data?.meta ? `(${String(threads.data.meta[s] ?? 0)})` : ''}
                    </button>
                ))}
            </div>

            {canComment && (
                <div className="border-b border-line p-3">
                    {pendingPin ? (
                        <p className="mb-1.5 flex items-center gap-1 text-[12px] text-accent">
                            <MapPin className="size-3.5" aria-hidden="true" /> {t('comments.pinned_to', { page: pendingPin.page })}
                            <button type="button" className="ml-auto text-muted hover:text-ink" onClick={onClearPin}>
                                {t('app.cancel')}
                            </button>
                        </p>
                    ) : (
                        <Button size="sm" variant={pinning ? 'primary' : 'ghost'} className="mb-1.5" icon={<MessageSquarePlus className="size-4" />} onClick={onTogglePinning}>
                            {pinning ? t('comments.click_page') : t('comments.pin_on_page')}
                        </Button>
                    )}
                    <Composer
                        documentId={documentId}
                        placeholder={t('comments.placeholder')}
                        submitLabel={t('comments.post')}
                        onSubmit={async (body) => {
                            await commentsApi.create(documentId, pendingPin ? { body, page_number: pendingPin.page, x: pendingPin.x, y: pendingPin.y } : { body, page_number: currentPage });
                            onClearPin();
                            setStatus('open');
                            refresh();
                        }}
                    />
                </div>
            )}

            <div className="min-h-0 flex-1 overflow-y-auto p-3 scrollbar-thin">
                {threads.isLoading ? (
                    <Spinner />
                ) : threads.isError ? (
                    <ErrorState message={threads.error.message} />
                ) : !threads.data?.data.length ? (
                    <p className="py-8 text-center text-[13px] text-muted">{status === 'open' ? t('comments.empty') : t('comments.empty_resolved')}</p>
                ) : (
                    <ul className="space-y-2.5">
                        {threads.data.data.map((thread) => (
                            <Thread key={thread.id} thread={thread} documentId={documentId} active={activeId === thread.id} onFocus={() => onFocusThread(thread)} refresh={refresh} />
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}

/** Numbered pins for comments anchored to coordinates; rendered in PDF space × scale. */
export function CommentPins({ threads, page, position, activeId, onSelect }: { threads: CommentThread[]; page: number; position: (x: number, y: number) => { x: number; y: number }; activeId: string | null; onSelect: (t: CommentThread) => void }) {
    const { t } = useTranslation();
    return (
        <>
            {threads
                .filter((c) => c.page_number === page && c.x !== null && c.y !== null)
                .map((c, i) => (
                    <button
                        key={c.id}
                        type="button"
                        aria-label={t('comments.pin_label', { name: c.user?.name ?? '' })}
                        onClick={(e) => {
                            e.stopPropagation();
                            onSelect(c);
                        }}
                        className={cn(
                            'absolute z-4 flex size-6 -translate-x-1/2 -translate-y-full items-center justify-center rounded-full rounded-bl-none border-2 border-white text-[11px] font-semibold text-white shadow-pop',
                            activeId === c.id ? 'bg-accent' : 'bg-amber-500',
                        )}
                        style={{ left: position(c.x!, c.y!).x, top: position(c.x!, c.y!).y }}
                    >
                        {i + 1}
                    </button>
                ))}
        </>
    );
}
