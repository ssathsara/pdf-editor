import { useEffect, useState, type ReactNode } from 'react';
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, CheckCircle2, Download, ExternalLink, Play } from 'lucide-react';
import { TOOLS } from './toolCatalog';
import { DocumentPicker } from '@/components/documents/DocumentPicker';
import { Button } from '@/components/ui/Button';
import { Checkbox, Field, Input, Select } from '@/components/ui/Input';
import { ProgressBar } from '@/components/ui/Feedback';
import { useCapabilities } from '@/hooks/useCapabilities';
import { toolsApi, type ToolJob } from '@/services/tools';
import { documentsApi } from '@/services/documents';
import { waitForJob } from '@/services/editor';
import { ApiError } from '@/services/api';
import { formatBytes } from '@/utils/format';
import type { DocumentItem } from '@/types/api';

type Options = Record<string, unknown>;

function Radio({ name, value, current, onChange, label, hint }: { name: string; value: string; current: unknown; onChange: (v: string) => void; label: string; hint?: string }) {
    return (
        <label className="flex cursor-pointer items-start gap-2 rounded-md border border-line p-3 has-checked:border-accent has-checked:bg-accent-soft">
            <input type="radio" name={name} value={value} checked={current === value} onChange={() => onChange(value)} className="mt-0.5 accent-accent" />
            <span>
                <span className="block text-[13px] font-medium">{label}</span>
                {hint && <span className="block text-[12px] text-muted">{hint}</span>}
            </span>
        </label>
    );
}

