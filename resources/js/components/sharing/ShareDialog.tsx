import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Check, Copy, Link2, Lock, Mail, Trash2, Users } from 'lucide-react';
import { Dialog } from '@/components/ui/Dialog';
import { Button, IconButton } from '@/components/ui/Button';
import { Checkbox, Field, Input, Select, Textarea } from '@/components/ui/Input';
import { Avatar } from '@/components/ui/Avatar';
import { Badge, ErrorState, Spinner } from '@/components/ui/Feedback';
import { sharingApi, type LinkPermission, type ShareLinkEntry, type ShareRole } from '@/services/sharing';
import { ApiError } from '@/services/api';
import { toast } from '@/stores/toastStore';
import { formatDate, formatRelative } from '@/utils/format';
import { cn } from '@/utils/cn';
import type { DocumentItem } from '@/types/api';

type Tab = 'people' | 'link' | 'email';
const ROLES: ShareRole[] = ['viewer', 'reviewer', 'signer', 'editor'];

function splitEmails(value: string): string[] {
    return value
        .split(/[\s,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);
}

function PeopleTab({ doc }: { doc: DocumentItem }) {
    const { t } = useTranslation();
    const client = useQueryClient();
    const state = useQuery({ queryKey: ['shares', doc.id], queryFn: () => sharingApi.get(doc.id) });
    const [emails, setEmails] = useState('');
    const [role, setRole] = useState<ShareRole>('viewer');
    const [download, setDownload] = useState(true);
    const [expires, setExpires] = useState('');
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const canDownload = doc.permissions.includes('download');

    const refresh = () => client.invalidateQueries({ queryKey: ['shares', doc.id] });

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        const list = splitEmails(emails);
        if (!list.length) return;
        setBusy(true);
        setError(undefined);
        try {
            await sharingApi.share(doc.id, { emails: list, role, can_download: canDownload && download, expires_at: expires || null, message: message || undefined });
            toast.success(t('sharing.shared_with', { count: list.length }));
            setEmails('');
            setMessage('');
            void refresh();
        } catch (err) {
            setError(err instanceof ApiError ? (Object.values(err.errors).flat()[0] as string | undefined) ?? err.message : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="space-y-5">
            <form onSubmit={submit} className="space-y-3">
                <Field label={t('sharing.people_label')} error={error} hint={t('sharing.people_hint')}>
                    {(p) => <Input {...p} value={emails} onChange={(e) => setEmails(e.target.value)} placeholder="name@company.com, …" autoFocus />}
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={t('sharing.role')}>
                        {(p) => (
                            <Select {...p} value={role} onChange={(e) => setRole(e.target.value as ShareRole)}>
                                {ROLES.map((r) => (
                                    <option key={r} value={r}>
                                        {t(`sharing.role_${r}`)}
                                    </option>
                                ))}
                            </Select>
                        )}
                    </Field>
                    <Field label={t('sharing.expires')}>{(p) => <Input {...p} type="date" min={new Date().toISOString().slice(0, 10)} value={expires} onChange={(e) => setExpires(e.target.value)} />}</Field>
                </div>
                <Textarea aria-label={t('sharing.message')} placeholder={t('sharing.message')} value={message} onChange={(e) => setMessage(e.target.value)} maxLength={1000} className="min-h-14" />
                <div className="flex items-center justify-between gap-3">
                    <Checkbox label={t('sharing.allow_download')} checked={canDownload && download} disabled={!canDownload} onChange={(e) => setDownload(e.target.checked)} />
                    <Button type="submit" variant="primary" loading={busy} disabled={!emails.trim()}>
                        {t('sharing.share')}
                    </Button>
                </div>
            </form>

            <section aria-label={t('sharing.with_access')}>
                <h3 className="mb-2 text-[12px] font-semibold uppercase tracking-wide text-subtle">{t('sharing.with_access')}</h3>
                {state.isLoading ? (
                    <Spinner />
                ) : state.isError ? (
                    <ErrorState message={state.error.message} />
                ) : (
                    <ul className="divide-y divide-line rounded-lg border border-line">
                        {state.data?.owner && (
                            <li className="flex items-center gap-3 px-3 py-2 text-[13px]">
                                <Avatar name={state.data.owner.name} size="sm" />
                                <span className="min-w-0 flex-1 truncate">
                                    {state.data.owner.name} <span className="text-muted">· {state.data.owner.email}</span>
                                </span>
                                <Badge>{t('sharing.owner')}</Badge>
                            </li>
                        )}
                        {state.data?.shares.map((s) => (
                            <li key={s.id} className="flex items-center gap-3 px-3 py-2 text-[13px]">
                                {s.type === 'team' ? (
                                    <span className="flex size-6 items-center justify-center rounded-full bg-surface-3">
                                        <Users className="size-3.5" aria-hidden="true" />
                                    </span>
                                ) : (
                                    <Avatar name={s.user?.name ?? s.email ?? '?'} size="sm" />
                                )}
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate">{s.team?.name ?? s.user?.name ?? s.email}</span>
                                    <span className="block truncate text-[11.5px] text-muted">
                                        {s.type === 'invite' ? t('sharing.pending_invite') : s.user?.email}
                                        {s.expires_at ? ` · ${t('sharing.until', { date: formatDate(s.expires_at) })}` : ''}
                                        {!s.can_download ? ` · ${t('sharing.no_download')}` : ''}
                                    </span>
                                </span>
                                <label className="sr-only" htmlFor={`role-${s.id}`}>
                                    {t('sharing.role')}
                                </label>
                                <Select
                                    id={`role-${s.id}`}
                                    className="h-8 w-36 shrink-0 text-[12.5px]"
                                    value={s.role}
                                    onChange={(e) => void sharingApi.update(doc.id, s.id, { role: e.target.value as ShareRole }).then(refresh, (err: Error) => toast.error(err.message))}
                                >
                                    {ROLES.map((r) => (
                                        <option key={r} value={r}>
                                            {t(`sharing.role_${r}`)}
                                        </option>
                                    ))}
                                </Select>
                                <IconButton size="sm" label={t('sharing.remove_access')} onClick={() => void sharingApi.revoke(doc.id, s.id).then(refresh)} className="hover:text-danger">
                                    <Trash2 className="size-3.5" />
                                </IconButton>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

function CopyButton({ value }: { value: string }) {
    const { t } = useTranslation();
    const [copied, setCopied] = useState(false);
    return (
        <IconButton
            size="sm"
            label={copied ? t('sharing.copied') : t('sharing.copy_link')}
            onClick={() =>
                void navigator.clipboard.writeText(value).then(() => {
                    setCopied(true);
                    window.setTimeout(() => setCopied(false), 1500);
                })
            }
        >
            {copied ? <Check className="size-3.5 text-success" /> : <Copy className="size-3.5" />}
        </IconButton>
    );
}

function LinkTab({ doc }: { doc: DocumentItem }) {
    const { t } = useTranslation();
    const client = useQueryClient();
    const state = useQuery({ queryKey: ['shares', doc.id], queryFn: () => sharingApi.get(doc.id) });
    const canDownload = doc.permissions.includes('download');
    const [form, setForm] = useState({ permission: 'view' as LinkPermission, allow_download: false, password: '', expires_at: '', max_access_count: '' });
    const [busy, setBusy] = useState(false);

    const create = async () => {
        setBusy(true);
        try {
            const link = await sharingApi.createLink(doc.id, {
                permission: form.permission,
                allow_download: canDownload && form.allow_download,
                password: form.password || null,
                expires_at: form.expires_at ? new Date(`${form.expires_at}T23:59:59`).toISOString() : null,
                max_access_count: form.max_access_count ? Number(form.max_access_count) : null,
            });
            await navigator.clipboard?.writeText(link.url).catch(() => undefined);
            toast.success(t('sharing.link_created_copied'));
            setForm({ ...form, password: '' });
            void client.invalidateQueries({ queryKey: ['shares', doc.id] });
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    const describe = (l: ShareLinkEntry) =>
        [
            t(`sharing.link_${l.permission}`),
            l.allow_download ? t('sharing.download_allowed') : null,
            l.has_password ? t('sharing.password_protected') : null,
            l.expires_at ? t('sharing.until', { date: formatDate(l.expires_at) }) : null,
            l.max_access_count ? t('sharing.uses', { used: l.access_count, max: l.max_access_count }) : t('sharing.opens', { count: l.access_count }),
        ]
            .filter(Boolean)
            .join(' · ');

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('sharing.link_access')} hint={form.permission !== 'view' ? t('sharing.link_claim_hint') : undefined}>
                    {(p) => (
                        <Select {...p} value={form.permission} onChange={(e) => setForm({ ...form, permission: e.target.value as LinkPermission })}>
                            <option value="view">{t('sharing.link_view')}</option>
                            <option value="comment">{t('sharing.link_comment')}</option>
                            <option value="edit">{t('sharing.link_edit')}</option>
                        </Select>
                    )}
                </Field>
                <Field label={t('sharing.expires')}>
                    {(p) => <Input {...p} type="date" min={new Date().toISOString().slice(0, 10)} value={form.expires_at} onChange={(e) => setForm({ ...form, expires_at: e.target.value })} />}
                </Field>
                <Field label={t('sharing.password_optional')}>
                    {(p) => <Input {...p} type="password" autoComplete="new-password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />}
                </Field>
                <Field label={t('sharing.access_limit')}>
                    {(p) => <Input {...p} type="number" min={1} placeholder={t('sharing.unlimited')} value={form.max_access_count} onChange={(e) => setForm({ ...form, max_access_count: e.target.value })} />}
                </Field>
            </div>
            <div className="flex items-center justify-between gap-3">
                <Checkbox label={t('sharing.allow_download')} disabled={!canDownload} checked={canDownload && form.allow_download} onChange={(e) => setForm({ ...form, allow_download: e.target.checked })} />
                <Button variant="primary" icon={<Link2 className="size-4" />} loading={busy} onClick={() => void create()}>
                    {t('sharing.create_link')}
                </Button>
            </div>

            <section aria-label={t('sharing.active_links')}>
                <h3 className="mb-2 text-[12px] font-semibold uppercase tracking-wide text-subtle">{t('sharing.active_links')}</h3>
                {!state.data?.links.length ? (
                    <p className="text-[13px] text-muted">{t('sharing.no_links')}</p>
                ) : (
                    <ul className="divide-y divide-line rounded-lg border border-line">
                        {state.data.links.map((l) => (
                            <li key={l.id} className={cn('flex items-center gap-2 px-3 py-2 text-[13px]', !l.is_usable && 'opacity-60')}>
                                {l.has_password ? <Lock className="size-4 text-muted" aria-hidden="true" /> : <Link2 className="size-4 text-muted" aria-hidden="true" />}
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-mono text-[12px]">{l.url}</span>
                                    <span className="block truncate text-[11.5px] text-muted">
                                        {describe(l)} · {formatRelative(l.created_at)}
                                    </span>
                                </span>
                                <CopyButton value={l.url} />
                                <IconButton
                                    size="sm"
                                    label={t('sharing.revoke_link')}
                                    className="hover:text-danger"
                                    onClick={() => void sharingApi.revokeLink(doc.id, l.id).then(() => client.invalidateQueries({ queryKey: ['shares', doc.id] }))}
                                >
                                    <Trash2 className="size-3.5" />
                                </IconButton>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

function EmailTab({ doc, onSent }: { doc: DocumentItem; onSent: () => void }) {
    const { t } = useTranslation();
    const canDownload = doc.permissions.includes('download');
    const [form, setForm] = useState({ to: '', subject: doc.title, message: '', attach_pdf: false, include_link: true });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(undefined);
        try {
            const res = await sharingApi.email(doc.id, { to: splitEmails(form.to), subject: form.subject, message: form.message || undefined, attach_pdf: canDownload && form.attach_pdf, include_link: form.include_link });
            toast.success(t('sharing.email_sent', { count: res.length }));
            onSent();
        } catch (err) {
            setError(err instanceof ApiError ? (Object.values(err.errors).flat()[0] as string | undefined) ?? err.message : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <Field label={t('sharing.to')} error={error}>
                {(p) => <Input {...p} value={form.to} onChange={(e) => setForm({ ...form, to: e.target.value })} placeholder="name@company.com, …" required />}
            </Field>
            <Field label={t('sharing.subject')}>{(p) => <Input {...p} value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} maxLength={200} required />}</Field>
            <Field label={t('sharing.message')}>{(p) => <Textarea {...p} value={form.message} onChange={(e) => setForm({ ...form, message: e.target.value })} maxLength={5000} />}</Field>
            <div className="flex flex-wrap gap-4">
                <Checkbox label={t('sharing.attach_pdf')} disabled={!canDownload} checked={canDownload && form.attach_pdf} onChange={(e) => setForm({ ...form, attach_pdf: e.target.checked })} />
                <Checkbox label={t('sharing.include_link')} checked={form.include_link} onChange={(e) => setForm({ ...form, include_link: e.target.checked })} />
            </div>
            <div className="flex justify-end">
                <Button type="submit" variant="primary" icon={<Mail className="size-4" />} loading={busy} disabled={!form.to.trim() || (!form.attach_pdf && !form.include_link)}>
                    {t('sharing.send')}
                </Button>
            </div>
        </form>
    );
}

export function ShareDialog({ doc, onClose }: { doc: DocumentItem; onClose: () => void }) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<Tab>('people');
    const tabs: Array<{ key: Tab; icon: React.ReactNode }> = [
        { key: 'people', icon: <Users className="size-4" /> },
        { key: 'link', icon: <Link2 className="size-4" /> },
        { key: 'email', icon: <Mail className="size-4" /> },
    ];

    return (
        <Dialog open onClose={onClose} title={t('sharing.title', { title: doc.title })} size="lg">
            <div role="tablist" className="mb-5 flex gap-1 rounded-lg bg-surface-2 p-1">
                {tabs.map(({ key, icon }) => (
                    <button
                        key={key}
                        role="tab"
                        aria-selected={tab === key}
                        onClick={() => setTab(key)}
                        className={cn('flex flex-1 items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-[13px] font-medium', tab === key ? 'bg-surface text-ink shadow-card' : 'text-muted hover:text-ink')}
                    >
                        {icon} {t(`sharing.tab_${key}`)}
                    </button>
                ))}
            </div>
            <div role="tabpanel">
                {tab === 'people' && <PeopleTab doc={doc} />}
                {tab === 'link' && <LinkTab doc={doc} />}
                {tab === 'email' && <EmailTab doc={doc} onSent={onClose} />}
            </div>
        </Dialog>
    );
}
