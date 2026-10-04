<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the full editor object list (docs/PDF_EDITOR.md). Geometry is
 * in PDF points; everything is bounded so a client cannot store arbitrary
 * blobs through the editor.
 */
class SaveEditorStateRequest extends FormRequest
{
    public const TYPES = [
        'text', 'image', 'signature', 'initials', 'highlight', 'underline', 'strike', 'ink',
        'rect', 'ellipse', 'line', 'arrow', 'note', 'field', 'whiteout', 'redaction',
    ];

    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'base_version_id' => ['required', 'string', 'size:26'],
            'objects' => ['present', 'array', 'max:5000'],
            'objects.*.id' => ['required', 'uuid', 'distinct'],
            'objects.*.page' => ['required', 'integer', 'min:1', 'max:100000'],
            'objects.*.type' => ['required', Rule::in(self::TYPES)],
            'objects.*.geometry' => ['required', 'array'],
            'objects.*.geometry.x' => ['required', 'numeric', 'between:-20000,20000'],
            'objects.*.geometry.y' => ['required', 'numeric', 'between:-20000,20000'],
            'objects.*.geometry.width' => ['required', 'numeric', 'between:0,20000'],
            'objects.*.geometry.height' => ['required', 'numeric', 'between:0,20000'],
            'objects.*.geometry.rotation' => ['sometimes', 'numeric', 'between:-360,360'],
            'objects.*.properties' => ['present', 'array'],
            'objects.*.properties.text' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'objects.*.properties.paths' => ['sometimes', 'array', 'max:500'],
            'objects.*.properties.rects' => ['sometimes', 'array', 'max:500'],
            'objects.*.assetId' => ['sometimes', 'nullable', 'string', 'size:26'],
            'objects.*.zIndex' => ['sometimes', 'integer', 'between:-100000,100000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            // Bound serialized size per object (ink paths can be large but not unbounded).
            foreach ((array) $this->input('objects', []) as $i => $object) {
                if (strlen(json_encode($object['properties'] ?? [])) > 256 * 1024) {
                    $v->errors()->add("objects.$i.properties", 'Object is too large.');
                }
            }
        });
    }
}
