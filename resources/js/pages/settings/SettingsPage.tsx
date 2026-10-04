import { useEffect, useState, type FormEvent } from 'react';
import { NavLink, Navigate, Route, Routes } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useCurrentUser, ME_KEY, useSwitchOrganization } from '@/hooks/useAuth';
import { authApi, organizationsApi } from '@/services/auth';
import { ApiError } from '@/services/api';
import { Button } from '@/components/ui/Button';
import { Field, Input, Select } from '@/components/ui/Input';
import { Badge, ProgressBar } from '@/components/ui/Feedback';
import { toast } from '@/stores/toastStore';
import { useThemeStore, type ThemePreference } from '@/stores/themeStore';
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';
import { formatBytes, formatDate, formatNumber, percent } from '@/utils/format';
import { cn } from '@/utils/cn';
import { MembersSection } from './MembersSection';

function Section({ title, description, children }: { title: string; description?: string; children: React.ReactNode }) {
    return (
        <section className="grid gap-4 border-b border-line py-8 first:pt-0 last:border-0 md:grid-cols-[240px_1fr]">
            <div>
                <h2 className="text-[14px] font-semibold">{title}</h2>
                {description && <p className="mt-1 text-[13px] text-muted">{description}</p>}
            </div>
            <div className="max-w-xl">{children}</div>
        </section>
    );
}

