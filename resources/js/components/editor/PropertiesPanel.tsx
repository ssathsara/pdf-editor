import { useRef, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { AlignCenter, AlignJustify, AlignLeft, AlignRight, ArrowDownToLine, ArrowUpToLine, Bold, Crop, Italic, Trash2, Underline } from 'lucide-react';
import { useEditorStore } from '@/stores/editorStore';
import type { EditorObject } from '@/types/editor';
import { transformObject } from '@/utils/editorGeometry';
import { IconButton, Button } from '@/components/ui/Button';
import { Input, Select, Textarea, Checkbox } from '@/components/ui/Input';

function Row({ label, children, compact = false }: { label: string; children: ReactNode; compact?: boolean }) {
    return (
        <label className={`grid ${compact ? 'grid-cols-[14px_1fr]' : 'grid-cols-[88px_1fr]'} items-center gap-2 text-[12.5px]`}>
            <span className="text-muted">{label}</span>
            {children}
        </label>
    );
}

function NumberInput({ value, onChange, min, max, step = 1 }: { value: number; onChange: (v: number) => void; min?: number; max?: number; step?: number }) {
    return (
        <Input
            type="number"
            className="h-8 text-[13px]"
            value={Number.isFinite(value) ? Math.round(value * 100) / 100 : 0}
            min={min}
            max={max}
            step={step}
            onChange={(e) => {
                const v = Number(e.target.value);
                if (Number.isFinite(v)) onChange(min !== undefined ? Math.max(min, max !== undefined ? Math.min(max, v) : v) : v);
            }}
        />
    );
}

function ColorInput({ value, onChange, allowNone = false }: { value: string | null | undefined; onChange: (v: string | null) => void; allowNone?: boolean }) {
    return (
        <div className="flex items-center gap-2">
            <input type="color" value={value ?? '#ffffff'} onChange={(e) => onChange(e.target.value)} className="h-8 w-10 cursor-pointer rounded border border-line bg-surface p-0.5" aria-label="Color" />
            {allowNone && (
                <button type="button" onClick={() => onChange(null)} className="text-[12px] text-muted underline-offset-2 hover:underline">
                    None
                </button>
            )}
        </div>
    );
}

/** Context-sensitive properties for the selected object (Font, Size, Color, Position …). */
export function PropertiesPanel({ onCropImage }: { onCropImage: (object: EditorObject) => void }) {
    const { t } = useTranslation();
    const selectedId = useEditorStore((s) => s.selectedId);
    const object = useEditorStore((s) => s.objects.find((o) => o.id === s.selectedId));
    const store = useEditorStore.getState;
    const beforeRef = useRef<EditorObject[] | null>(null);
    const tool = useEditorStore((s) => s.tool);
    const options = useEditorStore((s) => s.toolOptions);

    if (!object || !selectedId) {
        // No selection: show defaults for the active drawing tool.
        if (['pen', 'rect', 'ellipse', 'line', 'arrow', 'text', 'field'].includes(tool)) {
            return (
                <div className="space-y-3 p-4">
                    <h2 className="text-[12px] font-semibold uppercase tracking-wide text-subtle">{t('editor.tool_defaults')}</h2>
                    <Row label={t('editor.color')}>
                        <ColorInput value={options.color} onChange={(v) => store().setToolOption('color', v ?? '#1c1c1a')} />
                    </Row>
                    {tool === 'text' ? (
                        <Row label={t('editor.font_size')}>
                            <NumberInput value={options.fontSize} min={4} max={200} onChange={(v) => store().setToolOption('fontSize', v)} />
                        </Row>
                    ) : tool === 'field' ? (
                        <Row label={t('editor.field_type')}>
                            <Select className="h-8 text-[13px]" value={options.fieldType} onChange={(e) => store().setToolOption('fieldType', e.target.value)}>
                                {['text', 'date', 'checkbox', 'signature'].map((f) => (
                                    <option key={f} value={f}>
                                        {t(`editor.field_${f}`)}
                                    </option>
                                ))}
                            </Select>
                        </Row>
                    ) : (
                        <Row label={t('editor.stroke_width')}>
                            <NumberInput value={options.strokeWidth} min={0.5} max={40} step={0.5} onChange={(v) => store().setToolOption('strokeWidth', v)} />
                        </Row>
                    )}
                </div>
            );
        }
        return <p className="p-4 text-[13px] text-muted">{t('editor.nothing_selected')}</p>;
    }

    const p = object.properties;
    const g = object.geometry;

    // Continuous inputs (typing numbers, dragging color pickers) preview live and commit once on blur.
    const setProps = (patch: Record<string, unknown>) => {
        beforeRef.current ??= store().objects;
        const current = store().objects.find((o) => o.id === object.id);
        if (current) store().preview(object.id, { ...current, properties: { ...current.properties, ...patch } });
    };
    const setGeometry = (patch: Partial<EditorObject['geometry']>) => {
        beforeRef.current ??= store().objects;
        const current = store().objects.find((o) => o.id === object.id);
        if (current) store().preview(object.id, transformObject(current, { ...current.geometry, ...patch }));
    };
    const commit = () => {
        if (beforeRef.current) store().commit(beforeRef.current);
        beforeRef.current = null;
    };
    const toggle = (key: string) => store().update(object.id, (o) => ({ ...o, properties: { ...o.properties, [key]: !o.properties[key] } }));

    const isShape = ['rect', 'ellipse'].includes(object.type);
    const isLine = ['line', 'arrow', 'ink'].includes(object.type);
    const isImage = ['image', 'signature', 'initials'].includes(object.type);

    return (
        <div className="space-y-5 p-4" onBlur={commit}>
            <div className="flex items-center justify-between">
                <h2 className="text-[12px] font-semibold uppercase tracking-wide text-subtle">{t(`editor.type_${object.type}`)}</h2>
                <div className="flex gap-0.5">
                    <IconButton size="sm" label={t('editor.bring_front')} onClick={() => store().reorder(object.id, 'front')}>
                        <ArrowUpToLine className="size-4" />
                    </IconButton>
                    <IconButton size="sm" label={t('editor.send_back')} onClick={() => store().reorder(object.id, 'back')}>
                        <ArrowDownToLine className="size-4" />
                    </IconButton>
                    <IconButton size="sm" label={t('app.delete')} onClick={() => store().remove(object.id)} className="hover:text-danger">
                        <Trash2 className="size-4" />
                    </IconButton>
                </div>
            </div>

            {object.type === 'text' && (
                <section className="space-y-2.5">
                    <Row label={t('editor.font')}>
                        <Select className="h-8 text-[13px]" value={(p.fontFamily as string) ?? 'Helvetica'} onChange={(e) => store().update(object.id, (o) => ({ ...o, properties: { ...o.properties, fontFamily: e.target.value } }))}>
                            <option value="Helvetica">Helvetica</option>
                            <option value="Times">Times</option>
                            <option value="Courier">Courier</option>
                        </Select>
                    </Row>
                    <Row label={t('editor.font_size')}>
                        <NumberInput value={(p.fontSize as number) ?? 12} min={4} max={200} onChange={(v) => setProps({ fontSize: v })} />
                    </Row>
                    <div className="flex gap-1">
                        <IconButton size="sm" label={t('editor.bold')} active={!!p.bold} onClick={() => toggle('bold')}>
                            <Bold className="size-4" />
                        </IconButton>
                        <IconButton size="sm" label={t('editor.italic')} active={!!p.italic} onClick={() => toggle('italic')}>
                            <Italic className="size-4" />
                        </IconButton>
                        <IconButton size="sm" label={t('editor.underline')} active={!!p.underline} onClick={() => toggle('underline')}>
                            <Underline className="size-4" />
                        </IconButton>
                        <span className="mx-1 w-px bg-line" />
                        {(
                            [
                                ['left', AlignLeft],
                                ['center', AlignCenter],
                                ['right', AlignRight],
                                ['justify', AlignJustify],
                            ] as const
                        ).map(([align, Icon]) => (
                            <IconButton key={align} size="sm" label={t(`editor.align_${align}`)} active={(p.align ?? 'left') === align} onClick={() => store().update(object.id, (o) => ({ ...o, properties: { ...o.properties, align } }))}>
                                <Icon className="size-4" />
                            </IconButton>
                        ))}
                    </div>
                    <Row label={t('editor.color')}>
                        <ColorInput value={p.color as string} onChange={(v) => setProps({ color: v ?? '#000000' })} />
                    </Row>
                    <Row label={t('editor.background')}>
                        <ColorInput value={p.background as string | null} allowNone onChange={(v) => setProps({ background: v })} />
                    </Row>
                    <Row label={t('editor.line_height')}>
                        <NumberInput value={(p.lineHeight as number) ?? 1.2} min={0.8} max={3} step={0.05} onChange={(v) => setProps({ lineHeight: v })} />
                    </Row>
                    <Row label={t('editor.letter_spacing')}>
                        <NumberInput value={(p.letterSpacing as number) ?? 0} min={-5} max={20} step={0.1} onChange={(v) => setProps({ letterSpacing: v })} />
                    </Row>
                </section>
            )}

            {object.type === 'note' && (
                <Textarea aria-label={t('editor.note_text')} value={String(p.text ?? '')} onChange={(e) => setProps({ text: e.target.value })} className="text-[13px]" />
            )}

            {object.type === 'field' && (
                <section className="space-y-2.5">
                    <Row label={t('editor.field_label')}>
                        <Input className="h-8 text-[13px]" value={String(p.label ?? '')} onChange={(e) => setProps({ label: e.target.value })} />
                    </Row>
                    <Row label={t('editor.field_name')}>
                        <Input className="h-8 font-mono text-[12px]" value={String(p.name ?? '')} onChange={(e) => setProps({ name: e.target.value.replace(/[^\w-]/g, '_') })} />
                    </Row>
                    {p.fieldType !== 'checkbox' && p.fieldType !== 'signature' && (
                        <Row label={t('editor.field_value')}>
                            <Input className="h-8 text-[13px]" type={p.fieldType === 'date' ? 'date' : 'text'} value={String(p.value ?? '')} onChange={(e) => setProps({ value: e.target.value })} />
                        </Row>
                    )}
                    {p.fieldType === 'checkbox' && <Checkbox label={t('editor.checked')} checked={!!p.value} onChange={(e) => store().update(object.id, (o) => ({ ...o, properties: { ...o.properties, value: e.target.checked } }))} />}
                    <Checkbox label={t('editor.required')} checked={!!p.required} onChange={() => toggle('required')} />
                </section>
            )}

            {(isShape || isLine || object.type === 'highlight' || object.type === 'underline' || object.type === 'strike' || object.type === 'whiteout') && (
                <section className="space-y-2.5">
                    <Row label={object.type === 'whiteout' || object.type === 'highlight' ? t('editor.color') : t('editor.stroke')}>
                        <ColorInput
                            value={(p.stroke as string) ?? (p.color as string)}
                            onChange={(v) => setProps(isShape || object.type === 'line' || object.type === 'arrow' ? { stroke: v } : { color: v ?? '#111827' })}
                            allowNone={isShape}
                        />
                    </Row>
                    {isShape && (
                        <Row label={t('editor.fill')}>
                            <ColorInput value={p.fill as string | null} allowNone onChange={(v) => setProps({ fill: v })} />
                        </Row>
                    )}
                    {(isShape || isLine) && (
                        <Row label={t('editor.stroke_width')}>
                            <NumberInput value={(p.strokeWidth as number) ?? 2} min={0.5} max={40} step={0.5} onChange={(v) => setProps({ strokeWidth: v })} />
                        </Row>
                    )}
                </section>
            )}

            {isImage && (
                <Button size="sm" icon={<Crop className="size-4" />} onClick={() => onCropImage(object)}>
                    {t('editor.crop')}
                </Button>
            )}

            {!['highlight', 'underline', 'strike'].includes(object.type) && (
                <section className="space-y-2.5 border-t border-line pt-4">
                    <h3 className="text-[12px] font-semibold uppercase tracking-wide text-subtle">{t('editor.position')}</h3>
                    <div className="grid grid-cols-2 gap-2">
                        <Row compact label="X">
                            <NumberInput value={g.x} onChange={(v) => setGeometry({ x: v })} />
                        </Row>
                        <Row compact label="Y">
                            <NumberInput value={g.y} onChange={(v) => setGeometry({ y: v })} />
                        </Row>
                        {!isLine && (
                            <>
                                <Row compact label="W">
                                    <NumberInput value={g.width} min={1} onChange={(v) => setGeometry({ width: v })} />
                                </Row>
                                <Row compact label="H">
                                    <NumberInput value={g.height} min={1} onChange={(v) => setGeometry({ height: v })} />
                                </Row>
                            </>
                        )}
                    </div>
                    {!isLine && (
                        <Row label={t('editor.rotation')}>
                            <NumberInput value={g.rotation} min={-180} max={180} onChange={(v) => setGeometry({ rotation: v })} />
                        </Row>
                    )}
                    <Row label={t('editor.opacity')}>
                        <input
                            type="range"
                            min={0.05}
                            max={1}
                            step={0.05}
                            value={(p.opacity as number) ?? 1}
                            onChange={(e) => setProps({ opacity: Number(e.target.value) })}
                            onPointerUp={commit}
                            className="w-full accent-accent"
                            aria-label={t('editor.opacity')}
                        />
                    </Row>
                    <p className="text-[11px] text-subtle">{t('editor.units_hint')}</p>
                </section>
            )}
        </div>
    );
}
