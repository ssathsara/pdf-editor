import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Mail, Trash2 } from 'lucide-react';
import { membersApi } from '@/services/collaboration';
import { useCurrentUser } from '@/hooks/useAuth';
import { Button, IconButton } from '@/components/ui/Button';
import { Input, Select } from '@/components/ui/Input';
import { Avatar } from '@/components/ui/Avatar';
import { Badge, ErrorState, Spinner } from '@/components/ui/Feedback';
import { ApiError } from '@/services/api';
import { toast } from '@/stores/toastStore';
import { formatDate, formatRelative } from '@/utils/format';

const ROLES = ['member', 'team-manager', 'admin'] as const;

/** Workspace members, invitations and roles (owners/admins manage; everyone can view). */
export function MembersSection() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const orgId = me.current_organization.id;
    const client = useQueryClient();
    const state = useQuery({ queryKey: ['members', orgId], queryFn: () => membersApi.list(orgId) });
    const [emails, setEmails] = useState('');
    const [role, setRole] = useState<(typeof ROLES)[number]>('member');
    const [busy, setBusy] = useState(false);

    const refresh = () => void client.invalidateQueries({ queryKey: ['members', orgId] });
    const run = (p: Promise<unknown>) => p.then(refresh, (e: Error) => toast.error(e.message));

    const invite = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            const list = emails.split(/[\s,;]+/).filter(Boolean);
            await membersApi.invite(orgId, list, role);
            toast.success(t('members.invited', { count: list.length }));
            setEmails('');
            refresh();
        } catch (err) {
            toast.error(err instanceof ApiError ? ((Object.values(err.errors).flat()[0] as string | undefined) ?? err.message) : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    if (state.isLoading) return <Spinner />;
    if (state.isError || !state.data) return <ErrorState message={state.error?.message} />;
    const data = state.data;

    return (
        <div className="space-y-4">
            {data.can_manage && (
                <form onSubmit={invite} className="flex flex-wrap gap-2">
                    <label htmlFor="invite-emails" className="sr-only">
                        {t('members.invite_placeholder')}
                    </label>
                    <Input id="invite-emails" className="min-w-56 flex-1" placeholder={t('members.invite_placeholder')} value={emails} onChange={(e) => setEmails(e.target.value)} />
                    <Select aria-label={t('sharing.role')} className="w-40" value={role} onChange={(e) => setRole(e.target.value as (typeof ROLES)[number])}>
                        {ROLES.map((r) => (
                            <option key={r} value={r}>
                                {t(`members.role_${r}`)}
                            </option>
                        ))}
                    </Select>
                    <Button type="submit" variant="primary" icon={<Mail className="size-4" />} loading={busy} disabled={!emails.trim()}>
                        {t('members.invite')}
                    </Button>
                </form>
            )}

            <ul className="divide-y divide-line rounded-lg border border-line">
                {data.members.map((m) => (
                    <li key={m.id} className="flex items-center gap-3 px-3 py-2.5 text-[13px]">
                        <Avatar name={m.user?.name ?? '?'} size="sm" />
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-medium">
                                {m.user?.name} {m.user?.id === me.user.id && <span className="text-muted">({t('members.you')})</span>}
                            </span>
                            <span className="block truncate text-[11.5px] text-muted">
                                {m.user?.email}
                                {m.last_login_at ? ` · ${t('members.last_seen', { when: formatRelative(m.last_login_at) })}` : ''}
                            </span>
                        </span>
                        {m.role === 'owner' || !data.can_manage ? (
                            <Badge tone={m.role === 'owner' ? 'accent' : 'neutral'}>{t(`members.role_${m.role}`)}</Badge>
                        ) : (
                            <Select aria-label={t('sharing.role')} className="h-8 w-36 text-[12.5px]" value={m.role} onChange={(e) => void run(membersApi.update(orgId, m.id, e.target.value))}>
                                {ROLES.map((r) => (
                                    <option key={r} value={r}>
                                        {t(`members.role_${r}`)}
                                    </option>
                                ))}
                            </Select>
                        )}
                        {m.role !== 'owner' && (data.can_manage || m.user?.id === me.user.id) && (
                            <IconButton size="sm" label={m.user?.id === me.user.id ? t('members.leave') : t('members.remove')} className="hover:text-danger" onClick={() => void run(membersApi.remove(orgId, m.id))}>
                                <Trash2 className="size-3.5" />
                            </IconButton>
                        )}
                    </li>
                ))}
                {data.invitations.map((inv) => (
                    <li key={inv.id} className="flex items-center gap-3 px-3 py-2.5 text-[13px] text-muted">
                        <Mail className="size-4" aria-hidden="true" />
                        <span className="min-w-0 flex-1 truncate">
                            {inv.email} · {t('members.invited_until', { date: formatDate(inv.expires_at) })}
                        </span>
                        <Badge>{t(`members.role_${inv.role}`)}</Badge>
                        <IconButton size="sm" label={t('members.cancel_invite')} onClick={() => void run(membersApi.revokeInvitation(orgId, inv.id))}>
                            <Trash2 className="size-3.5" />
                        </IconButton>
                    </li>
                ))}
            </ul>
        </div>
    );
}
