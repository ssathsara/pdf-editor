import { memo, useEffect, useRef, type CSSProperties } from 'react';
import type { EditorObject } from '@/types/editor';

export const FONT_STACKS: Record<string, string> = {
    Helvetica: 'Helvetica, Arial, sans-serif',
    Times: '"Times New Roman", Times, serif',
    Courier: '"Courier New", Courier, monospace',
};

type Pt = [number, number];

interface Props {
    object: EditorObject;
    scale: number;
    assetUrl: (assetId: string) => string;
    editing: boolean;
    onTextChange?: (text: string, height: number) => void;
    onTextBlur?: () => void;
}

/**
 * Renders one object in *unrotated* page space scaled by `scale`
 * (the page layer applies the view rotation). Visuals mirror the server
 * renderer (App\Services\Pdf\ObjectRenderer) so what you see is what's saved.
 */
export const ObjectView = memo(function ObjectView({ object, scale, assetUrl, editing, onTextChange, onTextBlur }: Props) {
    const g = object.geometry;
    const p = object.properties;
    const box: CSSProperties = {
        position: 'absolute',
        left: g.x * scale,
        top: g.y * scale,
        width: g.width * scale,
        height: g.height * scale,
        transform: g.rotation ? `rotate(${g.rotation}deg)` : undefined,
        opacity: typeof p.opacity === 'number' ? p.opacity : undefined,
    };

    switch (object.type) {
        case 'text':
            return <TextObject object={object} scale={scale} style={box} editing={editing} onChange={onTextChange} onBlur={onTextBlur} />;
        case 'image':
        case 'signature':
        case 'initials':
            return object.assetId ? <img src={assetUrl(object.assetId)} alt="" draggable={false} style={{ ...box, objectFit: 'fill', userSelect: 'none' }} /> : null;
        case 'whiteout':
            return <div style={{ ...box, background: (p.color as string) ?? '#ffffff' }} />;
        case 'redaction':
            return <div style={{ ...box, background: 'repeating-linear-gradient(45deg,#111 0 6px,#333 6px 12px)', outline: '1px solid #dc2626' }} title="Redaction (applied permanently only by Redact)" />;
        case 'note':
            return (
                <div style={{ ...box, background: (p.color as string) ?? '#fef08a', border: '1px solid #ca8a04', fontSize: 8 * scale, padding: 3 * scale, color: '#422006', overflow: 'hidden', lineHeight: 1.25, whiteSpace: 'pre-wrap', fontFamily: FONT_STACKS.Helvetica }}>
                    {String(p.text ?? '')}
                </div>
            );
        case 'field': {
            const checkbox = p.fieldType === 'checkbox';
            return (
                <div
                    style={{
                        ...box,
                        border: '1px solid #6366f1',
                        background: 'rgb(99 102 241 / 0.06)',
                        color: p.value ? '#111827' : '#6366f1',
                        fontStyle: p.value ? 'normal' : 'italic',
                        fontSize: Math.min(11, Math.max(6, g.height * 0.55)) * scale,
                        padding: `0 ${3 * scale}px`,
                        display: 'flex',
                        alignItems: 'center',
                        fontFamily: FONT_STACKS.Helvetica,
                        overflow: 'hidden',
                        whiteSpace: 'nowrap',
                        ...(checkbox ? { width: Math.min(g.width, g.height) * scale, height: Math.min(g.width, g.height) * scale, justifyContent: 'center', padding: 0 } : {}),
                    }}
                >
                    {checkbox ? (p.value ? '✓' : '') : String(p.value || p.label || '')}
                </div>
            );
        }
        default:
            return <VectorObject object={object} scale={scale} />;
    }
});

