# Database ERD

All domain tables use **ULID primary keys** (sortable, non-sequential, safe to
expose). Migrations live in `database/migrations/`. Soft deletes are used where
users expect a trash/restore (users, organizations, teams, folders, documents,
comments, forms, templates, workflows, webhooks).

## Core: identity, tenancy, documents

```mermaid
erDiagram
    users ||--o{ organization_users : "member of"
    organizations ||--o{ organization_users : has
    organizations ||--o{ teams : has
    teams ||--o{ team_user : has
    users ||--o{ team_user : "belongs to"
    plans ||--o{ organizations : "current plan"
    organizations ||--o{ subscriptions : has

    organizations ||--o{ folders : has
    folders ||--o{ folders : "parent_id"
    teams |o--o{ folders : "team folder"
    organizations ||--o{ documents : has
    users ||--o{ documents : owns
    folders |o--o{ documents : contains

    documents ||--|{ document_versions : "immutable history"
    documents |o--|| document_versions : "current_version_id"
    document_versions ||--o{ document_pages : "pages + text"
    documents ||--o{ document_annotations : "editor objects"
    document_versions ||--o{ document_annotations : "base_version_id"
    documents ||--o{ document_assets : "images / signatures"
    documents ||--o{ document_user_states : "favorite / recent"
    documents ||--o{ document_tags : ""
    tags ||--o{ document_tags : ""

    documents ||--o{ document_shares : "user / team shares"
    users |o--o{ document_shares : "shared_with_user_id"
    teams |o--o{ document_shares : "shared_with_team_id"
    documents ||--o{ share_links : "secure links"

    documents ||--o{ document_comments : ""
    document_comments ||--o{ comment_replies : ""
    document_comments ||--o{ comment_mentions : ""

    documents ||--o{ document_activity_logs : ""
    documents ||--o{ document_views : analytics
```

## Signatures, forms, templates, workflows

```mermaid
erDiagram
    documents ||--o{ signature_requests : ""
    document_versions ||--o{ signature_requests : "source / completed version"
    signature_requests ||--|{ signature_request_signers : ""
    signature_request_signers ||--o{ signature_fields : ""
    signature_requests ||--o{ signature_events : "hash-chained audit trail"
    users ||--o{ signatures : "saved signatures"

    organizations ||--o{ forms : ""
    forms ||--|{ form_fields : ""
    forms ||--o{ form_submissions : ""
    documents |o--o{ forms : "PDF background"

    organizations ||--o{ templates : ""
    documents ||--o{ templates : "template body"
    templates ||--o{ template_variables : "{{vars}}"
    workflows |o--o{ templates : "default workflow"

    organizations ||--o{ workflows : ""
    workflows ||--|{ workflow_steps : graph
    workflow_steps ||--o{ workflow_actions : ""
    workflows ||--o{ workflow_runs : ""
    documents ||--o{ workflow_runs : ""
    workflow_runs ||--o{ workflow_run_steps : "tasks / approvals"
    workflow_runs |o--o{ signature_requests : ""
```

## AI, OCR, processing, platform

```mermaid
erDiagram
    documents ||--o{ ai_conversations : ""
    users ||--o{ ai_conversations : ""
    ai_conversations ||--o{ ai_messages : "with sources[]"
    document_versions ||--o{ ai_document_chunks : "page-aware chunks"
    ai_document_chunks ||--|| ai_embeddings : vector

    document_versions ||--o{ ocr_jobs : ""
    users ||--o{ conversion_jobs : "tools + conversions"
    users ||--o{ chunked_uploads : ""

    organizations ||--o{ webhooks : ""
    webhooks ||--o{ webhook_deliveries : ""
    organizations ||--o{ api_keys : ""
    api_keys ||--o{ api_request_logs : ""
    organizations ||--o{ integrations : ""
    users ||--o{ oauth_connections : ""
    organizations ||--o{ usage_records : "per metric per month"
    organizations ||--o{ invoices : ""
    invoices ||--o{ payments : ""
    users ||--o{ notifications : ""
    users ||--o{ notification_preferences : ""
    organizations ||--o{ email_logs : ""
    organizations ||--o{ inbound_emails : ""
```

## Table catalogue

| Area | Tables |
|------|--------|
| Identity | `users`, `password_reset_tokens`, `sessions`, `login_events`, Spatie: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` |
| Tenancy | `organizations`, `organization_users`, `organization_invitations`, `teams`, `team_user` |
| Documents | `folders`, `documents`, `document_versions`, `document_pages`, `document_assets`, `document_annotations`, `document_user_states`, `tags`, `document_tags` |
| Sharing & collaboration | `document_shares`, `share_links`, `document_comments`, `comment_replies`, `comment_mentions` |
| Activity & analytics | `document_activity_logs`, `document_views`, `audit_logs` |
| Signatures | `signatures`, `signature_requests`, `signature_request_signers`, `signature_fields`, `signature_events` |
| Forms & templates | `forms`, `form_fields`, `form_submissions`, `templates`, `template_variables` |
| Workflows | `workflows`, `workflow_steps`, `workflow_actions`, `workflow_runs`, `workflow_run_steps` |
| AI | `ai_conversations`, `ai_messages`, `ai_document_chunks`, `ai_embeddings` |
| Processing | `ocr_jobs`, `conversion_jobs`, `chunked_uploads`, Laravel `jobs`, `job_batches`, `failed_jobs` |
| Messaging | `notifications`, `notification_preferences`, `email_logs`, `inbound_emails` |
| Platform API | `api_keys` (Sanctum token table), `api_request_logs`, `webhooks`, `webhook_deliveries` |
| Integrations | `integrations`, `oauth_connections` (tokens encrypted at rest) |
| Billing | `plans`, `subscriptions`, `invoices`, `payments`, `usage_records` |
| System | `system_settings`, `feature_flags`, `data_exports`, `cache`, `cache_locks` |

## Indexing notes

- Required indexes from the spec are present: `documents.owner_id`,
  `documents.organization_id`, `documents.created_at`, `documents.updated_at`,
  `document_shares.document_id`, `document_shares.shared_with_user_id`,
  `document_activity_logs.document_id`, `document_activity_logs.created_at`.
- On MySQL, FULLTEXT indexes exist on `documents(title, original_filename)`,
  `document_pages(text)` and `ai_document_chunks(content)`. On SQLite (tests)
  search falls back to `LIKE`.
- Duplicate detection uses `documents(organization_id, checksum_sha256)`.
- Secrets are never stored in plain text: share-link and signer tokens are
  stored as SHA-256 hashes; OAuth tokens and webhook secrets use Laravel's
  `encrypted` cast.