/** Per-tool option forms. Everything here maps 1:1 to ToolController rules. */
function ToolOptions({ slug, options, set, doc }: { slug: string; options: Options; set: (patch: Options) => void; doc: DocumentItem | undefined }) {
    const { t } = useTranslation();
    const pages = (
        <Field label={t('tools.pages')} hint={t('tools.pages_hint')}>
            {(p) => <Input {...p} value={String(options.pages ?? 'all')} onChange={(e) => set({ pages: e.target.value })} placeholder="all, 1-3, 5, odd" />}
        </Field>
    );

    switch (slug) {
        case 'merge':
        case 'images-to-pdf':
            return <Field label={t('tools.output_title')}>{(p) => <Input {...p} value={String(options.title ?? '')} onChange={(e) => set({ title: e.target.value })} maxLength={200} />}</Field>;
        case 'split':
            return (
                <div className="space-y-3">
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Radio name="mode" value="every_page" current={options.mode} onChange={(v) => set({ mode: v })} label={t('tools.split_every')} hint={doc?.page_count ? t('tools.split_every_hint', { count: doc.page_count }) : undefined} />
                        <Radio name="mode" value="ranges" current={options.mode} onChange={(v) => set({ mode: v })} label={t('tools.split_ranges')} hint={t('tools.split_ranges_hint')} />
                    </div>
                    {options.mode === 'ranges' && <Field label={t('tools.ranges')}>{(p) => <Input {...p} value={String(options.ranges ?? '')} onChange={(e) => set({ ranges: e.target.value })} placeholder="1-3, 4-6, 7-" />}</Field>}
                </div>
            );
        case 'extract':
            return (
                <Field label={t('tools.pages')} hint={t('tools.pages_hint')}>
                    {(p) => <Input {...p} value={String(options.pages ?? '')} onChange={(e) => set({ pages: e.target.value })} placeholder="1, 3-5" />}
                </Field>
            );
        case 'rotate':
            return (
                <div className="space-y-3">
                    {pages}
                    <div className="grid gap-2 sm:grid-cols-3">
                        {[90, 180, 270].map((a) => (
                            <Radio key={a} name="angle" value={String(a)} current={String(options.angle)} onChange={(v) => set({ angle: Number(v) })} label={t(`tools.angle_${a}`)} />
                        ))}
                    </div>
                </div>
            );
        case 'crop': {
            const mm = (v: unknown) => Number(v ?? 0);
            return (
                <div className="space-y-3">
                    {pages}
                    <p className="text-[12.5px] text-muted">{t('tools.crop_hint')}</p>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {(['top', 'right', 'bottom', 'left'] as const).map((side) => (
                            <Field key={side} label={`${t(`tools.margin_${side}`)} (mm)`}>
                                {(p) => <Input {...p} type="number" min={0} max={200} value={mm(options[`margin_${side}`])} onChange={(e) => set({ [`margin_${side}`]: Number(e.target.value) })} />}
                            </Field>
                        ))}
                    </div>
                </div>
            );
        }
        case 'compress':
            return (
                <div className="grid gap-2 sm:grid-cols-2">
                    {(['maximum', 'recommended', 'high_quality', 'lossless'] as const).map((level) => (
                        <Radio key={level} name="level" value={level} current={options.level} onChange={(v) => set({ level: v })} label={t(`tools.level_${level}`)} hint={t(`tools.level_${level}_hint`)} />
                    ))}
                </div>
            );
        case 'watermark':
            return (
                <div className="space-y-3">
                    <Field label={t('tools.watermark_text')} hint={t('tools.watermark_vars')}>
                        {(p) => <Input {...p} value={String(options.text ?? '')} onChange={(e) => set({ text: e.target.value })} maxLength={120} />}
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field label={t('tools.position')}>
                            {(p) => (
                                <Select {...p} value={String(options.position)} onChange={(e) => set({ position: e.target.value })}>
                                    {['center', 'top', 'bottom', 'top-left', 'top-right', 'bottom-left', 'bottom-right'].map((pos) => (
                                        <option key={pos} value={pos}>
                                            {t(`tools.pos_${pos.replace('-', '_')}`)}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                        <Field label={t('editor.rotation')}>{(p) => <Input {...p} type="number" min={-180} max={180} value={Number(options.rotation)} onChange={(e) => set({ rotation: Number(e.target.value) })} />}</Field>
                        <Field label={t('editor.font_size')}>{(p) => <Input {...p} type="number" min={8} max={200} value={Number(options.font_size)} onChange={(e) => set({ font_size: Number(e.target.value) })} />}</Field>
                        <Field label={t('editor.color')}>{(p) => <Input {...p} type="color" value={String(options.color)} onChange={(e) => set({ color: e.target.value })} className="w-20 p-1" />}</Field>
                        <Field label={`${t('editor.opacity')} (${Math.round(Number(options.opacity) * 100)}%)`}>
                            {(p) => <input {...p} type="range" min={0.05} max={1} step={0.05} value={Number(options.opacity)} onChange={(e) => set({ opacity: Number(e.target.value) })} className="w-full accent-accent" />}
                        </Field>
                    </div>
                    {pages}
                </div>
            );
        case 'protect': {
            const perms = (options.permissions as Record<string, boolean>) ?? {};
            return (
                <div className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={t('tools.open_password')} hint={t('tools.open_password_hint')}>
                            {(p) => <Input {...p} type="password" autoComplete="new-password" value={String(options.user_password ?? '')} onChange={(e) => set({ user_password: e.target.value })} />}
                        </Field>
                        <Field label={t('tools.owner_password')} hint={t('tools.owner_password_hint')}>
                            {(p) => <Input {...p} type="password" autoComplete="new-password" value={String(options.owner_password ?? '')} onChange={(e) => set({ owner_password: e.target.value })} />}
                        </Field>
                    </div>
                    <fieldset className="flex flex-wrap gap-4">
                        <legend className="mb-1 text-[13px] font-medium">{t('tools.allow')}</legend>
                        {(['print', 'copy', 'modify', 'extract'] as const).map((k) => (
                            <Checkbox key={k} label={t(`tools.perm_${k}`)} checked={perms[k] ?? true} onChange={(e) => set({ permissions: { ...perms, [k]: e.target.checked } })} />
                        ))}
                    </fieldset>
                </div>
            );
        }
        case 'pdf-to-images':
            return (
                <div className="grid gap-3 sm:grid-cols-3">
                    <Field label={t('tools.format')}>
                        {(p) => (
                            <Select {...p} value={String(options.to)} onChange={(e) => set({ to: e.target.value })}>
                                <option value="png">PNG</option>
                                <option value="jpg">JPG</option>
                            </Select>
                        )}
                    </Field>
                    <Field label={t('tools.resolution')}>
                        {(p) => (
                            <Select {...p} value={String(options.dpi ?? 150)} onChange={(e) => set({ dpi: Number(e.target.value) })}>
                                <option value="72">72 dpi</option>
                                <option value="150">150 dpi</option>
                                <option value="300">300 dpi</option>
                            </Select>
                        )}
                    </Field>
                    {pages}
                </div>
            );
        default:
            return null;
    }
}

const HAS_OPTIONS = new Set(['merge', 'images-to-pdf', 'split', 'extract', 'rotate', 'crop', 'compress', 'watermark', 'protect', 'pdf-to-images']);

const DEFAULTS: Record<string, Options> = {
    split: { mode: 'every_page' },
    rotate: { angle: 90, pages: 'all' },
    crop: { pages: 'all', margin_top: 10, margin_right: 10, margin_bottom: 10, margin_left: 10 },
    compress: { level: 'recommended' },
    watermark: { text: 'CONFIDENTIAL', position: 'center', rotation: -45, font_size: 56, color: '#dc2626', opacity: 0.2, pages: 'all' },
    protect: { permissions: { print: true, copy: false, modify: false, extract: false } },
    'pdf-to-images': { to: 'png', dpi: 150, pages: 'all' },
};

function Result({ job, onReset }: { job: ToolJob; onReset: () => void }) {
    const { t } = useTranslation();
    const ids = job.output?.document_ids ?? [];
    const exportFile = job.output?.export;
    return (
        <div role="status" className="rounded-lg border border-success/30 bg-success-soft/50 p-5">
            <p className="flex items-center gap-2 text-[14px] font-semibold text-success">
                <CheckCircle2 className="size-5" aria-hidden="true" /> {t('tools.done')}
            </p>
            {job.output?.message && <p className="mt-1 text-[13px]">{job.output.message}</p>}
            {job.output?.size_before !== undefined && job.output.size_after !== undefined && job.output.size_after < job.output.size_before && (
                <p className="mt-1 text-[13px]">
                    {t('tools.size_change', {
                        before: formatBytes(job.output.size_before),
                        after: formatBytes(job.output.size_after),
                        percent: Math.round((1 - job.output.size_after / job.output.size_before) * 100),
                    })}
                </p>
            )}
            <div className="mt-4 flex flex-wrap gap-2">
                {exportFile && (
                    <a href={exportFile.url}>
                        <Button variant="primary" icon={<Download className="size-4" />} tabIndex={-1}>
                            {t('documents.download')} {exportFile.filename} ({formatBytes(exportFile.size_bytes)})
                        </Button>
                    </a>
                )}
                {ids.slice(0, 5).map((id, i) => (
                    <Link key={id} to={`/app/documents/${id}`}>
                        <Button variant={i === 0 && !exportFile ? 'primary' : 'secondary'} icon={<ExternalLink className="size-4" />} tabIndex={-1}>
                            {ids.length > 1 ? `${t('documents.open')} #${i + 1}` : t('documents.open')}
                        </Button>
                    </Link>
                ))}
                {ids.length > 5 && (
                    <Link to="/app/documents">
                        <Button tabIndex={-1}>{t('tools.all_outputs', { count: ids.length })}</Button>
                    </Link>
                )}
                <Button variant="ghost" onClick={onReset}>
                    {t('tools.run_again')}
                </Button>
            </div>
        </div>
    );
}

export function ToolPage() {
    const { t } = useTranslation();
    const { slug } = useParams<{ slug: string }>();
    const navigate = useNavigate();
    const client = useQueryClient();
    const { data: caps } = useCapabilities();
    const tool = TOOLS.find((x) => x.slug === slug);
    const [docs, setDocs] = useState<DocumentItem[]>([]);
    const [options, setOptions] = useState<Options>(() => ({ ...(DEFAULTS[slug ?? ''] ?? {}), ...(tool?.preset ?? {}) }));
    const [running, setRunning] = useState<{ progress: number } | null>(null);
    const [result, setResult] = useState<ToolJob | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (tool) document.title = `${t(`tools.${tool.slug}_title`)} · DocSpace`;
    }, [tool, t]);

    if (!tool) return <Navigate to="/app/tools" replace />;
    const reason = caps ? (tool.unavailable?.(caps) ?? null) : null;

    const buildBody = async (): Promise<Record<string, unknown>> => {
        const { margin_top, margin_right, margin_bottom, margin_left, ...rest } = options;
        const body: Record<string, unknown> = { ...rest };
        if (tool.input.multiple) body.document_ids = docs.map((d) => d.id);
        else body.document_id = docs[0]!.id;
        if (tool.slug === 'crop') {
            // Margins (mm) → crop box in points, using the document's actual first-page size.
            const mm = 72 / 25.4;
            const first = (await documentsApi.pages(docs[0]!.id))[0];
            const w = first?.width ?? 595.28;
            const h = first?.height ?? 841.89;
            const [top, right, bottom, left] = [margin_top, margin_right, margin_bottom, margin_left].map((v) => Number(v ?? 0) * mm) as [number, number, number, number];
            body.box = { x: left, y: top, width: w - left - right, height: h - top - bottom };
        }
        if (tool.slug === 'protect' && !body.user_password) delete body.user_password;
        return body;
    };

    const run = async () => {
        if (tool.opensEditor) {
            navigate(`/app/documents/${docs[0]!.id}/edit?panel=redact`);
            return;
        }
        setError(null);
        setResult(null);
        setRunning({ progress: 0 });
        try {
            const job = await toolsApi.run(tool.operation, await buildBody());
            const done = await waitForJob(job.id, (j) => setRunning({ progress: j.progress }));
            setResult(done as ToolJob);
            void client.invalidateQueries({ queryKey: ['documents'] });
            void client.invalidateQueries({ queryKey: ['document'] });
        } catch (e) {
            if (e instanceof ApiError) {
                const first = Object.values(e.errors).flat()[0];
                setError(typeof first === 'string' ? `${e.message} ${first}` : e.message);
            } else setError(e instanceof Error ? e.message : t('app.unknown_error'));
        } finally {
            setRunning(null);
        }
    };

    const canRun = !reason && docs.length >= tool.input.min && !running;
    const Icon = tool.icon;

    return (
        <div className="mx-auto max-w-5xl px-4 py-6 sm:px-8">
            <Link to="/app/tools" className="mb-3 inline-flex items-center gap-1 text-[13px] text-muted hover:text-ink">
                <ArrowLeft className="size-3.5" aria-hidden="true" /> {t('nav.pdf_tools')}
            </Link>
            <div className="mb-6 flex items-center gap-3">
                <span className="flex size-10 items-center justify-center rounded-lg bg-accent-soft text-accent">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{t(`tools.${tool.slug}_title`)}</h1>
                    <p className="text-sm text-muted">{reason ?? t(`tools.${tool.slug}_desc`)}</p>
                </div>
            </div>

            <div className="space-y-6">
                <Step n={1} title={tool.input.multiple ? t('tools.step_choose_many') : t('tools.step_choose_one')}>
                    <DocumentPicker kind={tool.input.kind} multiple={tool.input.multiple} selected={docs} onChange={setDocs} orderable={tool.input.orderable} />
                </Step>

                {HAS_OPTIONS.has(tool.slug) && (
                    <Step n={2} title={t('tools.step_options')}>
                        <ToolOptions slug={tool.slug} options={options} set={(p) => setOptions((o) => ({ ...o, ...p }))} doc={docs[0]} />
                    </Step>
                )}

                {error && (
                    <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                        {error}
                    </p>
                )}
                {running && (
                    <div className="space-y-2" role="status">
                        <p className="text-[13px] text-muted">{t('tools.working')}</p>
                        <ProgressBar value={running.progress} label={t('tools.working')} />
                    </div>
                )}
                {result ? (
                    <Result
                        job={result}
                        onReset={() => {
                            setResult(null);
                            setDocs([]);
                        }}
                    />
                ) : (
                    <Button variant="primary" size="lg" icon={<Play className="size-4" />} disabled={!canRun} loading={!!running} onClick={() => void run()}>
                        {tool.opensEditor ? t('tools.open_redaction') : t(`tools.${tool.slug}_title`)}
                    </Button>
                )}
            </div>
        </div>
    );
}

function Step({ n, title, children }: { n: number; title: string; children: ReactNode }) {
    return (
        <section aria-labelledby={`step-${n}`}>
            <h2 id={`step-${n}`} className="mb-3 flex items-center gap-2 text-[14px] font-semibold">
                <span className="flex size-6 items-center justify-center rounded-full bg-surface-3 text-[12px]">{n}</span>
                {title}
            </h2>
            {children}
        </section>
    );
}
