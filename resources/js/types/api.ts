export interface Envelope<T> {
    success: boolean;
    message?: string;
    data: T;
    meta?: PaginationMeta & Record<string, unknown>;
    errors?: Record<string, string[] | unknown>;
}

export interface PaginationMeta {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
}

export interface Paginated<T> {
    items: T[];
    meta: PaginationMeta;
}

export type OrganizationRole = 'owner' | 'admin' | 'team-manager' | 'member';

export interface User {
    id: string;
    name: string;
    email: string;
    avatar_url: string | null;
    email_verified?: boolean;
    locale?: string;
    timezone?: string;
    theme?: 'light' | 'dark' | 'system';
    status?: string;
    onboarding?: { account_type?: string; steps?: Record<string, string> } | null;
    onboarding_completed?: boolean;
    two_factor_enabled?: boolean;
    last_login_at?: string | null;
    created_at?: string;
}

export interface Organization {
    id: string;
    name: string;
    slug: string;
    type: 'personal' | 'business';
    brand_color: string | null;
    logo_url: string | null;
    role: OrganizationRole | null;
    storage_used_bytes: number;
    retention_days?: number | null;
    inbound_email?: string;
    settings?: Record<string, unknown>;
    created_at: string;
}

export interface LimitUsage {
    used: number;
    limit: number | null;
    period: string | null;
}

export interface Entitlements {
    plan: { code: string; name: string };
    limits: Record<'documents' | 'storage' | 'ai_requests' | 'ocr_pages' | 'signature_requests' | 'api_requests' | 'emails', LimitUsage>;
    features: Record<string, boolean>;
}

export interface Me {
    user: User;
    current_organization: Organization;
    organizations: Array<{ id: string; name: string; type: string; role: OrganizationRole }>;
    roles: string[];
    permissions: string[];
    entitlements: Entitlements;
    features: Record<string, boolean>;
}

export type DocumentPermission =
    | 'view'
    | 'edit'
    | 'delete'
    | 'download'
    | 'share'
    | 'comment'
    | 'sign'
    | 'manage_signatures'
    | 'manage_workflows';

export type DocumentKind = 'pdf' | 'image' | 'docx' | 'xlsx' | 'pptx';

export interface DocumentItem {
    id: string;
    title: string;
    original_filename: string;
    kind: DocumentKind;
    mime_type: string;
    extension: string;
    size_bytes: number;
    page_count: number | null;
    status: 'processing' | 'ready' | 'failed' | 'quarantined';
    processing_error: string | null;
    needs_ocr: boolean;
    is_favorite: boolean;
    last_opened_at: string | null;
    archived_at: string | null;
    deleted_at: string | null;
    owner?: { id: string; name: string; email: string };
    folder?: { id: string; name: string } | null;
    tags?: Array<{ id: string; name: string; color: string | null }>;
    current_version?: { id: string; number: number; source: string; created_at: string } | null;
    metadata: Record<string, unknown> | null;
    permissions: DocumentPermission[];
    created_at: string;
    updated_at: string;
}

export interface Folder {
    id: string;
    name: string;
    parent_id: string | null;
    color: string | null;
    team?: { id: string; name: string } | null;
    team_role: string | null;
    documents_count: number | null;
    children_count: number | null;
    is_owner: boolean;
    created_at: string;
    updated_at: string;
}

export interface PageInfo {
    number: number;
    width: number;
    height: number;
    rotation: number;
    has_text: boolean;
    text_source: 'native' | 'ocr' | null;
    thumbnail_url: string | null;
}

export interface DocumentVersion {
    id: string;
    number: number;
    source: string;
    change_summary: string | null;
    size_bytes: number;
    page_count: number | null;
    mime_type: string;
    created_by?: { id: string; name: string } | null;
    is_current: boolean;
    created_at: string;
}

export interface ActivityEntry {
    id: string;
    event: string;
    user: { id: string; name: string } | null;
    document?: { id: string; title: string } | null;
    via_share_link: boolean;
    context?: Record<string, unknown> | null;
    created_at: string;
}

export interface Capabilities {
    pdf: Record<string, boolean>;
    conversion: Record<string, boolean>;
    ocr: { available: boolean; engine: string };
    ai: { provider: string; available: boolean };
    malware_scanning: { active: boolean; engine: string };
    native_tools: Record<string, boolean>;
    uploads: { max_size_mb: number; chunk_size_mb: number; types: Record<string, string[]> };
}
