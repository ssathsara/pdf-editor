import { useEffect, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ChevronDown, ChevronUp, Maximize, Minimize, Minus, PanelLeft, Plus, RotateCw, Search } from 'lucide-react';
import { IconButton } from '@/components/ui/Button';

export type ZoomMode = 'fit-width' | 'fit-page' | number;

export const ZOOM_STEPS = [0.25, 0.5, 0.67, 0.75, 0.9, 1, 1.1, 1.25, 1.5, 1.75, 2, 2.5, 3, 4];

interface ViewerToolbarProps {
    page: number;
    pageCount: number;
    onPage: (page: number) => void;
    zoom: ZoomMode;
    effectiveScale: number;
    onZoom: (zoom: ZoomMode) => void;
    onRotate: () => void;
    sidebarOpen: boolean;
    onToggleSidebar: () => void;
    findOpen: boolean;
    onToggleFind: () => void;
    fullscreen: boolean;
    onToggleFullscreen: () => void;
    trailing?: ReactNode;
}

export function nextZoom(current: number, direction: 1 | -1): number {
    if (direction > 0) return ZOOM_STEPS.find((z) => z > current + 0.001) ?? ZOOM_STEPS[ZOOM_STEPS.length - 1]!;
    return [...ZOOM_STEPS].reverse().find((z) => z < current - 0.001) ?? ZOOM_STEPS[0]!;
}

export function ViewerToolbar(props: ViewerToolbarProps) {
    const { t } = useTranslation();
    const [pageInput, setPageInput] = useState(String(props.page));
    useEffect(() => setPageInput(String(props.page)), [props.page]);

    const commitPage = () => {
        const n = Number(pageInput);
        if (Number.isInteger(n) && n >= 1 && n <= props.pageCount) props.onPage(n);
        else setPageInput(String(props.page));
    };

    const zoomValue = typeof props.zoom === 'number' ? String(props.zoom) : props.zoom;

    return (
        <div role="toolbar" aria-label="PDF" className="flex h-11 shrink-0 items-center gap-1 overflow-x-auto border-b border-line bg-surface px-2 scrollbar-thin">
            <IconButton label={t('viewer.toggle_thumbnails')} active={props.sidebarOpen} onClick={props.onToggleSidebar}>
                <PanelLeft className="size-4" />
            </IconButton>
            <span className="mx-1 h-5 w-px bg-line" aria-hidden="true" />
            <IconButton label={t('viewer.previous_page')} disabled={props.page <= 1} onClick={() => props.onPage(props.page - 1)}>
                <ChevronUp className="size-4" />
            </IconButton>
            <IconButton label={t('viewer.next_page')} disabled={props.page >= props.pageCount} onClick={() => props.onPage(props.page + 1)}>
                <ChevronDown className="size-4" />
            </IconButton>
            <div className="flex items-center gap-1.5 text-[13px] text-muted">
                <label htmlFor="page-input" className="sr-only">
                    {t('viewer.page')}
                </label>
                <input
                    id="page-input"
                    inputMode="numeric"
                    value={pageInput}
                    onChange={(e) => setPageInput(e.target.value.replace(/\D/g, ''))}
                    onBlur={commitPage}
                    onKeyDown={(e) => e.key === 'Enter' && commitPage()}
                    className="h-7 w-11 rounded border border-line bg-surface text-center tabular-nums text-ink focus:border-accent focus:outline-none"
                />
                <span className="whitespace-nowrap tabular-nums">{t('viewer.of', { count: props.pageCount })}</span>
            </div>
            <span className="mx-1 h-5 w-px bg-line" aria-hidden="true" />
            <IconButton label={t('viewer.zoom_out')} onClick={() => props.onZoom(nextZoom(props.effectiveScale, -1))}>
                <Minus className="size-4" />
            </IconButton>
            <label htmlFor="zoom-select" className="sr-only">
                Zoom
            </label>
            <div className="relative">
                <select
                    id="zoom-select"
                    value={ZOOM_STEPS.includes(Number(zoomValue)) || typeof props.zoom !== 'number' ? zoomValue : 'custom'}
                    onChange={(e) => {
                        const v = e.target.value;
                        props.onZoom(v === 'fit-width' || v === 'fit-page' ? v : Number(v));
                    }}
                    className="h-7 appearance-none rounded border border-line bg-surface pl-2 pr-6 text-[13px] tabular-nums focus:border-accent focus:outline-none"
                >
                    <option value="fit-width">{t('viewer.fit_width')}</option>
                    <option value="fit-page">{t('viewer.fit_page')}</option>
                    {typeof props.zoom === 'number' && !ZOOM_STEPS.includes(props.zoom) && <option value="custom">{Math.round(props.zoom * 100)}%</option>}
                    {ZOOM_STEPS.map((z) => (
                        <option key={z} value={z}>
                            {Math.round(z * 100)}%
                        </option>
                    ))}
                </select>
                <ChevronDown className="pointer-events-none absolute right-1.5 top-1/2 size-3.5 -translate-y-1/2 text-subtle" aria-hidden="true" />
            </div>
            <IconButton label={t('viewer.zoom_in')} onClick={() => props.onZoom(nextZoom(props.effectiveScale, 1))}>
                <Plus className="size-4" />
            </IconButton>
            <IconButton label={t('viewer.rotate')} onClick={props.onRotate}>
                <RotateCw className="size-4" />
            </IconButton>
            <IconButton label={t('viewer.search')} active={props.findOpen} onClick={props.onToggleFind}>
                <Search className="size-4" />
            </IconButton>
            <IconButton label={props.fullscreen ? t('viewer.exit_fullscreen') : t('viewer.fullscreen')} onClick={props.onToggleFullscreen} className="hidden sm:inline-flex">
                {props.fullscreen ? <Minimize className="size-4" /> : <Maximize className="size-4" />}
            </IconButton>
            <div className="ml-auto flex items-center gap-1">{props.trailing}</div>
        </div>
    );
}
