import { useTranslation } from 'react-i18next';
import {
    ArrowUpRight,
    Circle,
    Eraser,
    EyeOff,
    FormInput,
    Highlighter,
    Image as ImageIcon,
    Minus,
    MousePointer2,
    PenTool,
    Signature,
    Square,
    SquareDashed,
    StickyNote,
    Strikethrough,
    Type,
    Underline,
    Brush,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEditorStore } from '@/stores/editorStore';
import type { Tool } from '@/types/editor';
import { cn } from '@/utils/cn';

export const TOOL_GROUPS: Array<{ labelKey: string; tools: Array<{ tool: Tool; icon: LucideIcon; labelKey: string; shortcut?: string }> }> = [
    {
        labelKey: 'editor.group_basic',
        tools: [
            { tool: 'select', icon: MousePointer2, labelKey: 'editor.tool_select', shortcut: 'V' },
            { tool: 'text', icon: Type, labelKey: 'editor.tool_text', shortcut: 'T' },
            { tool: 'image', icon: ImageIcon, labelKey: 'editor.tool_image' },
            { tool: 'signature', icon: Signature, labelKey: 'editor.tool_signature' },
            { tool: 'field', icon: FormInput, labelKey: 'editor.tool_field' },
            { tool: 'note', icon: StickyNote, labelKey: 'editor.tool_note' },
        ],
    },
    {
        labelKey: 'editor.group_markup',
        tools: [
            { tool: 'highlight', icon: Highlighter, labelKey: 'editor.tool_highlight' },
            { tool: 'underline', icon: Underline, labelKey: 'editor.tool_underline' },
            { tool: 'strike', icon: Strikethrough, labelKey: 'editor.tool_strike' },
            { tool: 'redact', icon: EyeOff, labelKey: 'editor.tool_redact' },
        ],
    },
    {
        labelKey: 'editor.group_draw',
        tools: [
            { tool: 'pen', icon: PenTool, labelKey: 'editor.tool_pen', shortcut: 'P' },
            { tool: 'marker', icon: Brush, labelKey: 'editor.tool_marker' },
            { tool: 'eraser', icon: Eraser, labelKey: 'editor.tool_eraser', shortcut: 'E' },
            { tool: 'rect', icon: Square, labelKey: 'editor.tool_rect' },
            { tool: 'ellipse', icon: Circle, labelKey: 'editor.tool_ellipse' },
            { tool: 'line', icon: Minus, labelKey: 'editor.tool_line' },
            { tool: 'arrow', icon: ArrowUpRight, labelKey: 'editor.tool_arrow' },
            { tool: 'whiteout', icon: SquareDashed, labelKey: 'editor.tool_whiteout' },
        ],
    },
];

/** Vertical tool rail (desktop) / horizontal strip (mobile). */
export function ToolPanel({ onPickImage, onPickSignature, disabled }: { onPickImage: () => void; onPickSignature: () => void; disabled: boolean }) {
    const { t } = useTranslation();
    const tool = useEditorStore((s) => s.tool);
    const setTool = useEditorStore((s) => s.setTool);

    return (
        <div role="toolbar" aria-label={t('editor.tools')} aria-orientation="vertical" className="flex gap-1 overflow-x-auto p-1.5 md:flex-col md:overflow-visible">
            {TOOL_GROUPS.map((group, gi) => (
                <div key={group.labelKey} className={cn('flex gap-1 md:flex-col', gi > 0 && 'border-line md:border-t md:pt-1.5 border-l pl-1.5 md:border-l-0 md:pl-0')} role="group" aria-label={t(group.labelKey)}>
                    {group.tools.map(({ tool: value, icon: Icon, labelKey, shortcut }) => {
                        const label = `${t(labelKey)}${shortcut ? ` (${shortcut})` : ''}`;
                        return (
                            <button
                                key={value}
                                type="button"
                                disabled={disabled && value !== 'select'}
                                aria-label={label}
                                title={label}
                                aria-pressed={tool === value}
                                onClick={() => {
                                    if (value === 'image') onPickImage();
                                    else if (value === 'signature') onPickSignature();
                                    else setTool(value);
                                }}
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-md text-muted transition-colors hover:bg-surface-2 hover:text-ink disabled:opacity-40',
                                    tool === value && 'bg-accent-soft text-accent hover:bg-accent-soft hover:text-accent',
                                )}
                            >
                                <Icon className="size-4.5" aria-hidden="true" />
                            </button>
                        );
                    })}
                </div>
            ))}
            <span className="sr-only" aria-live="polite">
                {t('editor.active_tool', { tool: t(`editor.tool_${tool}`) })}
            </span>
        </div>
    );
}
