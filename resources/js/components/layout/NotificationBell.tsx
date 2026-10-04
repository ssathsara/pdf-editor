import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Bell } from 'lucide-react';
import { notificationsApi } from '@/services/sharing';
import { IconButton } from '@/components/ui/Button';
import { formatRelative } from '@/utils/format';
import { cn } from '@/utils/cn';

type Item = Awaited<ReturnType<typeof notificationsApi.list>>['data'][number];

function describe(item: Item, t: (k: string, o?: Record<string, unknown>) => string): string {
    const d = item.data as { type: string; actor?: { name: string }; document?: { title: string }; role?: string };
    const key = `notifications.${d.type}`;
    return t(key, { name: d.actor?.name ?? '', title: d.document?.title ?? '', role: d.role ? t(`sharing.role_${d.role}`) : '' });
}

export function NotificationBell() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const client = useQueryClient();
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);
    const query = useQuery({ queryKey: ['notifications'], queryFn: notificationsApi.list, refetchInterval: 60_000 });
    const unread = Number(query.data?.meta?.unread ?? 0);

    useEffect(() => {
        if (!open) return;
        const close = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', esc);
        };
    }, [open]);

    const markAll = async () => {
        await notificationsApi.markRead();
        void client.invalidateQueries({ queryKey: ['notifications'] });
    };

    return (
        <div ref={ref} className="relative">
            <IconButton label={unread ? t('notifications.title_unread', { count: unread }) : t('notifications.title')} onClick={() => setOpen(!open)} aria-expanded={open}>
                <Bell className="size-4.5" />
                {unread > 0 && (
                    <span className="absolute right-1.5 top-1.5 flex min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-semibold leading-4 text-white" aria-hidden="true">
                        {unread > 9 ? '9+' : unread}
                    </span>
                )}
            </IconButton>
            {open && (
                <div role="dialog" aria-label={t('notifications.title')} className="absolute right-0 top-full z-50 mt-1 w-80 rounded-lg border border-line bg-surface shadow-pop">
                    <div className="flex items-center justify-between border-b border-line px-3 py-2">
                        <h2 className="text-[13px] font-semibold">{t('notifications.title')}</h2>
                        {unread > 0 && (
                            <button type="button" className="text-[12px] text-accent hover:underline" onClick={() => void markAll()}>
                                {t('notifications.mark_all')}
                            </button>
                        )}
                    </div>
                    <ul className="max-h-96 overflow-y-auto scrollbar-thin">
                        {!query.data?.data.length && <li className="px-3 py-8 text-center text-[13px] text-muted">{t('notifications.empty')}</li>}
                        {query.data?.data.map((item) => (
                            <li key={item.id}>
                                <button
                                    type="button"
                                    className={cn('flex w-full gap-2 px-3 py-2.5 text-left text-[13px] hover:bg-surface-2', !item.read_at && 'bg-accent-soft/40')}
                                    onClick={() => {
                                        setOpen(false);
                                        void notificationsApi.markRead([item.id]).then(() => client.invalidateQueries({ queryKey: ['notifications'] }));
                                        if (item.data.url) navigate(item.data.url);
                                    }}
                                >
                                    {!item.read_at && <span className="mt-1.5 size-2 shrink-0 rounded-full bg-accent" aria-label={t('notifications.unread')} />}
                                    <span className="min-w-0">
                                        <span className="block">{describe(item, t)}</span>
                                        <span className="block text-[11.5px] text-subtle">{formatRelative(item.created_at)}</span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
