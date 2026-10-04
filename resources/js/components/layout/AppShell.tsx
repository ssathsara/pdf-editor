import { useEffect, useState, type FormEvent } from 'react';
import { NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Check, ChevronsUpDown, LogOut, Menu as MenuIcon, Plus, Search, Settings, X } from 'lucide-react';
import { useCurrentUser, useLogout, useSwitchOrganization } from '@/hooks/useAuth';
import { authApi } from '@/services/auth';
import { toast } from '@/stores/toastStore';
import { cn } from '@/utils/cn';
import { Menu } from '@/components/ui/Menu';
import { IconButton } from '@/components/ui/Button';
import { Logo } from '@/components/layout/Logo';
import { Avatar } from '@/components/ui/Avatar';
import { NAVIGATION, type NavItem } from './navigation';
import { CreateWorkspaceDialog } from './CreateWorkspaceDialog';
import { NotificationBell } from './NotificationBell';

function NavEntry({ item, depth = 0, onNavigate }: { item: NavItem; depth?: number; onNavigate?: () => void }) {
    const { t } = useTranslation();
    const Icon = item.icon;
    const base = cn('group flex h-8 items-center gap-2.5 rounded-md px-2 text-[13.5px] transition-colors', depth > 0 && 'pl-8 h-7 text-[13px]');

    if (!item.available) {
        return (
            <span className={cn(base, 'cursor-not-allowed text-subtle')} title={t('app.planned_hint')} aria-disabled="true">
                {depth === 0 && <Icon className="size-4 shrink-0" aria-hidden="true" />}
                <span className="flex-1 truncate">{t(item.labelKey)}</span>
                <span className="rounded bg-surface-2 px-1 text-[10px] font-medium uppercase tracking-wide text-subtle">{t('app.planned')}</span>
            </span>
        );
    }

    return (
        <NavLink
            to={item.to}
            end={item.key === 'mine' || item.key === 'documents'}
            onClick={onNavigate}
            className={({ isActive }) =>
                cn(base, isActive && (depth > 0 || !item.children) ? 'bg-surface-3 font-medium text-ink' : 'text-muted hover:bg-surface-2 hover:text-ink')
            }
        >
            {depth === 0 && <Icon className="size-4 shrink-0" aria-hidden="true" />}
            <span className="truncate">{t(item.labelKey)}</span>
        </NavLink>
    );
}

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const switchOrg = useSwitchOrganization();
    const navigate = useNavigate();
    const [creating, setCreating] = useState(false);
    const isAdmin = me.roles.includes('super-admin') || me.roles.includes('admin');

    return (
        <div className="flex h-full flex-col">
            <div className="flex h-14 items-center px-4">
                <Logo />
            </div>

            <div className="px-3 pb-3">
                <Menu
                    align="start"
                    className="w-full"
                    trigger={(props) => (
                        <button
                            type="button"
                            {...props}
                            className="flex w-full items-center gap-2.5 rounded-lg border border-line bg-surface px-2.5 py-2 text-left shadow-card hover:bg-surface-2"
                        >
                            <span
                                className="flex size-6 shrink-0 items-center justify-center rounded text-[11px] font-semibold text-white"
                                style={{ background: me.current_organization.brand_color ?? 'var(--accent)' }}
                                aria-hidden="true"
                            >
                                {me.current_organization.name.slice(0, 1).toUpperCase()}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[13px] font-medium">{me.current_organization.name}</span>
                                <span className="block text-[11px] text-muted">{me.entitlements.plan.name}</span>
                            </span>
                            <ChevronsUpDown className="size-3.5 text-subtle" aria-hidden="true" />
                        </button>
                    )}
                    items={[
                        ...me.organizations.map((org) => ({
                            label: org.name,
                            icon: org.id === me.current_organization.id ? <Check /> : <span className="inline-block size-4" />,
                            onSelect: () => {
                                if (org.id === me.current_organization.id) return;
                                switchOrg.mutate(org.id, {
                                    onSuccess: () => navigate('/app/dashboard'),
                                    onError: (e) => toast.error(e.message),
                                });
                            },
                        })),
                        'separator' as const,
                        { label: t('settings.create_workspace'), icon: <Plus />, onSelect: () => setCreating(true) },
                    ]}
                />
            </div>

            <nav aria-label={t('nav.main')} className="flex-1 space-y-0.5 overflow-y-auto px-3 pb-4 scrollbar-thin">
                {NAVIGATION.map((item) => {
                    const flagOff = item.feature !== undefined && me.features[item.feature] === false;
                    const entry = flagOff ? { ...item, available: false } : item;
                    return (
                        <div key={item.key}>
                            <NavEntry item={entry} onNavigate={onNavigate} />
                            {entry.available && item.children && (
                                <div className="mt-0.5 space-y-0.5">
                                    {item.children.map((child) => (
                                        <NavEntry key={child.key} item={child} depth={1} onNavigate={onNavigate} />
                                    ))}
                                </div>
                            )}
                        </div>
                    );
                })}
                {isAdmin && (
                    <div className="pt-3">
                        <NavEntry item={{ key: 'admin', labelKey: 'nav.admin', to: '/app/admin', icon: Settings, available: false }} />
                    </div>
                )}
            </nav>

            <CreateWorkspaceDialog open={creating} onClose={() => setCreating(false)} />
        </div>
    );
}

