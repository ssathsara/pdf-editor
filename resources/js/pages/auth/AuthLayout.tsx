import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { FileSignature, ScanText, Sparkles } from 'lucide-react';
import { Logo } from '@/components/layout/Logo';

export function AuthLayout({ title, subtitle, children, footer }: { title: string; subtitle?: ReactNode; children: ReactNode; footer?: ReactNode }) {
    const { t } = useTranslation();

    return (
        <div className="grid min-h-full lg:grid-cols-[1fr_minmax(0,560px)]">
            <div className="flex flex-col px-6 py-8 sm:px-12">
                <Logo to="/" />
                <div className="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-10">
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {subtitle && <p className="mt-2 text-sm text-muted">{subtitle}</p>}
                    <div className="mt-8">{children}</div>
                    {footer && <div className="mt-8 text-center text-sm text-muted">{footer}</div>}
                </div>
            </div>
            <aside className="relative hidden overflow-hidden border-l border-line bg-surface-2 lg:flex lg:flex-col lg:justify-between lg:p-12" aria-hidden="true">
                <p className="max-w-sm text-[22px] font-semibold leading-snug tracking-tight">{t('auth.tagline')}</p>
                <div className="relative mx-auto w-full max-w-sm">
                    <div className="rounded-xl border border-line bg-surface p-5 shadow-pop">
                        <div className="mb-4 flex items-center gap-2 text-[13px] font-medium">
                            <span className="size-2 rounded-full bg-success" />
                            Master Services Agreement.pdf
                        </div>
                        <div className="space-y-2">
                            <div className="h-2 w-11/12 rounded bg-surface-3" />
                            <div className="h-2 w-10/12 rounded bg-surface-3" />
                            <div className="h-2 w-7/12 rounded bg-yellow-300/60" />
                            <div className="h-2 w-9/12 rounded bg-surface-3" />
                        </div>
                        <div className="mt-5 flex items-end justify-between">
                            <span className="font-[Caveat] text-3xl text-accent">A. Perera</span>
                            <span className="text-[11px] text-subtle">Signed · 2 of 2</span>
                        </div>
                    </div>
                    <div className="absolute -bottom-8 -right-4 w-60 rounded-xl border border-line bg-surface p-3.5 text-[12.5px] shadow-pop">
                        <div className="mb-1.5 flex items-center gap-1.5 font-medium">
                            <Sparkles className="size-3.5 text-accent" /> What are the payment terms?
                        </div>
                        <p className="text-muted">Net 30 from invoice date, 1.5% monthly late fee.</p>
                        <p className="mt-1.5 text-[11px] text-accent">Source · page 4</p>
                    </div>
                </div>
                <ul className="flex gap-6 text-[13px] text-muted">
                    <li className="flex items-center gap-1.5">
                        <FileSignature className="size-4" /> E-signatures
                    </li>
                    <li className="flex items-center gap-1.5">
                        <ScanText className="size-4" /> OCR
                    </li>
                    <li className="flex items-center gap-1.5">
                        <Sparkles className="size-4" /> AI assistant
                    </li>
                </ul>
            </aside>
        </div>
    );
}
