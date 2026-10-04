# DocSpace — System Architecture

DocSpace is an AI-powered document workspace: PDF editing, tools, e‑signatures,
forms, templates, workflows, sharing, collaboration and AI all operate on **one
document / version / permission model**. This file is the source of truth for
how the pieces fit together. Companion documents:

- [`docs/ERD.md`](ERD.md) — entity-relationship diagram and table catalogue
- [`docs/API.md`](API.md) — REST contracts (`/api/v1`)
- [`docs/PDF_EDITOR.md`](PDF_EDITOR.md) — editor state, coordinates, rendering and flattening
- [`docs/ROADMAP.md`](ROADMAP.md) — phase plan and what is implemented vs. pending

---

## 1. High-level topology

```text
            ┌──────────────┐        ┌───────────────────────────┐
 Browser ──▶│    Nginx     │──────▶ │ PHP-FPM (Laravel 12)       │
  React SPA │ static assets│        │  • Web: marketing (Blade)  │
  PDF.js    └──────────────┘        │  • /app/* → SPA shell      │
                                    │  • /api/v1/* REST (JSON)   │
                                    └──────┬─────────┬──────────┘
                                           │         │
                              ┌────────────▼──┐  ┌───▼──────────┐
                              │  MySQL 8      │  │ Redis        │
                              │  (source of   │  │ cache, locks,│
                              │   truth)      │  │ queues, rate │
                              └───────────────┘  │ limits       │
                                                 └───┬──────────┘
                                                     │
                         ┌───────────────────────────▼─────────┐
                         │ Queue workers (Supervisor)           │
                         │  queues: default, pdf, ai, ocr,      │
                         │          mail, webhooks              │
                         │  native tools: qpdf, ghostscript,    │
                         │  tesseract, libreoffice (optional)   │
                         └───────────────┬──────────────────────┘
                                         │
                            ┌────────────▼────────────┐
                            │ Object storage          │
                            │ local private disk / S3 │
                            └─────────────────────────┘
```

Everything that is slow (PDF generation, merges, OCR, embeddings, AI calls,
email, webhooks, thumbnails) runs on a queue. HTTP requests create a job
record, dispatch, and return `202 Accepted` with the job resource; the SPA
polls (and later subscribes) for completion.

## 2. Backend layering

```text
app/
├── Actions/         Single-purpose use cases (UploadDocument, ShareDocument, …).
│                    Controllers call actions; actions call services/repositories.
├── DTOs/            Typed immutable inputs/outputs passed between layers.
├── Enums/           Backed enums: DocumentPermission, DocumentStatus, ShareRole …
├── Events/          Domain events (DocumentUploaded, DocumentShared, …).
├── Listeners/       Activity logging, notifications, webhooks, analytics.
├── Http/
│   ├── Controllers/Api/V1/   Thin controllers: validate → authorize → action → resource.
│   ├── Requests/             FormRequests (validation only).
│   ├── Resources/            API Resources (never expose storage paths).
│   └── Middleware/
├── Jobs/            Queue jobs (ProcessPdf, GenerateEditedPdf, RunOcr, …).
├── Mail/ Notifications/
├── Models/          Eloquent models (ULID primary keys everywhere).
├── Policies/        Laravel policies — all delegate to DocumentAccessService.
├── Repositories/    Query objects for complex reads (search, listings).
├── Rules/           Custom validation rules (e.g. real MIME sniffing).
└── Services/        Infrastructure behind interfaces:
    ├── Access/      DocumentAccessService (the single permission resolver)
    ├── Storage/     DocumentStorage (disk-agnostic, private paths)
    ├── Pdf/         PdfEngine interface + FPDI / qpdf / ghostscript drivers
    ├── Ai/          AiProvider interface + OpenAI/Anthropic/Gemini/Local drivers
    ├── Ocr/         OcrEngine interface + Tesseract driver
    ├── Conversion/  Converter interface + LibreOffice driver
    ├── Security/    MalwareScanner interface + ClamAV / Null driver
    ├── Billing/     PaymentProvider interface + Stripe driver; EntitlementService
    └── Features/    FeatureFlags
```

**Rule:** controllers never contain business logic and React never contains
business rules — the SPA renders state returned by the API and sends intents.

## 3. Identity, tenancy and permissions

### 3.1 Tenancy
- Every user belongs to one or more **organizations** (`organization_users`).
  On registration a *personal workspace* organization is created; business
  users can create additional organizations (onboarding "Create workspace").