function VectorObject({ object, scale }: { object: EditorObject; scale: number }) {
    const p = object.properties;
    const g = object.geometry;
    const stroke = (p.stroke as string) ?? (p.color as string) ?? '#111827';
    const width = ((p.strokeWidth as number) ?? 2) * scale;
    const s = (v: number) => v * scale;
    const rects = (p.rects as Array<{ x: number; y: number; width: number; height: number }> | undefined) ?? [g];

    let content: React.ReactNode = null;
    switch (object.type) {
        case 'highlight':
            content = rects.map((r, i) => (
                <rect key={i} x={s(r.x)} y={s(r.y)} width={s(r.width)} height={s(r.height)} fill={(p.color as string) ?? '#facc15'} opacity={(p.opacity as number) ?? 0.35} style={{ mixBlendMode: 'multiply' }} />
            ));
            break;
        case 'underline':
        case 'strike':
            content = rects.map((r, i) => {
                const y = object.type === 'strike' ? r.y + r.height / 2 : r.y + r.height * 0.92;
                return (
                    <line key={i} x1={s(r.x)} x2={s(r.x + r.width)} y1={s(y)} y2={s(y)} stroke={(p.color as string) ?? (object.type === 'strike' ? '#dc2626' : '#2563eb')} strokeWidth={Math.max(0.5, r.height * 0.08) * scale} />
                );
            });
            break;
        case 'ink':
            content = ((p.paths as Pt[][]) ?? []).map((path, i) => (
                <polyline
                    key={i}
                    points={path.map(([x, y]) => `${s(x)},${s(y)}`).join(' ')}
                    fill="none"
                    stroke={(p.color as string) ?? '#111827'}
                    strokeWidth={width}
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    opacity={(p.opacity as number) ?? 1}
                />
            ));
            break;
        case 'rect':
            content = <rect x={s(g.x)} y={s(g.y)} width={s(g.width)} height={s(g.height)} fill={(p.fill as string) ?? 'none'} stroke={p.stroke === null ? 'none' : stroke} strokeWidth={width} />;
            break;
        case 'ellipse':
            content = <ellipse cx={s(g.x + g.width / 2)} cy={s(g.y + g.height / 2)} rx={s(g.width / 2)} ry={s(g.height / 2)} fill={(p.fill as string) ?? 'none'} stroke={p.stroke === null ? 'none' : stroke} strokeWidth={width} />;
            break;
        case 'line':
        case 'arrow': {
            const [x1 = 0, y1 = 0, x2 = 0, y2 = 0] = (p.points as number[]) ?? [];
            const angle = Math.atan2(y2 - y1, x2 - x1);
            const len = Math.max(8, ((p.strokeWidth as number) ?? 2) * 4);
            const spread = (25 * Math.PI) / 180;
            content = (
                <>
                    <line x1={s(x1)} y1={s(y1)} x2={s(x2)} y2={s(y2)} stroke={stroke} strokeWidth={width} strokeLinecap="round" />
                    {object.type === 'arrow' && (
                        <polygon
                            fill={stroke}
                            points={[
                                [x2, y2],
                                [x2 - len * Math.cos(angle - spread), y2 - len * Math.sin(angle - spread)],
                                [x2 - len * Math.cos(angle + spread), y2 - len * Math.sin(angle + spread)],
                            ]
                                .map(([x, y]) => `${s(x!)},${s(y!)}`)
                                .join(' ')}
                        />
                    )}
                </>
            );
            break;
        }
    }

    const cx = s(g.x + g.width / 2);
    const cy = s(g.y + g.height / 2);
    return (
        <svg className="pointer-events-none absolute inset-0 h-full w-full overflow-visible" aria-hidden="true">
            <g transform={g.rotation ? `rotate(${g.rotation} ${cx} ${cy})` : undefined}>{content}</g>
        </svg>
    );
}

function TextObject({ object, scale, style, editing, onChange, onBlur }: { object: EditorObject; scale: number; style: CSSProperties; editing: boolean; onChange?: (text: string, height: number) => void; onBlur?: () => void }) {
    const p = object.properties;
    const ref = useRef<HTMLTextAreaElement>(null);
    const fontSize = ((p.fontSize as number) ?? 12) * scale;
    const textStyle: CSSProperties = {
        ...style,
        fontFamily: FONT_STACKS[(p.fontFamily as string) ?? 'Helvetica'] ?? FONT_STACKS.Helvetica,
        fontSize,
        fontWeight: p.bold ? 700 : 400,
        fontStyle: p.italic ? 'italic' : 'normal',
        textDecoration: p.underline ? 'underline' : 'none',
        textAlign: ((p.align as string) ?? 'left') as CSSProperties['textAlign'],
        color: (p.color as string) ?? '#000',
        background: (p.background as string) ?? 'transparent',
        lineHeight: String((p.lineHeight as number) ?? 1.2),
        letterSpacing: ((p.letterSpacing as number) ?? 0) * scale,
        whiteSpace: 'pre-wrap',
        overflowWrap: 'break-word',
        padding: 0,
        margin: 0,
        border: 0,
        overflow: 'hidden',
    };

    useEffect(() => {
        if (editing) {
            ref.current?.focus();
            const len = ref.current?.value.length ?? 0;
            ref.current?.setSelectionRange(len, len);
        }
    }, [editing]);

    if (editing) {
        return (
            <textarea
                ref={ref}
                aria-label="Text"
                value={String(p.text ?? '')}
                onChange={(e) => {
                    const el = e.currentTarget;
                    el.style.height = 'auto';
                    onChange?.(el.value, el.scrollHeight / scale);
                    el.style.height = '';
                }}
                onBlur={onBlur}
                onPointerDown={(e) => e.stopPropagation()}
                style={{ ...textStyle, resize: 'none', outline: '1px dashed var(--accent)', minHeight: fontSize * 1.2 }}
            />
        );
    }
    return <div style={textStyle}>{String(p.text ?? '')}</div>;
}
