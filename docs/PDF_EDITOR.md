# PDF Editor Architecture

PDF.js renders PDFs; it does not make them editable. The editor is therefore
split into independent layers:

```text
Original PDF (immutable DocumentVersion)
     │
     ▼
PDF Renderer ── PDF.js in a web worker; one <canvas> per *visible* page
     │           (IntersectionObserver; max ~6 live canvases, rest are placeholders)
     ▼
Editor Overlay ── one absolutely-positioned layer per page, same CSS size as
     │            the canvas; objects rendered as DOM/SVG in *screen* space
     ▼
Editor State ── zustand store holding objects in *PDF space* (see below)
     │           + history stack (undo/redo) + selection + tool
     ▼
Annotations ── autosaved (debounced 1.5 s) to document_annotations via
     │         PUT /api/v1/documents/{id}/editor-state  (revision-checked)
     ▼
PDF Generation ── "Save" → POST /documents/{id}/versions {from: "editor"}
     │             → GenerateEditedPdf job → PdfEngine::applyObjects()
     ▼
Final PDF ── new immutable DocumentVersion; annotations re-based onto it
```

## Coordinate system (the contract)

Stored geometry is always in **PDF points (1/72 in)**, relative to the
**top-left corner of the page as displayed** — i.e. after the page's own
`/Rotate` is applied, using its CropBox. This is exactly what PDF.js shows
at scale 1 and what FPDI's imported template produces, and it is what the
server reports in `document_pages.width_pt/height_pt`. Only the *extra*
view rotation chosen by the user is a transform on top of it.

```json
{
  "id": "4b1f…",                    // client UUID, stable across autosaves
  "page": 1,
  "type": "text",
  "geometry": { "x": 72, "y": 96, "width": 240, "height": 28, "rotation": 0 },
  "properties": {
    "text": "Hello", "fontFamily": "Helvetica", "fontSize": 16,
    "bold": false, "italic": false, "underline": false,
    "align": "left", "color": "#111827", "background": null,
    "lineHeight": 1.2, "letterSpacing": 0, "opacity": 1
  },
  "zIndex": 3
}
```

### Screen ⇄ PDF transform

For a page of size `(W, H)` points, view rotation `r ∈ {0, 90, 180, 270}`
(page `/Rotate` + user view rotation) and zoom `s` (CSS px per point):

```text
toScreen(x, y):            toPdf(sx, sy):
  r=0   → (x·s,      y·s)      r=0   → (sx/s,      sy/s)
  r=90  → ((H−y)·s,  x·s)      r=90  → (sy/s,      H − sx/s)
  r=180 → ((W−x)·s, (H−y)·s)   r=180 → (W − sx/s,  H − sy/s)
  r=270 → (y·s,     (W−x)·s)   r=270 → (W − sy/s,  sx/s)
```

`devicePixelRatio` only affects the canvas backing store
(`canvas.width = cssWidth × dpr`), never the overlay or stored data. Rendering
at different zoom levels, rotating the view, or opening on a HiDPI phone does
not alter a single stored coordinate. Implemented in
`resources/js/utils/pdfCoordinates.ts` (unit-tested round trips for every
rotation and zoom). The editor overlay renders objects in unrotated page
space scaled by zoom and applies the view rotation as one CSS transform on
the layer, so object markup never needs rotation math. FPDF uses the same
top-left origin, so the server-side flatten is a direct mapping.

## Object types

| Type | Properties | Flattened as |
|------|-----------|--------------|
| `text` | text, font, size, style, color, background, align, lineHeight, letterSpacing | FPDF text cells (Helvetica/Times/Courier + embedded TTF for Unicode) |
| `image` / `signature` | assetId, opacity, crop | Embedded image XObject |
| `highlight` / `underline` / `strike` | color, opacity, rects[] | Filled rects with alpha / lines |
| `ink` (pen, marker) | points[][], color, width, opacity | Polyline paths |
| `rect`, `ellipse`, `line`, `arrow` | stroke, fill, width | Vector paths |
| `note` (sticky) | text, color | Icon + text box |
| `field` | fieldType, name, required, … | Rendered field chrome (fillable in the form module) |
| `whiteout` | color | Opaque rect (cosmetic cover — *not* redaction) |
| `redaction` | — | Handled only by the redaction pipeline (raster rebuild) |

"Edit existing text" is implemented as *whiteout + replacement text* at the
detected text run position — true content-stream editing is not reliable
across arbitrary PDFs and is documented as such.

## History, autosave, shortcuts

- `useEditorHistory` keeps an immutable snapshot stack of `objects` (bounded to
  100 entries). Drags/resizes commit one entry on pointer-up, not per move.
- `useAutosave` debounces state changes (1.5 s), sends the full object list
  for the document with `revision`; the server replaces rows in a transaction
  and returns the new revision. A `409` means another tab saved first — the
  UI offers reload. Status: *Saving… / Saved / Save failed*.
- Shortcuts: `Ctrl/⌘+Z` undo, `Ctrl+Y` / `⌘+Shift+Z` redo, `Ctrl/⌘+S` save
  version, `Delete/Backspace` delete selection, `Ctrl/⌘+C/V` copy/paste.

## Server-side flatten

`App\Jobs\GenerateEditedPdf` loads the base version, runs
`PdfEngine::applyObjects($source, $objects, $assets)` which imports each page
with FPDI (preserving the original page as a form XObject), draws objects on
top, and writes a new `DocumentVersion (source=edit)`. Annotations are then
cleared (they are baked in) and the editor re-opens on the new version.
