import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';

export interface CropBox {
    x: number;
    y: number;
    w: number;
    h: number;
}

/**
 * Crops an image asset in the browser (canvas) and returns the cropped PNG
 * plus the crop box as fractions, so the caller can upload it as a new asset
 * and resize the object proportionally. The original asset is untouched.
 */
export function CropDialog({ src, onClose, onCropped }: { src: string; onClose: () => void; onCropped: (blob: Blob, box: CropBox) => Promise<void> }) {
    const { t } = useTranslation();
    const imgRef = useRef<HTMLImageElement>(null);
    const [box, setBox] = useState<CropBox>({ x: 0.1, y: 0.1, w: 0.8, h: 0.8 });
    const [busy, setBusy] = useState(false);
    const drag = useRef<{ sx: number; sy: number } | null>(null);

    const frac = (e: React.PointerEvent) => {
        const r = imgRef.current!.getBoundingClientRect();
        return [Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)), Math.max(0, Math.min(1, (e.clientY - r.top) / r.height))] as const;
    };

    const apply = async () => {
        const img = imgRef.current!;
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(img.naturalWidth * box.w));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * box.h));
        canvas.getContext('2d')!.drawImage(img, img.naturalWidth * box.x, img.naturalHeight * box.y, canvas.width, canvas.height, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob>((resolve) => canvas.toBlob((b) => resolve(b!), 'image/png'));
        setBusy(true);
        try {
            await onCropped(blob, box);
            onClose();
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog
            open
            onClose={onClose}
            title={t('editor.crop')}
            size="lg"
            description={t('editor.crop_hint')}
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" loading={busy} disabled={box.w < 0.02 || box.h < 0.02} onClick={() => void apply()}>
                        {t('editor.crop_apply')}
                    </Button>
                </>
            }
        >
            <div
                className="relative mx-auto w-fit touch-none select-none"
                onPointerDown={(e) => {
                    const [x, y] = frac(e);
                    drag.current = { sx: x, sy: y };
                    e.currentTarget.setPointerCapture(e.pointerId);
                    setBox({ x, y, w: 0, h: 0 });
                }}
                onPointerMove={(e) => {
                    if (!drag.current) return;
                    const [x, y] = frac(e);
                    const { sx, sy } = drag.current;
                    setBox({ x: Math.min(sx, x), y: Math.min(sy, y), w: Math.abs(x - sx), h: Math.abs(y - sy) });
                }}
                onPointerUp={() => {
                    drag.current = null;
                }}
            >
                <img ref={imgRef} src={src} alt="" className="max-h-[60vh] max-w-full" draggable={false} />
                <div
                    className="pointer-events-none absolute border-2 border-accent"
                    style={{ left: `${box.x * 100}%`, top: `${box.y * 100}%`, width: `${box.w * 100}%`, height: `${box.h * 100}%`, boxShadow: '0 0 0 9999px rgb(0 0 0 / 0.45)' }}
                />
            </div>
        </Dialog>
    );
}
