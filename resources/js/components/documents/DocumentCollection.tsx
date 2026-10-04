import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, MoreHorizontal, ScanText, Star } from 'lucide-react';
import type { DocumentItem } from '@/types/api';
import { FileIcon } from './FileIcon';
import { Menu, type MenuEntry } from '@/components/ui/Menu';
import { Badge, Spinner } from '@/components/ui/Feedback';
import { IconButton } from '@/components/ui/Button';
import { formatBytes, formatRelative } from '@/utils/format';
import { useCapabilities } from '@/hooks/useCapabilities';
import { cn } from '@/utils/cn';

interface CollectionProps {
    documents: DocumentItem[];
    itemsFor: (doc: DocumentItem) => MenuEntry[];
    showOwner?: boolean;
}

function StatusBadge({ doc }: { doc: DocumentItem }) {
    const { t } = useTranslation();
    if (doc.status === 'processing')
        return (
            <Badge tone="accent">
                <Spinner className="size-3" /> {t('documents.processing')}
            </Badge>
        );
    if (doc.status === 'failed')
        return (
            <Badge tone="danger">
                <AlertTriangle className="size-3" aria-hidden="true" /> {t('documents.failed')}
            </Badge>
        );
    if (doc.needs_ocr)
        return (
            <Badge tone="warning">
                <ScanText className="size-3" aria-hidden="true" /> {t('documents.needs_ocr')}
            </Badge>
        );
    return null;
}

function RowMenu({ doc, itemsFor }: { doc: DocumentItem; itemsFor: CollectionProps['itemsFor'] }) {
    const { t } = useTranslation();
    return (
        <Menu
            items={itemsFor(doc)}
            trigger={(props) => (
                <IconButton {...props} label={`${t('app.more')}: ${doc.title}`} size="sm">
                    <MoreHorizontal className="size-4" />
                </IconButton>
            )}
        />
    );
}

function Thumbnail({ doc }: { doc: DocumentItem }) {
    const { data: capabilities } = useCapabilities();
    const thumb =
        capabilities?.pdf.server_rasterize && doc.kind === 'pdf' && doc.status === 'ready' && doc.current_version
            ? `/api/v1/documents/${doc.id}/pages/1/thumbnail?version=${doc.current_version.id}`
            : null;
    return (
        <div className="relative flex aspect-4/3 items-center justify-center overflow-hidden rounded-t-lg bg-surface-2">
            {thumb ? (
                <img
                    src={thumb}
                    alt=""
                    loading="lazy"
                    className="h-full w-full object-cover object-top"
                    onError={(e) => {
                        // No server rasterizer on this deployment: fall back to the file-type glyph.
                        e.currentTarget.style.display = 'none';
                        e.currentTarget.nextElementSibling?.classList.remove('hidden');
                    }}
                />
            ) : null}
            <FileIcon kind={doc.kind} className={cn('h-14 w-11', thumb && 'hidden')} />
        </div>
    );
}

export function DocumentGrid({ documents, itemsFor, showOwner }: CollectionProps) {
    const { t } = useTranslation();
    return (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-3">
            {documents.map((doc) => (
                <li key={doc.id} className="group relative rounded-lg border border-line bg-surface shadow-card transition-shadow hover:shadow-pop">
                    <Link to={doc.deleted_at ? '#' : `/app/documents/${doc.id}`} className="block rounded-lg" aria-disabled={!!doc.deleted_at}>
                        <Thumbnail doc={doc} />
                        <div className="space-y-1 px-3 py-2.5">
                            <p className="truncate pr-6 text-[13px] font-medium" title={doc.title}>
                                {doc.title}
                            </p>
                            <p className="truncate text-[11.5px] text-muted">
                                {showOwner && doc.owner ? `${doc.owner.name} · ` : ''}
                                {formatRelative(doc.updated_at)}
                                {doc.page_count ? ` · ${t('documents.pages', { count: doc.page_count })}` : ''}
                            </p>
                            <StatusBadge doc={doc} />
                        </div>
                    </Link>
                    {doc.is_favorite && <Star className="absolute left-2 top-2 size-4 fill-yellow-400 text-yellow-500" aria-label={t('nav.favorites')} />}
                    <div className="absolute bottom-2 right-1.5 opacity-100 sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100">
                        <RowMenu doc={doc} itemsFor={itemsFor} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function DocumentList({ documents, itemsFor, showOwner }: CollectionProps) {
    const { t } = useTranslation();
    return (
        <div className="overflow-hidden rounded-lg border border-line bg-surface">
            <table className="w-full text-left text-[13px]">
                <thead className="border-b border-line bg-surface-2/60 text-[12px] text-muted">
                    <tr>
                        <th scope="col" className="px-4 py-2 font-medium">
                            {t('documents.name')}
                        </th>
                        {showOwner && (
                            <th scope="col" className="hidden px-4 py-2 font-medium md:table-cell">
                                {t('documents.owner')}
                            </th>
                        )}
                        <th scope="col" className="hidden px-4 py-2 font-medium sm:table-cell">
                            {t('documents.modified')}
                        </th>
                        <th scope="col" className="hidden px-4 py-2 text-right font-medium md:table-cell">
                            {t('documents.size')}
                        </th>
                        <th scope="col" className="w-12 px-2 py-2">
                            <span className="sr-only">{t('app.more')}</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {documents.map((doc) => (
                        <tr key={doc.id} className="hover:bg-surface-2/60">
                            <td className="px-4 py-2">
                                <div className="flex min-w-0 items-center gap-3">
                                    <FileIcon kind={doc.kind} className="h-7 w-6" />
                                    <div className="min-w-0">
                                        {doc.deleted_at ? (
                                            <span className="block truncate font-medium">{doc.title}</span>
                                        ) : (
                                            <Link to={`/app/documents/${doc.id}`} className="block truncate font-medium hover:underline">
                                                {doc.title}
                                            </Link>
                                        )}
                                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                            {doc.is_favorite && <Star className="size-3 fill-yellow-400 text-yellow-500" aria-label={t('nav.favorites')} />}
                                            {doc.tags?.map((tag) => (
                                                <Badge key={tag.id}>{tag.name}</Badge>
                                            ))}
                                            <StatusBadge doc={doc} />
                                        </div>
                                    </div>
                                </div>
                            </td>
                            {showOwner && <td className="hidden truncate px-4 py-2 text-muted md:table-cell">{doc.owner?.name}</td>}
                            <td className="hidden whitespace-nowrap px-4 py-2 text-muted sm:table-cell">{formatRelative(doc.updated_at)}</td>
                            <td className="hidden whitespace-nowrap px-4 py-2 text-right text-muted md:table-cell">{formatBytes(doc.size_bytes)}</td>
                            <td className="px-2 py-2 text-right">
                                <RowMenu doc={doc} itemsFor={itemsFor} />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
