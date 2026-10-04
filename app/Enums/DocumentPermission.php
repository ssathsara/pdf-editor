<?php

namespace App\Enums;

/**
 * Permissions that can be granted on a single document. Values match the
 * Spatie permission names so role → permission mappings live in one place.
 */
enum DocumentPermission: string
{
    case View = 'documents.view';
    case Edit = 'documents.edit';
    case Delete = 'documents.delete';
    case Download = 'documents.download';
    case Share = 'documents.share';
    case Comment = 'documents.comment';
    case Sign = 'documents.sign';
    case ManageSignatures = 'documents.manage_signatures';
    case ManageWorkflows = 'documents.manage_workflows';

    /** @return list<self> */
    public static function all(): array
    {
        return self::cases();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }

    /** Short name used in API payloads: "documents.view" → "view". */
    public function short(): string
    {
        return substr($this->value, strlen('documents.'));
    }
}
