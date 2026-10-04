# API Contracts — `/api/v1`

- **Auth**: the SPA uses Sanctum cookie sessions (`GET /sanctum/csrf-cookie`
  then JSON requests with `X-XSRF-TOKEN`). Integrations use API keys:
  `Authorization: Bearer dsk_…` with scopes (`documents:read`,
  `documents:write`, `signatures:write`, `workflows:read`, `webhooks:manage`).
- **Envelope**: success → `{ "success": true, "message"?: "…", "data": …, "meta"?: {…} }`;
  failure → `{ "success": false, "message": "…", "errors": { field: [..] } }`.
- **IDs** are ULIDs. Lists are paginated: `?page=&per_page=` (max 100) →
  `meta: { current_page, per_page, total, last_page }`.
- **Status codes**: 200/201, 202 (job queued; body contains the job), 401,
  402 (plan quota exceeded; `errors.limit`), 403, 404 (also used for
  resources the caller cannot see — no existence leaks), 409 (revision
  conflict), 422 (validation), 429 (rate limited), 503 (capability
  unavailable, e.g. OCR engine not installed).
- Machine-readable spec: `GET /api/v1/openapi.json` (source: `docs/openapi.yaml`).

## Auth & account
| Method | Path | Notes |
|---|---|---|
| POST | `/auth/register` | name, email, password, password_confirmation, account_type (personal/business), organization_name? |
| POST | `/auth/login` | email, password, remember → user |
| POST | `/auth/logout` | |
| POST | `/auth/forgot-password` | always 200 (no account enumeration) |
| POST | `/auth/reset-password` | token, email, password |
| POST | `/auth/email/verification-notification` | resend |
| GET  | `/auth/verify-email/{id}/{hash}` | signed URL |
| GET  | `/me` | user + current organization + permissions + entitlements |
| PUT  | `/me/profile` · `/me/password` · `/me/preferences` | |
| GET  | `/me/sessions` · DELETE `/me/sessions/{id}` | session management |
| GET  | `/me/login-history` | |
| DELETE | `/me` | password + confirmation phrase |

## Organizations & teams
| Method | Path |
|---|---|
| GET/POST | `/organizations` |
| POST | `/organizations/{org}/switch` |
| GET/PUT | `/organizations/{org}` (branding, retention, settings) |
| GET/POST/PUT/DELETE | `/organizations/{org}/members[/{member}]` |
| POST | `/organizations/{org}/invitations` · POST `/invitations/{token}/accept` |
| GET/POST/PUT/DELETE | `/organizations/{org}/teams[/{team}]`, `/teams/{team}/members` |

## Documents
| Method | Path | Notes |
|---|---|---|
| GET | `/documents` | `scope=mine|shared|recent|favorites|trash|archived`, `folder_id`, `tag`, `q`, `kind`, `sort=name|updated_at|created_at|size`, `dir` |
| POST | `/documents` | multipart `file` (≤ direct upload limit), `folder_id?` |
| POST | `/uploads` → PUT `/uploads/{id}/chunks/{n}` → POST `/uploads/{id}/complete` | chunked upload |
| GET/PUT/DELETE | `/documents/{doc}` | rename, move (`folder_id`), metadata; DELETE = trash |
| POST | `/documents/{doc}/restore` · DELETE `/documents/{doc}/force` | |
| POST | `/documents/{doc}/duplicate` · `/copy` (to folder) | |
| POST/DELETE | `/documents/{doc}/favorite` | |
| POST/DELETE | `/documents/{doc}/archive` | |
| PUT | `/documents/{doc}/tags` | `{tags: ["legal", …]}` |
| GET | `/documents/{doc}/file` | streamed current version (`?version=`), `?disposition=attachment` requires download perm |
| GET | `/documents/{doc}/pages` | dimensions/rotation per page |
| GET | `/documents/{doc}/pages/{n}/thumbnail` | |
| GET | `/documents/{doc}/activity` | |
| GET | `/search` | global search: title, tags, folder, page text, OCR text, metadata, owner |

## Folders & tags
`GET/POST /folders`, `PUT/DELETE /folders/{folder}`, `GET /tags`.

