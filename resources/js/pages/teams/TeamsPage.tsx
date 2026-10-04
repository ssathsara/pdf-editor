import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, Folder as FolderIcon, Plus, Trash2, Users } from 'lucide-react';
import { teamsApi } from '@/services/collaboration';
import { foldersApi } from '@/services/documents';
import { Button, IconButton } from '@/components/ui/Button';
import { Dialog, useConfirm } from '@/components/ui/Dialog';
import { Field, Input, Select, Textarea } from '@/components/ui/Input';
import { Avatar } from '@/components/ui/Avatar';
import { Badge, EmptyState, ErrorState, PageLoader } from '@/components/ui/Feedback';
import { ActivityText } from '@/components/documents/ActivityText';
import { ApiError } from '@/services/api';
import { toast } from '@/stores/toastStore';
import { formatRelative } from '@/utils/format';

function errorText(e: unknown, fallback: string): string {
    if (e instanceof ApiError) return (Object.values(e.errors).flat()[0] as string | undefined) ?? e.message;
    return e instanceof Error ? e.message : fallback;
}

function CreateTeamDialog({ onClose }: { onClose: () => void }) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const client = useQueryClient();
    const [name, setName] = useState('');
    const [description, setDescription] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(undefined);
        try {
            const team = await teamsApi.create({ name, description: description || undefined });
            void client.invalidateQueries({ queryKey: ['teams'] });
            onClose();
            navigate(`/app/teams/${team.id}`);
        } catch (err) {
            setError(errorText(err, t('app.unknown_error')));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog
            open
            onClose={onClose}
            title={t('teams.create')}
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" type="submit" form="create-team" loading={busy} disabled={!name.trim()}>
                        {t('app.create')}
                    </Button>
                </>
            }
        >
            <form id="create-team" onSubmit={submit} className="space-y-3">
                <Field label={t('teams.name')} error={error}>
                    {(p) => <Input {...p} autoFocus value={name} onChange={(e) => setName(e.target.value)} placeholder="Finance, HR, Legal…" maxLength={80} />}
                </Field>
                <Field label={t('teams.description')}>{(p) => <Textarea {...p} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={500} />}</Field>
            </form>
        </Dialog>
    );
}