function ProfileSettings() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const client = useQueryClient();
    const [form, setForm] = useState({ name: me.user.name, email: me.user.email, timezone: me.user.timezone ?? 'UTC' });
    const [error, setError] = useState<ApiError | null>(null);
    const [busy, setBusy] = useState(false);
    const timezones = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : ['UTC'];

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await authApi.updateProfile(form);
            await client.invalidateQueries({ queryKey: ME_KEY });
            toast.success(t('settings.profile_saved'));
        } catch (err) {
            setError(err instanceof ApiError ? err : null);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Section title={t('settings.profile')}>
            <form onSubmit={submit} className="space-y-4">
                <Field label={t('auth.name')} error={error?.fieldError('name')}>
                    {(p) => <Input {...p} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />}
                </Field>
                <Field label={t('auth.email')} error={error?.fieldError('email')}>
                    {(p) => <Input {...p} type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />}
                </Field>
                <Field label={t('settings.timezone')} error={error?.fieldError('timezone')}>
                    {(p) => (
                        <Select {...p} value={form.timezone} onChange={(e) => setForm({ ...form, timezone: e.target.value })}>
                            {timezones.map((tz) => (
                                <option key={tz} value={tz}>
                                    {tz}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
                <Button type="submit" variant="primary" loading={busy}>
                    {t('app.save')}
                </Button>
            </form>
        </Section>
    );
}

function PreferencesSettings() {
    const { t, i18n } = useTranslation();
    const theme = useThemeStore();
    const client = useQueryClient();

    const changeLocale = async (code: string) => {
        await setLocale(code);
        await authApi.updatePreferences({ locale: code });
        await client.invalidateQueries({ queryKey: ME_KEY });
    };

    const themes: Array<{ value: ThemePreference; label: string; icon: React.ReactNode }> = [
        { value: 'light', label: t('settings.theme_light'), icon: <Sun className="size-4" /> },
        { value: 'dark', label: t('settings.theme_dark'), icon: <Moon className="size-4" /> },
        { value: 'system', label: t('settings.theme_system'), icon: <Monitor className="size-4" /> },
    ];

    return (
        <>
            <Section title={t('settings.language')}>
                <Field label={t('settings.language')}>
                    {(p) => (
                        <Select {...p} value={i18n.language} onChange={(e) => void changeLocale(e.target.value)}>
                            {SUPPORTED_LOCALES.map((l) => (
                                <option key={l.code} value={l.code}>
                                    {l.label}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
            </Section>
            <Section title={t('settings.appearance')}>
                <div className="flex gap-2" role="radiogroup" aria-label={t('settings.appearance')}>
                    {themes.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            role="radio"
                            aria-checked={theme.preference === item.value}
                            onClick={() => {
                                theme.set(item.value);
                                void authApi.updatePreferences({ theme: item.value });
                            }}
                            className={cn(
                                'flex items-center gap-2 rounded-md border px-3 py-2 text-[13px]',
                                theme.preference === item.value ? 'border-accent bg-accent-soft text-accent' : 'border-line hover:bg-surface-2',
                            )}
                        >
                            {item.icon} {item.label}
                        </button>
                    ))}
                </div>
            </Section>
        </>
    );
}

function SecuritySettings() {
    const { t } = useTranslation();
    const [form, setForm] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [error, setError] = useState<ApiError | null>(null);
    const [busy, setBusy] = useState(false);
    const sessions = useQuery({ queryKey: ['sessions'], queryFn: authApi.sessions });
    const history = useQuery({ queryKey: ['login-history'], queryFn: authApi.loginHistory });

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await authApi.updatePassword(form);
            setForm({ current_password: '', password: '', password_confirmation: '' });
            toast.success(t('settings.password_changed'));
            void sessions.refetch();
        } catch (err) {
            setError(err instanceof ApiError ? err : null);
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Section title={t('settings.change_password')}>
                <form onSubmit={submit} className="space-y-4">
                    <Field label={t('settings.current_password')} error={error?.fieldError('current_password')}>
                        {(p) => <Input {...p} type="password" autoComplete="current-password" value={form.current_password} onChange={(e) => setForm({ ...form, current_password: e.target.value })} />}
                    </Field>
                    <Field label={t('auth.new_password')} error={error?.fieldError('password')}>
                        {(p) => <Input {...p} type="password" autoComplete="new-password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />}
                    </Field>
                    <Field label={t('auth.password_confirmation')}>
                        {(p) => <Input {...p} type="password" autoComplete="new-password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} />}
                    </Field>
                    <Button type="submit" variant="primary" loading={busy}>
                        {t('settings.change_password')}
                    </Button>
                </form>
            </Section>
            <Section title={t('settings.sessions')}>
                <ul className="divide-y divide-line rounded-lg border border-line">
                    {sessions.data?.map((s) => (
                        <li key={s.id} className="flex items-center gap-3 px-3 py-2.5 text-[13px]">
                            <div className="min-w-0 flex-1">
                                <p className="truncate">{s.user_agent || '—'}</p>
                                <p className="text-[12px] text-muted">
                                    {s.ip_address} · {formatDate(s.last_active_at, true)}
                                </p>
                            </div>
                            {s.is_current ? (
                                <Badge tone="success">{t('settings.this_device')}</Badge>
                            ) : (
                                <Button size="sm" onClick={() => void authApi.revokeSession(s.id).then(() => sessions.refetch())}>
                                    {t('settings.sign_out_session')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </Section>
            <Section title={t('settings.login_history')}>
                <ul className="divide-y divide-line rounded-lg border border-line text-[13px]">
                    {history.data?.slice(0, 15).map((h) => (
                        <li key={h.id} className="flex items-center gap-3 px-3 py-2">
                            <Badge tone={h.event === 'failed' ? 'danger' : h.event === 'login' ? 'success' : 'neutral'}>{h.event}</Badge>
                            <span className="text-muted">{h.ip_address}</span>
                            <span className="ml-auto text-[12px] text-subtle">{formatDate(h.created_at, true)}</span>
                        </li>
                    ))}
                </ul>
            </Section>
        </>
    );
}

function WorkspaceSettings() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const switchOrg = useSwitchOrganization();
    const client = useQueryClient();
    const org = me.current_organization;
    const canManage = org.role === 'owner' || org.role === 'admin';
    const [name, setName] = useState(org.name);
    const [color, setColor] = useState(org.brand_color ?? '#1f5fd6');

    const save = async () => {
        try {
            await organizationsApi.update(org.id, { name, brand_color: color });
            await client.invalidateQueries({ queryKey: ME_KEY });
            toast.success(t('app.saved'));
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        }
    };

    return (
        <>
            <Section title={t('settings.workspace')}>
                <div className="space-y-4">
                    <Field label={t('auth.organization_name')}>{(p) => <Input {...p} value={name} disabled={!canManage} onChange={(e) => setName(e.target.value)} />}</Field>
                    <Field label="Brand color">{(p) => <Input {...p} type="color" value={color} disabled={!canManage} onChange={(e) => setColor(e.target.value)} className="h-9 w-20 p-1" />}</Field>
                    {org.inbound_email && (
                        <Field label="Inbound email address" hint="Planned: email-to-document ingestion (see roadmap).">
                            {(p) => <Input {...p} readOnly value={org.inbound_email} />}
                        </Field>
                    )}
                    {canManage && (
                        <Button variant="primary" onClick={() => void save()}>
                            {t('app.save')}
                        </Button>
                    )}
                </div>
            </Section>
            <Section title={t('settings.workspaces')}>
                <ul className="divide-y divide-line rounded-lg border border-line">
                    {me.organizations.map((o) => (
                        <li key={o.id} className="flex items-center gap-3 px-3 py-2.5 text-[13px]">
                            <span className="flex-1 font-medium">{o.name}</span>
                            <Badge>{o.role}</Badge>
                            {o.id === org.id ? (
                                <Badge tone="accent">{t('settings.current')}</Badge>
                            ) : (
                                <Button size="sm" onClick={() => switchOrg.mutate(o.id)}>
                                    {t('settings.switch')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </Section>
        </>
    );
}

function StorageSettings() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const { limits, plan } = me.entitlements;
    const rows: Array<{ key: keyof typeof limits; label: string; fmt: (n: number) => string }> = [
        { key: 'storage', label: t('dashboard.storage_used'), fmt: (n) => formatBytes(n) },
        { key: 'documents', label: t('dashboard.total_documents'), fmt: formatNumber },
        { key: 'ai_requests', label: t('dashboard.ai_usage'), fmt: formatNumber },
        { key: 'ocr_pages', label: 'OCR pages', fmt: formatNumber },
        { key: 'signature_requests', label: t('nav.signatures'), fmt: formatNumber },
        { key: 'emails', label: 'Emails', fmt: formatNumber },
    ];

    return (
        <Section title={t('settings.storage')} description={`${t('settings.plan')}: ${plan.name}`}>
            <ul className="space-y-4">
                {rows.map((row) => {
                    const usage = limits[row.key];
                    return (
                        <li key={row.key}>
                            <div className="mb-1.5 flex justify-between text-[13px]">
                                <span>{row.label}</span>
                                <span className="tabular-nums text-muted">
                                    {row.fmt(usage.used)} / {usage.limit === null ? t('dashboard.unlimited') : row.fmt(usage.limit)}
                                    {usage.period ? ` · ${usage.period}` : ''}
                                </span>
                            </div>
                            <ProgressBar value={percent(usage.used, usage.limit)} label={row.label} tone={percent(usage.used, usage.limit) > 90 ? 'danger' : 'accent'} />
                        </li>
                    );
                })}
            </ul>
        </Section>
    );
}

export function SettingsPage() {
    const { t } = useTranslation();
    useEffect(() => {
        document.title = `${t('settings.title')} · DocSpace`;
    }, [t]);

    const tabs = [
        { to: 'profile', label: t('settings.profile') },
        { to: 'preferences', label: t('settings.preferences') },
        { to: 'security', label: t('settings.security') },
        { to: 'workspace', label: t('settings.workspace') },
        { to: 'members', label: t('members.title') },
        { to: 'storage', label: t('settings.storage') },
    ];

    return (
        <div className="mx-auto max-w-5xl px-4 py-6 sm:px-8">
            <h1 className="mb-4 text-xl font-semibold tracking-tight">{t('settings.title')}</h1>
            <nav className="mb-8 flex gap-1 overflow-x-auto border-b border-line" aria-label={t('settings.title')}>
                {tabs.map((tab) => (
                    <NavLink
                        key={tab.to}
                        to={tab.to}
                        className={({ isActive }) =>
                            cn('-mb-px whitespace-nowrap border-b-2 px-3 py-2 text-[13px] font-medium', isActive ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink')
                        }
                    >
                        {tab.label}
                    </NavLink>
                ))}
            </nav>
            <Routes>
                <Route index element={<Navigate to="profile" replace />} />
                <Route path="profile" element={<ProfileSettings />} />
                <Route path="preferences" element={<PreferencesSettings />} />
                <Route path="security" element={<SecuritySettings />} />
                <Route path="workspace" element={<WorkspaceSettings />} />
                <Route path="members" element={<Section title={t('members.title')} description={t('members.description')}><MembersSection /></Section>} />
                <Route path="storage" element={<StorageSettings />} />
            </Routes>
        </div>
    );
}