## Editor & versions
| Method | Path | Notes |
|---|---|---|
| GET | `/documents/{doc}/editor-state` | `{ base_version_id, revision, objects[] }` |
| PUT | `/documents/{doc}/editor-state` | `{ revision, base_version_id, objects[] }` → 409 on stale revision |
| POST | `/documents/{doc}/assets` | image/signature upload for the editor |
| GET | `/documents/{doc}/assets/{asset}` | streamed |
| GET | `/documents/{doc}/versions` | |
| POST | `/documents/{doc}/versions` | `{ from: "editor", change_summary? }` → 202 job |
| POST | `/documents/{doc}/versions/{version}/restore` | creates a new version |
| GET | `/documents/{doc}/versions/{version}/file` | |
| GET | `/documents/compare?a=&b=` | text diff per page |

## PDF tools (all → 202 + `conversion_jobs` resource)
`POST /tools/merge {document_ids[]}`, `/tools/split {document_id, mode: every_page|ranges, ranges}`,
`/tools/extract {document_id, pages}`, `/tools/rotate {document_id, pages, angle}`,
`/tools/crop {document_id, pages, box}`, `/tools/compress {document_id, level}`,
`/tools/watermark {…}`, `/tools/protect {…}`, `/tools/redact {…}`,
`/tools/convert {document_id|document_ids, to}`; `GET /jobs/{job}`.
`GET /capabilities` reports which native engines are installed.

## Sharing
| Method | Path |
|---|---|
| GET/POST | `/documents/{doc}/shares` (`{email|team_id, role, can_download, expires_at?}`) |
| PUT/DELETE | `/documents/{doc}/shares/{share}` |
| GET/POST | `/documents/{doc}/share-links` (`{permission, allow_download, password?, expires_at?, max_access_count?}`) |
| DELETE | `/documents/{doc}/share-links/{link}` (revoke) |
| POST | `/documents/{doc}/email` (`{to[], subject, message, attach_pdf, include_link}`) |
| GET | `/public/links/{token}` · POST `/public/links/{token}/unlock` · GET `/public/links/{token}/file` |

## Comments
`GET/POST /documents/{doc}/comments`, `PUT/DELETE /comments/{comment}`,
`POST /comments/{comment}/resolve|reopen`, `POST /comments/{comment}/replies`.

## Signatures
| Method | Path |
|---|---|
| GET/POST/DELETE | `/me/signatures` (saved signatures: draw/type/upload) |
| GET | `/signature-requests?box=sent|received|completed` |
| POST | `/documents/{doc}/signatures` (create draft request with signers + fields) |
| PUT | `/signature-requests/{req}` · POST `/send` · `/cancel` · `/remind` |
| GET | `/signature-requests/{req}/audit` · `/certificate` |
| GET | `/sign/{token}` · POST `/sign/{token}/verify` · `/sign/{token}/submit` · `/sign/{token}/decline` · GET `/sign/{token}/file` |

## Forms, templates, workflows
`/forms`, `/forms/{form}/fields`, `/forms/{form}/submissions`, `/public/forms/{token}`;
`/templates`, `/templates/{t}/generate {variables}`;
`/workflows`, `/workflows/{w}/runs`, `/workflow-tasks`, `/workflow-tasks/{task}/decide`.

## AI & OCR
| Method | Path |
|---|---|
| POST | `/documents/{doc}/ai/chat` `{message, conversation_id?}` → answer + sources[{page}] |
| POST | `/documents/{doc}/ai/summarize` `{type, pages?}` |
| POST | `/documents/{doc}/ai/extract` `{fields[]}` → structured JSON |
| POST | `/ai/rewrite` `{text, mode, tone?, language?}` |
| POST | `/documents/{doc}/ai/translate` `{language, pages?}` (preview) |
| POST | `/ai/ask` `{question}` — across all *accessible* documents |
| POST | `/documents/{doc}/ocr` `{languages, make_searchable}` → 202 |

## Analytics, notifications, platform
`GET /analytics/overview`, `GET /documents/{doc}/analytics`, `POST /documents/{doc}/views/heartbeat`;
`GET /notifications`, `POST /notifications/read`, `GET/PUT /me/notification-preferences`;
`GET/POST/DELETE /api-keys`, `GET/POST/PUT/DELETE /webhooks`, `GET /webhooks/{w}/deliveries`;
`GET /billing/plans`, `GET /billing/subscription`, `GET /billing/usage`, `POST /billing/checkout`;
`/admin/*` (super-admin/admin only): stats, users, organizations, documents, email logs,
audit logs, failed jobs, settings, feature flags, roles/permissions.
