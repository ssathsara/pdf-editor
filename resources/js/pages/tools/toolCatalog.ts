import type { LucideIcon } from 'lucide-react';
import { Combine, Crop, Droplets, EyeOff, FileArchive, FileImage, FileOutput, FileSpreadsheet, FileText, Images, Lock, Presentation, RotateCw, Scissors, SquareStack } from 'lucide-react';
import type { Capabilities, DocumentKind } from '@/types/api';
import type { ToolOperation } from '@/services/tools';

export interface ToolDefinition {
    slug: string;
    operation: ToolOperation;
    icon: LucideIcon;
    /** i18n keys: tools.{slug}_title / tools.{slug}_desc */
    input: { kind: DocumentKind | DocumentKind[]; multiple: boolean; min: number; orderable?: boolean };
    /** Fixed request fields (e.g. convert target). */
    preset?: Record<string, unknown>;
    /** Returns a reason when this server cannot run the tool. */
    unavailable?: (caps: Capabilities) => string | null;
    /** Redaction runs inside the editor so areas can be marked visually. */
    opensEditor?: boolean;
}

const needs = (flag: boolean | undefined, reason: string) => (flag ? null : reason);

export const TOOLS: ToolDefinition[] = [
    { slug: 'merge', operation: 'merge', icon: Combine, input: { kind: 'pdf', multiple: true, min: 2, orderable: true } },
    { slug: 'split', operation: 'split', icon: Scissors, input: { kind: 'pdf', multiple: false, min: 1 } },
    { slug: 'extract', operation: 'extract', icon: SquareStack, input: { kind: 'pdf', multiple: false, min: 1 } },
    { slug: 'rotate', operation: 'rotate', icon: RotateCw, input: { kind: 'pdf', multiple: false, min: 1 } },
    { slug: 'crop', operation: 'crop', icon: Crop, input: { kind: 'pdf', multiple: false, min: 1 } },
    {
        slug: 'compress',
        operation: 'compress',
        icon: FileArchive,
        input: { kind: 'pdf', multiple: false, min: 1 },
        unavailable: (c) => needs(c.pdf.compress_lossy || c.pdf.compress_lossless, 'Requires Ghostscript or qpdf on the server.'),
    },
    { slug: 'watermark', operation: 'watermark', icon: Droplets, input: { kind: 'pdf', multiple: false, min: 1 } },
    {
        slug: 'protect',
        operation: 'protect',
        icon: Lock,
        input: { kind: 'pdf', multiple: false, min: 1 },
        unavailable: (c) => needs(c.pdf.protect, 'Requires qpdf on the server.'),
    },
    { slug: 'redact', operation: 'redact', icon: EyeOff, input: { kind: 'pdf', multiple: false, min: 1 }, opensEditor: true },
    { slug: 'images-to-pdf', operation: 'images_to_pdf', icon: Images, input: { kind: 'image', multiple: true, min: 1, orderable: true } },
    {
        slug: 'pdf-to-word',
        operation: 'convert',
        icon: FileText,
        preset: { to: 'docx' },
        input: { kind: 'pdf', multiple: false, min: 1 },
        unavailable: (c) => needs(c.conversion.pdf_to_office, 'Requires LibreOffice on the server.'),
    },
    {
        slug: 'pdf-to-excel',
        operation: 'convert',
        icon: FileSpreadsheet,
        preset: { to: 'xlsx' },
        input: { kind: 'pdf', multiple: false, min: 1 },
        // Honest: table extraction needs a dedicated provider (integration point exists, provider pending).
        unavailable: () => 'Needs a table-extraction provider (integration pending).',
    },
    {
        slug: 'pdf-to-powerpoint',
        operation: 'convert',
        icon: Presentation,
        preset: { to: 'pptx' },
        input: { kind: 'pdf', multiple: false, min: 1 },
        unavailable: (c) => needs(c.conversion.pdf_to_office, 'Requires LibreOffice on the server.'),
    },
    {
        slug: 'pdf-to-images',
        operation: 'convert',
        icon: FileImage,
        preset: { to: 'png' },
        input: { kind: 'pdf', multiple: false, min: 1 },
        unavailable: (c) => needs(c.conversion.pdf_to_images, 'Requires Ghostscript or poppler-utils on the server.'),
    },
    {
        slug: 'office-to-pdf',
        operation: 'convert',
        icon: FileOutput,
        preset: { to: 'pdf' },
        input: { kind: ['docx', 'xlsx', 'pptx'], multiple: false, min: 1 },
        unavailable: (c) => needs(c.conversion.office_to_pdf, 'Requires LibreOffice on the server.'),
    },
];
