import type { Envelope, Paginated } from '@/types/api';

/** Error carrying the API envelope (message + field errors) and HTTP status. */
export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly errors: Record<string, unknown> = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }

    fieldError(field: string): string | undefined {
        const value = this.errors[field];
        return Array.isArray(value) ? String(value[0]) : undefined;
    }
}

type Query = Record<string, string | number | boolean | null | undefined>;

interface RequestOptions {
    body?: unknown;
    query?: Query;
    signal?: AbortSignal;
}

const API_PREFIX = '/api/v1';

let onUnauthenticated: (() => void) | null = null;
export function setUnauthenticatedHandler(handler: () => void): void {
    onUnauthenticated = handler;
}

function readCookie(name: string): string | undefined {
    const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`));
    return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : undefined;
}

let csrfPromise: Promise<void> | null = null;
export function ensureCsrfCookie(force = false): Promise<void> {
    if (!force && readCookie('XSRF-TOKEN')) return Promise.resolve();
    csrfPromise ??= fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
        .then(() => undefined)
        .finally(() => {
            csrfPromise = null;
        });
    return csrfPromise;
}

export function buildUrl(path: string, query?: Query): string {
    const url = new URL(path.startsWith('http') ? path : `${API_PREFIX}${path}`, window.location.origin);
    Object.entries(query ?? {}).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value));
    });
    return url.pathname + url.search;
}

function headers(isJson: boolean): Record<string, string> {
    const h: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) h['X-XSRF-TOKEN'] = xsrf;
    if (isJson) h['Content-Type'] = 'application/json';
    return h;
}

async function parse<T>(response: Response): Promise<Envelope<T>> {
    const text = await response.text();
    let payload: Envelope<T> | null = null;
    try {
        payload = text ? (JSON.parse(text) as Envelope<T>) : null;
    } catch {
        payload = null;
    }
    if (!response.ok || !payload || payload.success === false) {
        if (response.status === 401) onUnauthenticated?.();
        throw new ApiError(
            payload?.message ?? response.statusText ?? 'Request failed',
            response.status,
            (payload?.errors as Record<string, unknown>) ?? {},
        );
    }
    return payload;
}

export async function request<T>(method: string, path: string, options: RequestOptions = {}, retried = false): Promise<Envelope<T>> {
    const isForm = options.body instanceof FormData;
    if (method !== 'GET') await ensureCsrfCookie();

    const response = await fetch(buildUrl(path, options.query), {
        method,
        credentials: 'same-origin',
        headers: headers(!isForm && options.body !== undefined),
        body: options.body === undefined ? undefined : isForm ? (options.body as FormData) : JSON.stringify(options.body),
        signal: options.signal,
    });

    // CSRF token expired (e.g. after a long idle): refresh once and retry.
    if (response.status === 419 && !retried) {
        await ensureCsrfCookie(true);
        return request<T>(method, path, options, true);
    }

    return parse<T>(response);
}

export const api = {
    get: <T>(path: string, query?: Query, signal?: AbortSignal) => request<T>('GET', path, { query, signal }).then((r) => r.data),
    getEnvelope: <T>(path: string, query?: Query, signal?: AbortSignal) => request<T>('GET', path, { query, signal }),
    post: <T>(path: string, body?: unknown) => request<T>('POST', path, { body }).then((r) => r.data),
    postEnvelope: <T>(path: string, body?: unknown) => request<T>('POST', path, { body }),
    put: <T>(path: string, body?: unknown) => request<T>('PUT', path, { body }).then((r) => r.data),
    delete: <T>(path: string, body?: unknown) => request<T>('DELETE', path, { body }).then((r) => r.data),
    async paginated<T>(path: string, query?: Query, signal?: AbortSignal): Promise<Paginated<T>> {
        const envelope = await request<T[]>('GET', path, { query, signal });
        return {
            items: envelope.data,
            meta: envelope.meta ?? { current_page: 1, per_page: envelope.data.length, total: envelope.data.length, last_page: 1 },
        };
    },
};

/**
 * Multipart upload with progress (fetch cannot report upload progress).
 */
export function uploadWithProgress<T>(
    path: string,
    form: FormData,
    onProgress?: (fraction: number) => void,
    signal?: AbortSignal,
): Promise<Envelope<T>> {
    return ensureCsrfCookie().then(
        () =>
            new Promise<Envelope<T>>((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', buildUrl(path));
                xhr.withCredentials = true;
                Object.entries(headers(false)).forEach(([k, v]) => xhr.setRequestHeader(k, v));
                xhr.upload.onprogress = (e) => {
                    if (e.lengthComputable) onProgress?.(e.loaded / e.total);
                };
                xhr.onload = () => {
                    const response = new Response(xhr.responseText, { status: xhr.status });
                    parse<T>(response).then(resolve, reject);
                };
                xhr.onerror = () => reject(new ApiError('Network error', 0));
                xhr.onabort = () => reject(new ApiError('Upload cancelled', 0));
                signal?.addEventListener('abort', () => xhr.abort());
                xhr.send(form);
            }),
    );
}

/** URL for streaming a document (session-authenticated). */
export function documentFileUrl(documentId: string, opts: { download?: boolean; version?: string } = {}): string {
    return buildUrl(`/documents/${documentId}/file`, {
        disposition: opts.download ? 'attachment' : undefined,
        version: opts.version,
    });
}
