import { useEffect, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Eraser, Trash2, Upload } from 'lucide-react';
import { Dialog } from '@/components/ui/Dialog';
import { Button, IconButton } from '@/components/ui/Button';
import { Checkbox, Field, Input } from '@/components/ui/Input';
import { editorApi, type SavedSignature } from '@/services/editor';
import { toast } from '@/stores/toastStore';
import { cn } from '@/utils/cn';

export const SIGNATURE_FONTS = [
    { id: 'Caveat', css: '"Caveat", cursive' },
    { id: 'Dancing Script', css: '"Dancing Script", cursive' },
    { id: 'Great Vibes', css: '"Great Vibes", cursive' },
] as const;

type Mode = 'saved' | 'draw' | 'type' | 'upload';

/** Canvas signature pad with smoothed strokes; exports a trimmed transparent PNG. */
function SignaturePad({ onChange }: { onChange: (blob: Blob | null) => void }) {
    const { t } = useTranslation();
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
    const hasInk = useRef(false);

    useEffect(() => {
        const canvas = canvasRef.current!;
        const dpr = window.devicePixelRatio || 1;
        canvas.width = canvas.clientWidth * dpr;
        canvas.height = canvas.clientHeight * dpr;
        const ctx = canvas.getContext('2d')!;
        ctx.scale(dpr, dpr);
        ctx.lineWidth = 2.4;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111827';
    }, []);

    const pos = (e: React.PointerEvent) => {
        const r = canvasRef.current!.getBoundingClientRect();
        return [e.clientX - r.left, e.clientY - r.top] as const;
    };

    const emit = () => {
        if (!hasInk.current) return onChange(null);
        trimmedPng(canvasRef.current!).then(onChange);
    };

    return (
        <div>
            <canvas
                ref={canvasRef}
                aria-label={t('editor.signature_draw_area')}
                className="h-40 w-full touch-none rounded-lg border border-dashed border-line-strong bg-white"
                onPointerDown={(e) => {
                    drawing.current = true;
                    e.currentTarget.setPointerCapture(e.pointerId);
                    const ctx = canvasRef.current!.getContext('2d')!;
                    const [x, y] = pos(e);
                    ctx.beginPath();
                    ctx.moveTo(x, y);
                }}
                onPointerMove={(e) => {
                    if (!drawing.current) return;
                    const ctx = canvasRef.current!.getContext('2d')!;
                    const [x, y] = pos(e);
                    ctx.lineTo(x, y);
                    ctx.stroke();
                    hasInk.current = true;
                }}
                onPointerUp={() => {
                    drawing.current = false;
                    emit();
                }}
            />
            <div className="mt-2 flex justify-end">
                <Button
                    size="sm"
                    variant="ghost"
                    icon={<Eraser className="size-4" />}
                    onClick={() => {
                        const c = canvasRef.current!;
                        c.getContext('2d')!.clearRect(0, 0, c.width, c.height);
                        hasInk.current = false;
                        onChange(null);
                    }}
                >
                    {t('editor.clear')}
                </Button>
            </div>
        </div>
    );
}

/** Crops transparent margins so placed signatures have a tight box. */
async function trimmedPng(source: HTMLCanvasElement): Promise<Blob> {
    const ctx = source.getContext('2d')!;
    const { width, height } = source;
    const data = ctx.getImageData(0, 0, width, height).data;
    let minX = width;
    let minY = height;
    let maxX = 0;
    let maxY = 0;
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3]! > 8) {
                minX = Math.min(minX, x);
                maxX = Math.max(maxX, x);
                minY = Math.min(minY, y);
                maxY = Math.max(maxY, y);
            }
        }
    }
    const pad = 8;
    const w = Math.max(1, maxX - minX + pad * 2);
    const h = Math.max(1, maxY - minY + pad * 2);
    const out = document.createElement('canvas');
    out.width = w;
    out.height = h;
    out.getContext('2d')!.drawImage(source, minX - pad, minY - pad, w, h, 0, 0, w, h);
    return new Promise((resolve) => out.toBlob((b) => resolve(b!), 'image/png'));
}

async function renderTyped(text: string, fontCss: string): Promise<Blob> {
    await document.fonts.load(`64px ${fontCss}`);
    const canvas = document.createElement('canvas');
    canvas.width = 900;
    canvas.height = 220;
    const ctx = canvas.getContext('2d')!;
    ctx.font = `96px ${fontCss}`;
    ctx.fillStyle = '#111827';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, 20, 110);
    return trimmedPng(canvas);
}