export function TeamsPage() {
    const { t } = useTranslation();
    const [creating, setCreating] = useState(false);
    const teams = useQuery({ queryKey: ['teams'], queryFn: teamsApi.list });

    useEffect(() => {
        document.title = `${t('nav.teams')} · DocSpace`;
    }, [t]);

    const canCreate = Boolean(teams.data?.meta?.can_create);
    const upgradeRequired = Boolean(teams.data?.meta?.upgrade_required);

    return (
        <div className="mx-auto max-w-5xl px-4 py-6 sm:px-8">
            <div className="mb-6 flex items-center justify-between gap-3">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{t('nav.teams')}</h1>
                    <p className="mt-1 text-sm text-muted">{t('teams.subtitle')}</p>
                </div>
                {canCreate && (
                    <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>
                        {t('teams.create')}
                    </Button>
                )}
            </div>
            {teams.isLoading ? (
                <PageLoader />
            ) : teams.isError ? (
                <ErrorState message={teams.error.message} />
            ) : !teams.data?.data.length ? (
                <EmptyState
                    icon={<Users className="size-6" />}
                    title={t('teams.empty')}
                    description={upgradeRequired ? t('teams.upgrade_required') : t('teams.empty_hint')}
                    action={canCreate ? <Button variant="primary" onClick={() => setCreating(true)}>{t('teams.create')}</Button> : undefined}
                />
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {teams.data.data.map((team) => (
                        <li key={team.id}>
                            <Link to={`/app/teams/${team.id}`} className="block h-full rounded-lg border border-line bg-surface p-4 shadow-card hover:border-accent">
                                <div className="flex items-center justify-between">
                                    <span className="text-[14px] font-semibold">{team.name}</span>
                                    {team.my_role && <Badge tone={team.my_role === 'manager' ? 'accent' : 'neutral'}>{t(`teams.role_${team.my_role}`)}</Badge>}
                                </div>
                                {team.description && <p className="mt-1 line-clamp-2 text-[12.5px] text-muted">{team.description}</p>}
                                <p className="mt-3 text-[12px] text-subtle">
                                    {t('teams.members_count', { count: team.members_count })} · {t('teams.folders_count', { count: team.folders_count })}
                                </p>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            {creating && <CreateTeamDialog onClose={() => setCreating(false)} />}
        </div>
    );
}

export function TeamDetailPage() {
    const { t } = useTranslation();
    const { teamId = '' } = useParams();
    const navigate = useNavigate();
    const client = useQueryClient();
    const team = useQuery({ queryKey: ['teams', teamId], queryFn: () => teamsApi.get(teamId) });
    const myFolders = useQuery({ queryKey: ['folders', 'tree'], queryFn: foldersApi.tree, enabled: !!team.data?.can_manage });
    const { confirm, element: confirmElement } = useConfirm();
    const [email, setEmail] = useState('');
    const [role, setRole] = useState<'member' | 'manager'>('member');
    const [folderId, setFolderId] = useState('');
    const [folderRole, setFolderRole] = useState('editor');
    const [error, setError] = useState<string>();

    const refresh = () => {
        void client.invalidateQueries({ queryKey: ['teams'] });
        void client.invalidateQueries({ queryKey: ['folders'] });
    };
    const run = (p: Promise<unknown>, ok?: string) =>
        p.then(
            () => {
                if (ok) toast.success(ok);
                refresh();
            },
            (e: unknown) => toast.error(errorText(e, t('app.unknown_error'))),
        );

    if (team.isLoading) return <PageLoader />;
    if (team.isError || !team.data) return <ErrorState message={team.error?.message} />;
    const data = team.data;
    const assignable = (myFolders.data ?? []).filter((f) => !f.team && f.parent_id === null);

    return (
        <div className="mx-auto max-w-5xl px-4 py-6 sm:px-8">
            <Link to="/app/teams" className="mb-3 inline-flex items-center gap-1 text-[13px] text-muted hover:text-ink">
                <ArrowLeft className="size-3.5" aria-hidden="true" /> {t('nav.teams')}
            </Link>
            <div className="mb-6 flex items-start justify-between gap-3">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{data.name}</h1>
                    {data.description && <p className="mt-1 text-sm text-muted">{data.description}</p>}
                </div>
                {data.can_manage && (
                    <Button
                        variant="ghost"
                        icon={<Trash2 className="size-4" />}
                        onClick={() =>
                            confirm({ title: t('teams.delete'), message: t('teams.delete_confirm', { name: data.name }), danger: true, confirmLabel: t('app.delete') }, async () => {
                                await teamsApi.remove(data.id);
                                refresh();
                                navigate('/app/teams');
                            })
                        }
                    >
                        {t('teams.delete')}
                    </Button>
                )}
            </div>

            <div className="grid gap-6 lg:grid-cols-[1fr_320px]">
                <div className="space-y-6">
                    <section aria-labelledby="members-h" className="rounded-lg border border-line bg-surface">
                        <h2 id="members-h" className="border-b border-line px-4 py-2.5 text-[13px] font-semibold">
                            {t('teams.members_count', { count: data.members.length })}
                        </h2>
                        {data.can_manage && (
                            <form
                                className="flex flex-wrap gap-2 border-b border-line p-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    setError(undefined);
                                    teamsApi.addMember(data.id, email, role).then(
                                        () => {
                                            setEmail('');
                                            refresh();
                                        },
                                        (err: unknown) => setError(errorText(err, t('app.unknown_error'))),
                                    );
                                }}
                            >
                                <label className="sr-only" htmlFor="member-email">
                                    {t('auth.email')}
                                </label>
                                <Input id="member-email" type="email" className="h-8 min-w-48 flex-1" placeholder={t('teams.add_member_placeholder')} value={email} onChange={(e) => setEmail(e.target.value)} />
                                <Select aria-label={t('sharing.role')} className="h-8 w-32" value={role} onChange={(e) => setRole(e.target.value as 'member' | 'manager')}>
                                    <option value="member">{t('teams.role_member')}</option>
                                    <option value="manager">{t('teams.role_manager')}</option>
                                </Select>
                                <Button size="sm" type="submit" variant="primary" disabled={!email}>
                                    {t('teams.add')}
                                </Button>
                                {error && (
                                    <p role="alert" className="w-full text-[12.5px] text-danger">
                                        {error}
                                    </p>
                                )}
                            </form>
                        )}
                        <ul className="divide-y divide-line">
                            {data.members.map((m) => (
                                <li key={m.id} className="flex items-center gap-3 px-4 py-2.5 text-[13px]">
                                    <Avatar name={m.name} size="sm" />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{m.name}</span>
                                        <span className="block truncate text-[11.5px] text-muted">{m.email}</span>
                                    </span>
                                    {data.can_manage ? (
                                        <>
                                            <Select aria-label={t('sharing.role')} className="h-8 w-32 text-[12.5px]" value={m.role} onChange={(e) => void run(teamsApi.updateMember(data.id, m.id, e.target.value as 'member' | 'manager'))}>
                                                <option value="member">{t('teams.role_member')}</option>
                                                <option value="manager">{t('teams.role_manager')}</option>
                                            </Select>
                                            <IconButton size="sm" label={t('teams.remove')} className="hover:text-danger" onClick={() => void run(teamsApi.removeMember(data.id, m.id))}>
                                                <Trash2 className="size-3.5" />
                                            </IconButton>
                                        </>
                                    ) : (
                                        <Badge>{t(`teams.role_${m.role}`)}</Badge>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section aria-labelledby="folders-h" className="rounded-lg border border-line bg-surface">
                        <h2 id="folders-h" className="border-b border-line px-4 py-2.5 text-[13px] font-semibold">
                            {t('teams.shared_folders')}
                        </h2>
                        <p className="border-b border-line px-4 py-2 text-[12px] text-muted">{t('teams.folders_hint')}</p>
                        {data.can_manage && (
                            <div className="flex flex-wrap gap-2 border-b border-line p-3">
                                <Select aria-label={t('nav.folders')} className="h-8 min-w-48 flex-1" value={folderId} onChange={(e) => setFolderId(e.target.value)}>
                                    <option value="">{t('teams.choose_folder')}</option>
                                    {assignable.map((f) => (
                                        <option key={f.id} value={f.id}>
                                            {f.name}
                                        </option>
                                    ))}
                                </Select>
                                <Select aria-label={t('sharing.role')} className="h-8 w-36" value={folderRole} onChange={(e) => setFolderRole(e.target.value)}>
                                    {['viewer', 'reviewer', 'editor'].map((r) => (
                                        <option key={r} value={r}>
                                            {t(`sharing.role_${r}`)}
                                        </option>
                                    ))}
                                </Select>
                                <Button size="sm" variant="primary" disabled={!folderId} onClick={() => void run(teamsApi.assignFolder(data.id, folderId, { role: folderRole }), t('teams.folder_shared')).then(() => setFolderId(''))}>
                                    {t('teams.share_folder')}
                                </Button>
                            </div>
                        )}
                        {!data.folders.length ? (
                            <p className="px-4 py-6 text-center text-[13px] text-muted">{t('teams.no_folders')}</p>
                        ) : (
                            <ul className="divide-y divide-line">
                                {data.folders.map((f) => (
                                    <li key={f.id} className="flex items-center gap-3 px-4 py-2.5 text-[13px]">
                                        <FolderIcon className="size-4 text-subtle" aria-hidden="true" />
                                        <Link to={`/app/documents/folder/${f.id}`} className="min-w-0 flex-1 truncate font-medium hover:underline">
                                            {f.name}
                                        </Link>
                                        <span className="text-[12px] text-muted">{t('teams.documents_count', { count: f.documents_count })}</span>
                                        {f.team_role && <Badge>{t(`sharing.role_${f.team_role}`)}</Badge>}
                                        {data.can_manage && (
                                            <IconButton size="sm" label={t('teams.unshare_folder')} onClick={() => void run(teamsApi.assignFolder(data.id, f.id, { detach: true }))}>
                                                <Trash2 className="size-3.5" />
                                            </IconButton>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                <section aria-labelledby="activity-h" className="h-fit rounded-lg border border-line bg-surface">
                    <h2 id="activity-h" className="border-b border-line px-4 py-2.5 text-[13px] font-semibold">
                        {t('teams.activity')}
                    </h2>
                    {!data.activity.length ? (
                        <p className="px-4 py-6 text-center text-[13px] text-muted">{t('dashboard.no_activity')}</p>
                    ) : (
                        <ul className="space-y-2 p-3">
                            {data.activity.map((a) => (
                                <li key={a.id} className="text-[12.5px]">
                                    <p>
                                        <ActivityText entry={a} />
                                        {a.document && (
                                            <>
                                                {' · '}
                                                <Link to={`/app/documents/${a.document.id}`} className="font-medium hover:underline">
                                                    {a.document.title}
                                                </Link>
                                            </>
                                        )}
                                    </p>
                                    <p className="text-[11px] text-subtle">{formatRelative(a.created_at)}</p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
            {confirmElement}
        </div>
    );
}
