/** Editor object contract — mirrors docs/PDF_EDITOR.md and SaveEditorStateRequest. */

export type ObjectType =
    | 'text'
    | 'image'
    | 'signature'
    | 'initials'
    | 'highlight'
    | 'underline'
    | 'strike'
    | 'ink'
    | 'rect'
    | 'ellipse'
    | 'line'
    | 'arrow'
    | 'note'
    | 'field'
    | 'whiteout'
    | 'redaction';

export interface Geometry {
    x: number;
    y: number;
    width: number;
    height: number;
    rotation: number;
}

export interface TextProperties {
    text: string;
    fontFamily: 'Helvetica' | 'Times' | 'Courier';
    fontSize: number;
    bold?: boolean;
    italic?: boolean;
    underline?: boolean;
    align?: 'left' | 'center' | 'right' | 'justify';
    color: string;
    background?: string | null;
    lineHeight?: number;
    letterSpacing?: number;
    opacity?: number;
}

export interface EditorObject {
    id: string;
    page: number;
    type: ObjectType;
    geometry: Geometry;
    // Properties vary by type; kept loose on purpose and validated server-side.
    properties: Record<string, unknown>;
    assetId?: string | null;
    zIndex: number;
}

export type Tool =
    | 'select'
    | 'text'
    | 'image'
    | 'pen'
    | 'marker'
    | 'eraser'
    | 'highlight'
    | 'underline'
    | 'strike'
    | 'rect'
    | 'ellipse'
    | 'line'
    | 'arrow'
    | 'note'
    | 'signature'
    | 'field'
    | 'whiteout'
    | 'redact';

export type SaveStatus = 'idle' | 'saving' | 'saved' | 'error' | 'conflict';

export interface EditorAsset {
    id: string;
    type: string;
    mime_type: string;
    width: number;
    height: number;
    url: string;
}

export interface EditorStateResponse {
    base_version_id: string;
    revision: number;
    objects: EditorObject[];
}