- `users.current_organization_id` selects the active workspace; the SPA sends
  it implicitly (session) and the API scopes listings to it.
- Organizations contain **teams** (Finance, HR, …), folders, tags, templates,
  workflows, webhooks, API keys, a subscription and usage counters.

### 3.2 Roles (Spatie Laravel Permission)
Spatie is the **single source of truth for role → permission mappings**.
Assignment is contextual:

| Role            | Assigned where                          | Meaning                                  |
|-----------------|-----------------------------------------|------------------------------------------|
| `super-admin`   | `model_has_roles` (global)              | Bypasses every gate (`Gate::before`)     |
| `admin`         | `model_has_roles` (global)              | Platform operations per granted perms    |
| `user`          | `model_has_roles` (global, default)     | Normal account                           |
| `team-manager`  | `organization_users.role` / team role   | Manages members, folders, templates, workflows |
| `editor`        | `document_shares.role`, share links     | Edit a shared document                   |
| `reviewer`      | `document_shares.role`                  | View + comment                           |
| `signer`        | `document_shares.role`, signature flow  | View + sign                              |
| `viewer`        | `document_shares.role`, share links     | View                                     |

Because roles are defined once in Spatie, an admin editing the `reviewer`
role's permissions changes what every reviewer share grants.

### 3.3 Effective document permissions
`App\Services\Access\DocumentAccessService::permissionsFor(User|ShareLinkContext, Document)`
returns a set of `DocumentPermission` enum values, computed as the **union** of:

1. **Owner** → all document permissions.
2. **Organization role** → org `owner`/`admin` get all permissions on
   documents in their organization (governance); `team-manager` gets all
   permissions on documents in folders owned by teams they manage.
3. **Team folder** → members of a folder's team get the team's configured role.
4. **Direct share** (`document_shares` with user) → role permissions,
   `documents.download` only when `can_download`.
5. **Team share** (`document_shares` with team) → same, for every team member.
6. **Share link** (anonymous context) → link permission, gated by expiry,
   revocation, password and access limit.
7. **Signature request** → an active signer gets `view` + `sign`.

Every policy, every listing query (`DocumentRepository::accessibleBy`), the
AI retrieval layer and the search layer call this service or its query
counterpart. **There is no second code path** — this is what prevents IDOR
and AI cross-tenant leaks.

Permissions (enum `DocumentPermission` + Spatie permission names):
`documents.view, documents.create, documents.edit, documents.delete,
documents.download, documents.share, documents.comment, documents.sign,
documents.manage_signatures, documents.manage_templates,
documents.manage_workflows, teams.manage, users.manage, admin.manage,
billing.manage`.

## 4. Document model

```text
Document (stable identity, owner, folder, tags, status)
  ├── DocumentVersion 1  (immutable file, source=upload)   ◀── original, never overwritten
  ├── DocumentVersion 2  (source=edit, created from editor state)
  ├── DocumentVersion 3  (source=signature, completed request)
  │      └── DocumentPage[] (dimensions, rotation, extracted/OCR text, thumbnail)
  ├── DocumentAnnotation[]  (live editor objects, bound to a base version)
  ├── DocumentAsset[]       (images/signatures used by the editor)
  ├── DocumentShare[] / ShareLink[]
  ├── DocumentComment[] → CommentReply[]
  ├── SignatureRequest[] / WorkflowRun[] / OcrJob[] / AiConversation[]
  └── DocumentActivityLog[] / DocumentView[]
```

- **Versions are immutable.** Every operation that changes bytes (edit
  flatten, tool, OCR, signature completion, redaction, restore) writes a new
  version and moves `documents.current_version_id`. Restore = copy an old
  version into a new version (history is append-only).
- Pages and text are stored per version, so search, AI chunks and signatures
  always reference exactly the bytes they were derived from.
- Every signature event records the `document_version_id` it applies to.

## 5. Storage

`DocumentStorage` wraps a Laravel filesystem disk (`documents` disk →
`local` private root or `s3`). Layout (never exposed to clients):

```text
{org}/documents/{document}/versions/{version}.{ext}
{org}/documents/{document}/pages/{version}/{n}.jpg     (thumbnails)
{org}/documents/{document}/assets/{asset}.{ext}
{org}/signatures/{user}/{signature}.png
{org}/exports/{export}.zip
tmp/{uuid}/…                                             (chunked uploads, job scratch)
```

