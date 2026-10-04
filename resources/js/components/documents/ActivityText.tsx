import { useTranslation } from 'react-i18next';
import type { ActivityEntry } from '@/types/api';

/** "Alex viewed the document" — event keys are translated, unknown ones shown verbatim. */
export function ActivityText({ entry }: { entry: ActivityEntry }) {
    const { t, i18n } = useTranslation();
    const key = `activity.${entry.event}`;
    const verb = i18n.exists(key) ? t(key) : entry.event;
    const actor = entry.user?.name ?? (entry.via_share_link ? 'Someone with the link' : 'System');

    return (
        <>
            <span className="font-medium">{actor}</span> {verb}
        </>
    );
}
