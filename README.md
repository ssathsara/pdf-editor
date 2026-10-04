# DocSpace — AI-ready PDF & document workspace

Edit, sign, manage and understand documents in one workspace. PDF editing,
tools, sharing, signatures, workflows and AI all share **one document /
version / permission model** (see [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)).

> **Status:** Phases 1–7 (foundation, document management, viewer, editor,
> PDF tools, sharing, collaboration) are implemented and tested. Later modules are designed (database
> schema, architecture) and shown as *Planned* in the UI. See
> [docs/ROADMAP.md](docs/ROADMAP.md) for exact status and known limitations.

## Contents
- [Architecture](#architecture) · [Requirements](#requirements) · [Quick start (Docker)](#quick-start-docker)
- [Local development](#local-development) · [Configuration](#environment-configuration) · [Testing](#testing)
- [PDF processing](#pdf-processing) · [Storage](#storage) · [Queues & Redis](#queues--redis) · [Email](#email) · [AI setup](#ai-setup) · [OCR](#ocr)
- [Production deployment](#production-deployment) · [Security](#security) · [Troubleshooting](#troubleshooting) · [API](#api-documentation)

## Architecture

```text
React SPA (/app)  ──►  Laravel 12 REST API (/api/v1)  ──►  MySQL 8
  PDF.js viewer        Sanctum · Spatie · Policies        Redis (cache, queues)
  Editor overlay       Services · Actions · Jobs          Private disk / S3
                                   │
                        Queue workers: pdf, ai, ocr, mail, webhooks
                        qpdf · Ghostscript · poppler · Tesseract · LibreOffice
```

Key documents:

| Document | Contents |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Layers, tenancy, permission model, storage, pipelines, AI/RAG, signatures, workflows |
| [docs/ERD.md](docs/ERD.md) | Entity-relationship diagrams and table catalogue (77 tables incl. framework tables) |
| [docs/API.md](docs/API.md) | REST contracts |
| [docs/PDF_EDITOR.md](docs/PDF_EDITOR.md) | Editor state, coordinate contract, flattening |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Phase status and limitations |

Code map: `app/Services/Access/DocumentAccessService.php` (the single permission
resolver), `app/Services/Pdf/*` (engine), `app/Services/Documents/*` (versions,
editor state, assets), `app/Services/Tools/*` (PDF tools),
`resources/js/pages/editor/EditorPage.tsx` (editor),
`resources/js/utils/pdfCoordinates.ts` (coordinate transforms).

## Requirements

- PHP 8.3+ (8.2 works for development) with `pdo_mysql`/`pdo_sqlite`, `gd` (JPEG/PNG/WebP), `zip`, `bcmath`, `intl`, `fileinfo`
- Composer 2, Node.js 20+
- MySQL 8+ and Redis 7 (production); SQLite works for local development and tests
- Optional native tools (all included in the Docker image): `qpdf`, `ghostscript`, `poppler-utils`, `tesseract-ocr`, `libreoffice`

## Quick start (Docker)

```bash
cp .env.example .env
docker compose run --rm app php artisan key:generate --show   # paste into APP_KEY in .env
docker compose up -d                                           # app, nginx, mysql, redis, queue, scheduler
open http://localhost:8080/app/register
```

Migrations and reference data (roles, plans, feature flags) run automatically
on boot (`RUN_MIGRATIONS=true` on the `app` service). Optional profiles:
`docker compose --profile dev up -d` adds Mailpit (http://localhost:8025);
`--profile clamav` adds ClamAV (set `MALWARE_SCANNER=clamav`).

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# For SQLite: DB_CONNECTION=sqlite, QUEUE_CONNECTION=database, CACHE_STORE=database
touch database/database.sqlite
php artisan migrate --seed        # seeds demo users in APP_ENV=local
npm run dev                       # Vite
php artisan serve                 # http://127.0.0.1:8000/app
php artisan queue:work --queue=pdf,default,ai,ocr,mail,webhooks
```

Demo accounts (local only, password `password1`): `admin@docspace.test`
(super admin), `alex@docspace.test`, `sam@docspace.test`.

## Environment configuration

All settings are documented inline in [.env.example](.env.example). The most
important groups: database, `SESSION_DRIVER=database` (required for session
management), `SANCTUM_STATEFUL_DOMAINS` (must include the SPA host),
`DOCUMENT_DISK`, upload limits, native tool paths, `MALWARE_SCANNER`, mail,
`AI_PROVIDER` and keys, `BILLING_PROVIDER`. Runtime feature flags live in the
`feature_flags` table.

## Testing

```bash
php artisan test        # PHPUnit: auth, documents, editor, tools, security/IDOR, PDF engine
npm run typecheck       # TypeScript strict
npm test                # Vitest: coordinates, editor store/history, geometry
```

Security tests include cross-tenant access on every document endpoint,
expired shares, viewer-vs-editor permissions, foreign editor assets, tool
permissions, and **redaction verified by text extraction and raw-byte search**.

## PDF processing

`App\Services\Pdf\PdfEngine` is implemented by `FpdiPdfEngine` (pure PHP: FPDI
+ FPDF + pdfparser) with optional native accelerators. `GET /api/v1/capabilities`
reports what the server can do; the UI disables tools that are unavailable and
says why. See the limitations in [docs/ROADMAP.md](docs/ROADMAP.md).

## Storage

Files live on a private disk (`storage/app/private/docspace`) or S3
(`DOCUMENT_DISK=s3`), outside the web root, under
`{organization}/documents/{document}/versions/{version}.pdf`. They are only
served through authorized streaming endpoints; storage paths are never
exposed. Versions are immutable — the original upload is never overwritten.

## Queues & Redis

Heavy work runs on queues: `pdf` (processing, thumbnails, flatten, tools),
`ai`, `ocr`, `mail`, `webhooks`. In production run workers under Supervisor or
the compose `queue` service. After deploying new code run
`php artisan queue:restart` (workers keep code in memory).

## Email

Configure `MAIL_*`. Password resets and verification emails are sent through
Laravel Mail; use Mailpit locally.

## AI setup

Set `AI_PROVIDER` (`openai`, `anthropic`, `gemini`, `local`) and the matching
key. Keys never reach the browser. The AI module is **planned** (Phase 11);
until a provider is configured the capability endpoint reports AI as
unavailable.

## OCR

Tesseract is installed in the Docker image (English, Spanish, French, German,
Tamil, Sinhala language packs). Scanned PDFs are detected on upload
(`needs_ocr`). The OCR pipeline is **planned** (Phase 12).

## Production deployment

1. Build images: `docker compose build` (or `docker build --target app` / `--target web`).
2. Set `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY`, HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`.
3. Use managed MySQL/Redis and `DOCUMENT_DISK=s3` for multi-node deployments.
4. Run ≥ 2 queue workers (separate `pdf` workers from `mail`/`webhooks` at scale) and one scheduler.
5. On deploy: `php artisan migrate --force`, `php artisan queue:restart`. The entrypoint caches config/routes/views in production.
6. Put the nginx container behind your TLS terminator/load balancer; set `TRUSTED_PROXIES`.

## Security

- Every document request goes through `DocumentAccessService`; users without
  access get **404** (no existence leaks). IDs are ULIDs.
- Uploads: server-side magic-byte sniffing, extension/type agreement, OOXML
  structure check, size limits, malware-scanner interface, re-encoding of
  editor images (strips payloads).
- Sessions: Sanctum SPA cookies with CSRF; rate limits on auth, uploads, API.
- Consistent error envelope; no stack traces unless `APP_DEBUG=true`.
- Activity/audit logs never store passwords, tokens or document content.
- Tool passwords (PDF protection) are encrypted at rest and wiped when the job ends.

## Troubleshooting

| Symptom | Fix |
|---|---|
| Tool shows "requires qpdf/Ghostscript/LibreOffice" | Install the tool or use the Docker image; set the `*_BINARY` path |
| "This PDF uses compressed object streams" | Install qpdf |
| Documents stay "Processing" | Start a queue worker for the `pdf` queue |
| New code not picked up by jobs | `php artisan queue:restart` |
| 419 / CSRF errors from the SPA | Add the SPA host to `SANCTUM_STATEFUL_DOMAINS`; check `SESSION_DOMAIN` |
| `database is locked` (SQLite dev) | WAL + busy timeout are enabled by default; use MySQL for heavier local use |

## API documentation

Contracts: [docs/API.md](docs/API.md). All responses use
`{ success, message?, data?, meta?, errors? }`.
