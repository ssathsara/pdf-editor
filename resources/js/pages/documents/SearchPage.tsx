import { useEffect } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { MoreHorizontal, SearchX } from 'lucide-react';
import { documentsApi } from '@/services/documents';
import { FileIcon } from '@/components/documents/FileIcon';
import { useDocumentActions } from '@/components/documents/useDocumentActions';
import { EmptyState, ErrorState, Skeleton, Badge } from '@/components/ui/Feedback';
import { Menu } from '@/components/ui/Menu';
import { IconButton } from '@/components/ui/Button';
import { formatRelative } from '@/utils/format';

export function SearchPage() {
    const { t } = useTranslation();
    const [params] = useSearchParams();
    const q = params.get('q') ?? '';
    const { itemsFor, dialogs } = useDocumentActions();
    const results = useQuery({
        queryKey: ['documents', 'search', q],
        queryFn: ({ signal }) => documentsApi.search(q, signal),
        enabled: q.length >= 2,
    });

    useEffect(() => {
        document.title = `${t('documents.results_for', { q })} · DocSpace`;
    }, [q, t]);

    return (
        <div className="mx-auto max-w-4xl px-4 py-6 sm:px-8">
            <h1 className="mb-5 text-xl font-semibold tracking-tight">{t('documents.results_for', { q })}</h1>
            {results.isError ? (
                <ErrorState message={results.error.message} onRetry={() => void results.refetch()} />
            ) : results.isLoading ? (
                <div className="space-y-2">
                    {Array.from({ length: 5 }).map((_, i) => (
                        <Skeleton key={i} className="h-16" />
                    ))}
                </div>
            ) : !results.data?.length ? (
                <EmptyState icon={<SearchX className="size-6" />} title={t('documents.empty_search', { q })} />
            ) : (
                <ul className="divide-y divide-line rounded-lg border border-line bg-surface">
                    {results.data.map(({ document: doc, match }) => (
                        <li key={doc.id} className="flex items-start gap-3 px-4 py-3">
                            <FileIcon kind={doc.kind} className="mt-0.5 h-8 w-7" />
                            <div className="min-w-0 flex-1">
                                <Link to={`/app/documents/${doc.id}${match?.pages[0] ? `?page=${match.pages[0]}&find=${encodeURIComponent(q)}` : ''}`} className="font-medium hover:underline">
                                    {doc.title}
                                </Link>
                                {match?.snippet && <p className="mt-1 line-clamp-2 text-[13px] text-muted">{match.snippet}</p>}
                                <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[12px] text-subtle">
                                    {doc.owner && <span>{doc.owner.name}</span>}
                                    <span>{formatRelative(doc.updated_at)}</span>
                                    {doc.folder && <span>· {doc.folder.name}</span>}
                                    {match?.pages.length ? <Badge tone="accent">{t('documents.match_pages', { pages: match.pages.slice(0, 5).join(', ') })}</Badge> : null}
                                    {doc.tags?.map((tag) => (
                                        <Badge key={tag.id}>{tag.name}</Badge>
                                    ))}
                                </div>
                            </div>
                            <Menu
                                items={itemsFor(doc)}
                                trigger={(props) => (
                                    <IconButton {...props} size="sm" label={`${t('app.more')}: ${doc.title}`}>
                                        <MoreHorizontal className="size-4" />
                                    </IconButton>
                                )}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {dialogs}
        </div>
    );
}