function GlobalSearch() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const location = useLocation();
    const [value, setValue] = useState(location.pathname === '/app/search' ? (params.get('q') ?? '') : '');

    // Ctrl/Cmd+K focuses search.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                document.getElementById('global-search')?.focus();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (value.trim().length >= 2) navigate(`/app/search?q=${encodeURIComponent(value.trim())}`);
    };

    return (
        <form role="search" onSubmit={submit} className="relative w-full max-w-xl">
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-subtle" aria-hidden="true" />
            <label htmlFor="global-search" className="sr-only">
                {t('app.search')}
            </label>
            <input
                id="global-search"
                type="search"
                value={value}
                onChange={(e) => setValue(e.target.value)}
                placeholder={t('documents.search_placeholder')}
                className="h-9 w-full rounded-lg border border-transparent bg-surface-2 pl-9 pr-14 text-sm placeholder:text-subtle focus:border-line focus:bg-surface focus:outline-none focus:ring-2 focus:ring-accent/20"
            />
            <kbd className="pointer-events-none absolute right-2.5 top-1/2 hidden -translate-y-1/2 rounded border border-line px-1.5 font-mono text-[10px] text-subtle sm:block">
                Ctrl K
            </kbd>
        </form>
    );
}

function UserMenu() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const logout = useLogout();
    const navigate = useNavigate();

    return (
        <Menu
            trigger={(props) => (
                <button type="button" {...props} className="rounded-full" aria-label={me.user.name}>
                    <Avatar name={me.user.name} src={me.user.avatar_url} />
                </button>
            )}
            items={[
                { label: `${me.user.name}`, onSelect: () => navigate('/app/settings/profile'), hint: me.user.email },
                'separator',
                { label: t('nav.settings'), icon: <Settings />, onSelect: () => navigate('/app/settings') },
                { label: t('auth.sign_out'), icon: <LogOut />, onSelect: () => logout.mutate() },
            ]}
        />
    );
}

function VerifyEmailBanner() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const [sent, setSent] = useState(false);
    if (me.user.email_verified) return null;

    return (
        <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-line bg-warning-soft px-4 py-2 text-center text-[13px] text-warning">
            <span>{t('auth.verify_banner')}</span>
            <button
                type="button"
                disabled={sent}
                className="font-medium underline disabled:no-underline disabled:opacity-60"
                onClick={() =>
                    authApi.resendVerification().then(
                        (r) => {
                            setSent(true);
                            toast.success(r.message ?? '');
                        },
                        (e: Error) => toast.error(e.message),
                    )
                }
            >
                {t('auth.resend')}
            </button>
        </div>
    );
}

export function AppShell() {
    const { t } = useTranslation();
    const [drawer, setDrawer] = useState(false);
    const location = useLocation();

    useEffect(() => setDrawer(false), [location.pathname]);

    return (
        <div className="flex h-full">
            <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[200] focus:rounded focus:bg-surface focus:px-3 focus:py-2 focus:shadow-pop">
                Skip to content
            </a>

            <aside className="hidden w-60 shrink-0 border-r border-line bg-bg lg:block">
                <Sidebar />
            </aside>

            {drawer && (
                <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label={t('nav.main')}>
                    <div className="absolute inset-0 bg-black/40" onClick={() => setDrawer(false)} />
                    <aside className="absolute inset-y-0 left-0 w-72 bg-bg shadow-pop">
                        <div className="absolute right-2 top-2.5">
                            <IconButton label={t('nav.close_menu')} onClick={() => setDrawer(false)}>
                                <X className="size-4" />
                            </IconButton>
                        </div>
                        <Sidebar onNavigate={() => setDrawer(false)} />
                    </aside>
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col">
                <VerifyEmailBanner />
                <header className="flex h-14 shrink-0 items-center gap-3 border-b border-line bg-surface/80 px-3 backdrop-blur sm:px-5">
                    <IconButton label={t('nav.open_menu')} className="lg:hidden" onClick={() => setDrawer(true)}>
                        <MenuIcon className="size-5" />
                    </IconButton>
                    <GlobalSearch />
                    <div className="ml-auto flex items-center gap-2">
                        <NotificationBell />
                        <UserMenu />
                    </div>
                </header>
                <main id="main" tabIndex={-1} className="min-h-0 flex-1 overflow-y-auto scrollbar-thin focus:outline-none">
                    <Outlet />
                </main>
            </div>
        </div>
    );
}
