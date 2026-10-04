# Roadmap & implementation status

Status legend: **Done** = implemented, tested (PHPUnit / Vitest) and exercised
in a real browser · **Partial** = working subset, gaps listed · **Planned** =
designed (schema/architecture exist) but not implemented. Planned modules are
shown as disabled "Planned" items in the UI — no button pretends to work.

| Phase | Scope | Status |
|------:|-------|--------|
| 1 | Foundation: Laravel 12, React/TS/Vite/Tailwind, Sanctum SPA auth, Spatie roles, Docker, auth flows, profile/security/sessions/login history, workspaces | **Done** |
| 2 | Document management: upload (direct + chunked, magic-byte validation, duplicate detection, malware-scanner interface, quotas), folders, tags, favorites, archive, trash/restore/purge, search (title/tags/folder/owner/metadata/page text), dashboard | **Done** |
| 3 | PDF viewer: PDF.js worker, virtualized pages, HiDPI canvases, text layer, find, thumbnails, bookmarks, zoom/fit, rotate, fullscreen, print, download, keyboard shortcuts | **Done** |
| 4 | PDF editor: text (fonts/styles/spacing), images (crop/opacity/rotate), highlight/underline/strike from text selection, pen/marker/eraser, shapes/lines/arrows, sticky notes, whiteout, "edit existing text", form fields, signatures (draw/type/upload, saved), undo/redo, autosave with conflict detection, versions + restore, page reorder/rotate/delete | **Done** |
| 5 | PDF tools: merge, split, extract, rotate, crop, watermark (dynamic vars), images→PDF, permanent redaction (find & mark), compress*, protect*, PDF→Word/PowerPoint*, PDF→images*, Office→PDF* | **Done** (*needs native tool — installed in Docker; UI disables with reason otherwise). PDF→Excel: **Planned** (needs a table-extraction provider) |
| 6 | Sharing: user/team shares + invitations, secure links (256-bit tokens, hashed; expiry, password, access limit, revoke; comment/edit links claimed by signed-in users only), email sharing with attachment/link and delivery log, access tracking, in-app + email notifications with preferences | **Done** |
| 7 | Collaboration: comment threads anchored to page coordinates (pins), replies, resolve/reopen, @mentions (notify only people with access; never grant access), workspace members + email invitations + roles, teams (members, managers, team folders with a role, team activity) | **Done** (team workspaces gated to Business plan) |
| 8 | E-signatures: requests, fields, sequential/parallel signers, reminders, hash-chained audit trail, certificate | Planned (schema done) |
| 9 | Forms & templates | Planned (schema done) |
| 10 | Workflows | Planned (schema done) |
| 11 | AI: provider abstraction, RAG with permission-filtered retrieval, summaries, extraction, rewrite, translation | Planned (schema + architecture done) |
| 12 | OCR (Tesseract) | Planned (scanned PDFs are already detected: `needs_ocr`) |
| 13 | Analytics | Planned (activity log + `document_views` recorded) |
| 14 | Integrations, webhooks, public API | Planned (API keys table wired to Sanctum; webhook-ready domain events exist) |
| 15 | SaaS: plans, entitlements, usage, billing | **Partial**: plans, entitlement service and usage metering enforce quotas today; payment provider + billing UI planned |
| — | Marketing site, admin portal, onboarding | Partial: onboarding checklist; admin/marketing planned |

## Known limitations (by design, documented)

- **Pure-PHP PDF parsing** (FPDI free parser) cannot read PDF 1.5+ compressed
  object streams without **qpdf**. The Docker image includes qpdf; without it,
  uploads of such files still work (geometry via pdfparser) but editing/tools
  on them return 503 with an explanation.
- **Flattened text uses the 14 standard PDF fonts** (WinAnsi). Characters
  outside Windows-1252 (e.g. Sinhala, Tamil, Japanese) are transliterated when
  flattening; embedding Unicode TTF fonts with shaping is future work.
- **Cropping hides** content outside the crop box (standard PDF behaviour);
  use **Redact** to remove content.
- **Redaction** rebuilds affected pages as images (text on those pages is no
  longer selectable until OCR runs). Pattern matches are padded but must be
  reviewed before applying.
- **Office previews** require conversion to PDF (LibreOffice).
- Signature placement in the editor is a visual signature. Legally auditable
  e-signature requests (Phase 8) are a separate, planned flow.
