import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Check, X } from 'lucide-react';
import { useCurrentUser, ME_KEY } from '@/hooks/useAuth';
import { authApi } from '@/services/auth';
import { IconButton } from '@/components/ui/Button';
import { cn } from '@/utils/cn';

/**
 * Onboarding steps are marked done by the server as users reach them
 * (e.g. first upload). Only steps whose features exist are listed.
 */
const STEPS = [
    { key: 'upload', labelKey: 'onboarding.upload' },
    { key: 'editor', labelKey: 'onboarding.editor' },
] as const;

export function OnboardingChecklist() {
    const { t } = useTranslation();
    const me = useCurrentUser();
    const client = useQueryClient();
    const done = me.user.onboarding?.steps ?? {};

    const skip = async () => {
        await authApi.onboarding({ skip: true });
        await client.invalidateQueries({ queryKey: ME_KEY });
    };

    return (
        <section aria-labelledby="onboarding-title" className="mb-6 rounded-lg border border-line bg-surface p-4 shadow-card">
            <div className="flex items-start justify-between">
                <h2 id="onboarding-title" className="text-[14px] font-semibold">
                    {t('onboarding.title')}
                </h2>
                <IconButton label={t('onboarding.dismiss')} size="sm" onClick={() => void skip()}>
                    <X className="size-4" />
                </IconButton>
            </div>
            <ol className="mt-3 flex flex-wrap gap-2">
                {STEPS.map((step, i) => {
                    const complete = Boolean(done[step.key]);
                    return (
                        <li key={step.key} className={cn('flex items-center gap-2 rounded-full border px-3 py-1.5 text-[13px]', complete ? 'border-success/30 bg-success-soft text-success' : 'border-line text-muted')}>
                            <span className={cn('flex size-5 items-center justify-center rounded-full text-[11px] font-semibold', complete ? 'bg-success text-white' : 'bg-surface-3 text-muted')}>
                                {complete ? <Check className="size-3" aria-hidden="true" /> : i + 1}
                            </span>
                            {t(step.labelKey)}
                            <span className="sr-only">{complete ? '(done)' : ''}</span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