Downloads go through authorized controllers that stream the file
(`StreamedResponse`) or, on S3, redirect to a short-lived pre-signed URL.
Public share pages use Laravel **signed routes** with short expiry.

## 6. Upload pipeline

```text
Client (chunked, 5 MB parts) ─▶ POST /uploads (init) ─▶ PUT /uploads/{id}/chunks/{n}
     ─▶ POST /uploads/{id}/complete
          │ assemble in tmp/ → size limit → magic-byte MIME sniff (finfo)
          │ → allowlist check → SHA-256 → duplicate detection (same org + checksum)
          │ → MalwareScanner::scan() → quota check (EntitlementService)
          ▼
     Document + Version 1 (status=processing) ─▶ ProcessPdf job
          │ page count/dimensions → text extraction → thumbnails
          │ → (needs OCR?) → GenerateEmbeddings (if AI enabled)
          ▼
     status=ready  → DocumentProcessed event → notification / webhook
```

The client-provided MIME type is ignored; the server sniffs content.

## 7. PDF processing

`App\Services\Pdf\PdfEngine` is an interface with capability discovery:

| Operation                | Driver                                     |
|--------------------------|--------------------------------------------|
| inspect, text extraction | FPDI + smalot/pdfparser (pure PHP)         |
| merge, split, extract, rotate, crop | FPDI (pure PHP)                  |
| flatten editor overlay   | FPDI + FPDF (pure PHP)                     |
| normalize (PDF 1.5+ xref streams → FPDI-compatible) | qpdf (native)  |
| compress, rasterize, thumbnails | Ghostscript (native)                |
| encrypt/permissions      | qpdf (native)                              |
| redaction                | Rasterize-and-rebuild (Ghostscript) — see §7.1 |
| OCR                      | Tesseract (`OcrEngine`)                    |
| Office ⇄ PDF             | LibreOffice headless (`DocumentConverter`) |

Native tools are optional per environment. `PdfCapabilities` reports what is
installed; the API exposes it (`GET /api/v1/capabilities`) and the UI disables
tools that are unavailable **with an explanation** — no button pretends to work.
The Docker image installs all native tools.

### 7.1 Redaction
Drawing a black box leaves the text in the content stream. DocSpace applies
redaction by **re-rendering every affected page to a raster image with the
boxes burned in** and rebuilding the page from that image (unaffected pages
are copied verbatim). The original text layer of affected pages is therefore
gone from the output. Optional OCR can restore searchability of the
non-redacted parts. Automated tests assert the redacted strings cannot be
extracted from the output file.

Implementation note (verified by `FpdiPdfEngineTest`): FPDI writes *every
imported page template* into the output even if it is never drawn, so the
rebuild must never call `importPage()` for a redacted page — otherwise the
original text stream survives invisibly. Without Ghostscript/poppler on the
server, the page raster can be produced by PDF.js in the browser; the server
still burns the boxes into that raster itself (GD) before rebuilding, so the
security property does not depend on the client.

## 8. PDF editor

See [`docs/PDF_EDITOR.md`](PDF_EDITOR.md). Summary:

```text
Original PDF ─▶ PDF.js renderer (canvas, lazy per page)
             ─▶ Editor overlay (absolutely positioned DOM/SVG objects)
             ─▶ Editor state (zustand, normalized PDF-point coordinates)
             ─▶ Autosave (debounced PUT /documents/{id}/editor-state, revision-checked)
             ─▶ "Save as version" → GenerateEditedPdf job (FPDI flatten)
             ─▶ New DocumentVersion
```

Coordinates are stored in **PDF user-space points, origin top-left of the
unrotated page** (`x, y, width, height, rotation`). Viewport transforms convert
to/from screen pixels using `scale × devicePixelRatio` and page rotation, so
zoom, rotation, DPI and page size never leak into stored data.

## 9. AI architecture

```text
AiManager (config ai.provider) ──▶ AiProvider interface
                                     chat(messages, options): AiResponse
                                     embed(texts): float[][]
      drivers: OpenAiProvider, AnthropicProvider, GeminiProvider,
               LocalAiProvider (OpenAI-compatible, e.g. Ollama), NullProvider

Indexing: DocumentVersion text ─▶ Chunker (page-aware, ~800 tokens, overlap)
          ─▶ ai_document_chunks ─▶ GenerateEmbeddings ─▶ VectorStore

VectorStore interface: MysqlVectorStore (embeddings as packed float32
          blobs, cosine similarity in PHP over the permission-filtered
          candidate set) — swappable for pgvector/Qdrant/Pinecone.

Retrieval (RAG):
   question ─▶ DocumentAccessService::accessibleDocumentIds(user)   ◀ mandatory
            ─▶ VectorStore::search(query, restrictTo: those ids)
            ─▶ top-k chunks with page numbers
            ─▶ prompt: "answer only from sources; cite [p. N]; say you don't know"
            ─▶ AiResponse + sources[] persisted in ai_messages
```

