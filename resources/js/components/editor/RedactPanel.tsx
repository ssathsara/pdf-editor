import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, EyeOff, Search } from 'lucide-react';
import type { PDFDocumentProxy } from '@/lib/pdf';
import { useEditorStore } from '@/stores/editorStore';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input } from '@/components/ui/Input';
import { ConfirmDialog } from '@/components/ui/Dialog';
import { toast } from '@/stores/toastStore';
import type { EditorObject } from '@/types/editor';

export const REDACTION_PATTERNS: Record<string, RegExp> = {
    email: /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi,
    phone: /(?:\+?\d{1,3}[\s.-]?)?(?:\(\d{2,4}\)[\s.-]?)?\d{3,4}[\s.-]?\d{3,4}(?:[\s.-]?\d{2,4})?/g,
    number: /\b(?:\d[ -]?){8,19}\b/g, // account / card / ID numbers
};

interface Area {
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
}

/**
 * Finds text matches with PDF.js text positions and returns boxes in the
 * editor's coordinate space (points, top-left of the displayed page).
 * Positions inside a text run are estimated proportionally by character.
 */
export async function findTextAreas(pdf: PDFDocumentProxy, matcher: RegExp): Promise<Area[]> {
    const areas: Area[] = [];
    for (let n = 1; n <= pdf.numPages; n++) {
        const page = await pdf.getPage(n);
        const viewport = page.getViewport({ scale: 1 });
        const content = await page.getTextContent();
        for (const item of content.items) {
            if (!('str' in item) || !item.str) continue;
            const [, , c, d, e, f] = item.transform as number[];
            const fontHeight = Math.hypot(c!, d!) || item.height || 10;
            const regex = new RegExp(matcher.source, matcher.flags.includes('g') ? matcher.flags : `${matcher.flags}g`);
            for (const match of item.str.matchAll(regex)) {
                if (!match[0].trim()) continue;
                const start = (match.index ?? 0) / item.str.length;
                const end = ((match.index ?? 0) + match[0].length) / item.str.length;
                // Character positions inside a run are estimated from the average glyph width,
                // which can be off by about a character in proportional fonts. For redaction,
                // over-covering is the safe error: pad by one average character on each side.
                const avgChar = item.width / item.str.length;
                const x1 = Math.max(e!, e! + item.width * start - avgChar);
                const x2 = Math.min(e! + item.width, e! + item.width * end + avgChar);
                // Map both corners from PDF user space to the displayed (rotated, top-left) page space.
                const [ax, ay] = viewport.convertToViewportPoint(x1, f! - fontHeight * 0.25) as [number, number];
                const [bx, by] = viewport.convertToViewportPoint(x2, f! + fontHeight * 0.95) as [number, number];
                areas.push({ page: n, x: Math.min(ax, bx), y: Math.min(ay, by), width: Math.abs(bx - ax), height: Math.abs(by - ay) });
            }
        }
    }
    return areas;
}

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export function RedactPanel({ pdf, onApply, busy }: { pdf: PDFDocumentProxy; onApply: (areas: EditorObject[]) => Promise<void>; busy: boolean }) {
    const { t } = useTranslation();
    // Select the stable array and derive locally: a selector returning a fresh
    // filtered array would re-render forever (React error #185).
    const objects = useEditorStore((s) => s.objects);
    const redactions = useMemo(() => objects.filter((o) => o.type === 'redaction'), [objects]);
    const otherEdits = useEditorStore((s) => s.objects.some((o) => o.type !== 'redaction'));
    const [custom, setCustom] = useState('');
    const [patterns, setPatterns] = useState<Record<string, boolean>>({ email: false, phone: false, number: false });
    const [searching, setSearching] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const mark = async () => {
        setSearching(true);
        try {
            const matchers = Object.entries(patterns)
                .filter(([, on]) => on)
                .map(([key]) => REDACTION_PATTERNS[key]!);
            if (custom.trim()) matchers.push(new RegExp(escapeRegExp(custom.trim()), 'gi'));
            const found = (await Promise.all(matchers.map((m) => findTextAreas(pdf, m)))).flat();
            if (!found.length) {
                toast.info(t('redact.no_matches'));
                return;
            }
            const store = useEditorStore.getState();
            const before = store.objects;
            const z = Math.max(0, ...before.map((o) => o.zIndex)) + 1;
            useEditorStore.setState({
                objects: [
                    ...before,
                    ...found.map((a, i) => ({ id: crypto.randomUUID(), page: a.page, type: 'redaction' as const, geometry: { x: a.x - 1, y: a.y - 1, width: a.width + 2, height: a.height + 2, rotation: 0 }, properties: {}, zIndex: z + i })),
                ],
            });
            store.commit(before);
            toast.success(t('redact.marked', { count: found.length }));
        } finally {
            setSearching(false);
        }
    };

    return (
        <div className="space-y-5 p-3 text-[13px]">
            <p className="text-muted">{t('redact.intro')}</p>
            <p className="text-[12px] text-muted">{t('redact.review_hint')}</p>
            <Button
                size="sm"
                className="w-full"
                icon={<EyeOff className="size-4" />}
                onClick={() => useEditorStore.getState().setTool('redact')}
            >
                {t('redact.draw')}
            </Button>

            <section className="space-y-2">
                <h3 className="text-[12px] font-semibold uppercase tracking-wide text-subtle">{t('redact.find')}</h3>
                {Object.keys(patterns).map((key) => (
                    <Checkbox key={key} label={t(`redact.pattern_${key}`)} checked={patterns[key]} onChange={(e) => setPatterns({ ...patterns, [key]: e.target.checked })} />
                ))}
                <label className="block">
                    <span className="sr-only">{t('redact.custom')}</span>
                    <Input className="h-8 text-[13px]" placeholder={t('redact.custom')} value={custom} onChange={(e) => setCustom(e.target.value)} />
                </label>
                <Button size="sm" className="w-full" loading={searching} icon={<Search className="size-4" />} disabled={!custom.trim() && !Object.values(patterns).some(Boolean)} onClick={() => void mark()}>
                    {t('redact.mark_matches')}
                </Button>
            </section>

            <section className="space-y-2 border-t border-line pt-4">
                <p className="font-medium">{t('redact.marked_count', { count: redactions.length })}</p>
                {otherEdits && (
                    <p className="flex gap-1.5 text-[12px] text-warning">
                        <AlertTriangle className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        {t('redact.save_other_edits')}
                    </p>
                )}
                <Button variant="danger" className="h-auto min-h-9 w-full whitespace-normal py-2" disabled={!redactions.length || otherEdits} loading={busy} onClick={() => setConfirming(true)}>
                    {t('redact.apply')}
                </Button>
            </section>

            <ConfirmDialog
                open={confirming}
                onClose={() => setConfirming(false)}
                onConfirm={() => onApply(redactions)}
                title={t('redact.confirm_title')}
                message={
                    <div className="space-y-2">
                        <p>{t('redact.confirm_body', { count: redactions.length })}</p>
                        <p className="font-medium text-danger">{t('redact.confirm_irreversible')}</p>
                    </div>
                }
                confirmLabel={t('redact.apply')}
                danger
            />
        </div>
    );
}

/** Renders a page to PNG at the given DPI with PDF.js (fallback raster for servers without Ghostscript). */
export async function renderPageRaster(pdf: PDFDocumentProxy, pageNumber: number, dpi = 150): Promise<Blob> {
    const page = await pdf.getPage(pageNumber);
    const viewport = page.getViewport({ scale: dpi / 72 });
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(viewport.width);
    canvas.height = Math.round(viewport.height);
    await page.render({ canvas, viewport }).promise;
    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Render failed'))), 'image/png'));
}
