import { useEffect } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useCapabilities } from '@/hooks/useCapabilities';
import { TOOLS } from './toolCatalog';
import { cn } from '@/utils/cn';

export function ToolsPage() {
    const { t } = useTranslation();
    const { data: caps } = useCapabilities();

    useEffect(() => {
        document.title = `${t('nav.pdf_tools')} · DocSpace`;
    }, [t]);

    return (
        <div className="mx-auto max-w-6xl px-4 py-6 sm:px-8">
            <h1 className="text-xl font-semibold tracking-tight">{t('nav.pdf_tools')}</h1>
            <p className="mt-1 text-sm text-muted">{t('tools.subtitle')}</p>
            <ul className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {TOOLS.map((tool) => {
                    const reason = caps ? (tool.unavailable?.(caps) ?? null) : null;
                    const Icon = tool.icon;
                    const content = (
                        <>
                            <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-lg', reason ? 'bg-surface-2 text-subtle' : 'bg-accent-soft text-accent')}>
                                <Icon className="size-5" aria-hidden="true" />
                            </span>
                            <span className="min-w-0">
                                <span className="block text-[14px] font-semibold">{t(`tools.${tool.slug}_title`)}</span>
                                <span className="mt-0.5 block text-[12.5px] text-muted">{reason ?? t(`tools.${tool.slug}_desc`)}</span>
                            </span>
                        </>
                    );
                    return (
                        <li key={tool.slug}>
                            {reason ? (
                                <div aria-disabled="true" className="flex h-full cursor-not-allowed gap-3 rounded-lg border border-line bg-surface p-4 opacity-70">
                                    {content}
                                </div>
                            ) : (
                                <Link to={`/app/tools/${tool.slug}`} className="flex h-full gap-3 rounded-lg border border-line bg-surface p-4 shadow-card transition hover:border-accent hover:shadow-pop">
                                    {content}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