API keys live only in server config. When no provider is configured the AI
features report `unavailable` — they never return canned answers.

## 10. E-signatures

```text
SignatureRequest(draft) ─ signers[] (order) ─ fields[] (per signer, per page)
   send ─▶ status=sent; sequential: notify signer #1; parallel: notify all
   signer opens /sign/{token} (hashed token, optional email OTP verification)
   signer fills fields ─▶ submit ─▶ event log (ip, UA, version, hash chain)
   all signed ─▶ CompleteSignatureRequest job:
        flatten field values + signature images into new DocumentVersion
        append Completion Certificate page(s) with audit trail
        notify owner, fire webhook, advance workflow run
```

`signature_events` rows carry `previous_hash` + `hash` (SHA-256 over event
payload) forming a tamper-evident chain printed on the certificate.

## 11. Workflows

A workflow is a directed graph of **steps** (`review`, `approval`,
`signature`, `action`, `end`) with transitions keyed by outcome
(`approved`, `rejected`, `completed`). Steps can carry **actions**
(send email, assign user/team, notify, add tag, move folder, change status,
create task, request signature). Actions implement `WorkflowAction` and are
registered in `WorkflowActionRegistry` — adding an action is one class.

`WorkflowEngine` advances `workflow_runs` on domain events
(`ApprovalDecided`, `SignatureRequestCompleted`, …). Run status mirrors the
spec: Draft, Pending Review, Rejected, Approved, Pending Signature, Signed,
Completed, Expired, Cancelled.

## 12. Sharing & links

- User/team shares grant a Spatie role (`viewer|reviewer|editor|signer`) plus
  `can_download`.
- Share links: 32-byte random token (base64url), stored as SHA-256 hash for
  lookup and encrypted for re-display to the owner; optional bcrypt password,
  expiry, max access count, revocation. Anonymous access creates a
  `ShareLinkContext` that the access service evaluates like a user.

## 13. Events, notifications, webhooks

Domain events are the integration seam. Listeners (queued) fan out to:
activity log, in-app + email notifications (respecting
`notification_preferences`), webhook deliveries (HMAC-SHA256 signature header
`X-DocSpace-Signature: t=…,v1=…`, exponential retry), workflow engine and
analytics counters.

## 14. SaaS: plans, entitlements, usage

`EntitlementService::check(Organization, Feature|Limit)` is the only place
that knows plan limits (plans store an `entitlements` JSON). Controllers call
`$this->entitlements->ensure($org, Limit::Documents)`; exceeding a limit
raises `QuotaExceededException` → HTTP 402 with a consistent payload.
`usage_records` stores per-organization, per-metric, per-period counters
(atomic increments). Payments are abstracted behind `PaymentProvider`
(Stripe driver pending credentials).

## 15. Cross-cutting

- **API responses**: `{ "success": bool, "message": string, "data"?: …, "errors"?: {} }`
  via `ApiResponse` helpers and a global exception renderer; no stack traces
  unless `APP_DEBUG=true`.
- **Rate limiting**: named limiters (`api`, `uploads`, `ai`, `share-links`, `auth`).
- **Logging**: structured JSON channel; a `RedactSensitive` log processor
  strips passwords, tokens and API keys.
- **i18n**: backend `lang/{locale}`; frontend `resources/js/i18n/locales/*.json`.
- **Feature flags**: `feature_flags` table cached in Redis; `Features::enabled('ai_enabled', $org)`.

## 16. Scaling notes

- Stateless PHP-FPM nodes; sessions/cache/queues in Redis; files on S3.
- Separate queues so an OCR backlog cannot delay emails.
- Large lists paginate with cursors; listings eager-load to avoid N+1.
- MySQL FULLTEXT on page text and titles; vector search pluggable.
- PDF.js renders pages lazily with an IntersectionObserver; thumbnails come
  from the server; no more than ~6 page canvases are alive at once.