export function SignatureDialog({ open, onClose, onChoose }: { open: boolean; onClose: () => void; onChoose: (signature: SavedSignature) => void }) {
    const { t } = useTranslation();
    const client = useQueryClient();
    const saved = useQuery({ queryKey: ['signatures'], queryFn: editorApi.signatures, enabled: open });
    const [mode, setMode] = useState<Mode>('draw');
    const [kind, setKind] = useState<'signature' | 'initials'>('signature');
    const [drawn, setDrawn] = useState<Blob | null>(null);
    const [typed, setTyped] = useState('');
    const [font, setFont] = useState<string>(SIGNATURE_FONTS[0].id);
    const [uploaded, setUploaded] = useState<File | null>(null);
    const [makeDefault, setMakeDefault] = useState(true);
    const [busy, setBusy] = useState(false);

    // Default to "Saved" when signatures exist — but never override a tab the user already picked.
    const userPicked = useRef(false);
    useEffect(() => {
        if (!open) userPicked.current = false;
        else if (saved.data?.length && !userPicked.current) setMode('saved');
    }, [open, saved.data?.length]);

    const create = async () => {
        setBusy(true);
        try {
            let blob: Blob | null = null;
            if (mode === 'draw') blob = drawn;
            if (mode === 'type' && typed.trim()) blob = await renderTyped(typed.trim(), SIGNATURE_FONTS.find((f) => f.id === font)!.css);
            if (mode === 'upload') blob = uploaded;
            if (!blob) return;
            const signature = await editorApi.saveSignature(blob, { kind, method: mode === 'saved' ? 'draw' : mode, typed_text: mode === 'type' ? typed : undefined, font: mode === 'type' ? font : undefined, is_default: makeDefault });
            await client.invalidateQueries({ queryKey: ['signatures'] });
            onChoose(signature);
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    const tabs: Mode[] = saved.data?.length ? ['saved', 'draw', 'type', 'upload'] : ['draw', 'type', 'upload'];
    const ready = (mode === 'draw' && drawn) || (mode === 'type' && typed.trim()) || (mode === 'upload' && uploaded);

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={t('editor.signature_title')}
            size="lg"
            footer={
                mode !== 'saved' ? (
                    <>
                        <Button onClick={onClose}>{t('app.cancel')}</Button>
                        <Button variant="primary" loading={busy} disabled={!ready} onClick={() => void create()}>
                            {t('editor.signature_use')}
                        </Button>
                    </>
                ) : undefined
            }
        >
            <div role="tablist" className="mb-4 flex gap-1 rounded-lg bg-surface-2 p-1">
                {tabs.map((m) => (
                    <button
                        key={m}
                        role="tab"
                        aria-selected={mode === m}
                        onClick={() => {
                            userPicked.current = true;
                            setMode(m);
                        }}
                        className={cn('flex-1 rounded-md px-3 py-1.5 text-[13px] font-medium', mode === m ? 'bg-surface text-ink shadow-card' : 'text-muted hover:text-ink')}
                    >
                        {t(`editor.signature_${m}`)}
                    </button>
                ))}
            </div>

            {mode !== 'saved' && (
                <fieldset className="mb-4 flex gap-4 text-[13px]">
                    <legend className="sr-only">{t('editor.signature_kind')}</legend>
                    {(['signature', 'initials'] as const).map((k) => (
                        <label key={k} className="flex items-center gap-1.5">
                            <input type="radio" name="sig-kind" checked={kind === k} onChange={() => setKind(k)} className="accent-accent" />
                            {t(`editor.kind_${k}`)}
                        </label>
                    ))}
                </fieldset>
            )}

            {mode === 'saved' && (
                <ul className="grid grid-cols-2 gap-3">
                    {saved.data?.map((s) => (
                        <li key={s.id} className="group relative">
                            <button type="button" onClick={() => onChoose(s)} className="flex h-24 w-full items-center justify-center rounded-lg border border-line bg-white p-3 hover:border-accent">
                                <img src={s.image_url} alt={t(`editor.kind_${s.kind}`)} className="max-h-full max-w-full" />
                            </button>
                            <IconButton
                                size="sm"
                                label={t('app.delete')}
                                className="absolute right-1 top-1 bg-surface opacity-0 group-hover:opacity-100 focus:opacity-100"
                                onClick={() => void editorApi.deleteSignature(s.id).then(() => client.invalidateQueries({ queryKey: ['signatures'] }))}
                            >
                                <Trash2 className="size-3.5" />
                            </IconButton>
                        </li>
                    ))}
                </ul>
            )}
            {mode === 'draw' && <SignaturePad onChange={setDrawn} />}
            {mode === 'type' && (
                <div className="space-y-3">
                    <Field label={t('editor.signature_name')}>{(p) => <Input {...p} value={typed} onChange={(e) => setTyped(e.target.value)} maxLength={80} autoFocus />}</Field>
                    <div className="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label={t('editor.signature_font')}>
                        {SIGNATURE_FONTS.map((f) => (
                            <button
                                key={f.id}
                                type="button"
                                role="radio"
                                aria-checked={font === f.id}
                                onClick={() => setFont(f.id)}
                                className={cn('h-16 truncate rounded-lg border bg-white px-3 text-2xl text-[#111827]', font === f.id ? 'border-accent ring-2 ring-accent/30' : 'border-line')}
                                style={{ fontFamily: f.css }}
                            >
                                {typed || 'Your Name'}
                            </button>
                        ))}
                    </div>
                </div>
            )}
            {mode === 'upload' && (
                <label className="flex h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-line-strong text-[13px] text-muted hover:bg-surface-2">
                    {uploaded ? <img src={URL.createObjectURL(uploaded)} alt="" className="max-h-28" /> : <Upload className="size-5" aria-hidden="true" />}
                    <span>{uploaded ? uploaded.name : t('editor.signature_upload_hint')}</span>
                    <input type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={(e) => setUploaded(e.target.files?.[0] ?? null)} />
                </label>
            )}
            {mode !== 'saved' && <Checkbox className="mt-4" label={t('editor.signature_default')} checked={makeDefault} onChange={(e) => setMakeDefault(e.target.checked)} />}
        </Dialog>
    );
}
