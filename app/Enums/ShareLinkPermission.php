<?php

namespace App\Enums;

enum ShareLinkPermission: string
{
    case View = 'view';
    case Comment = 'comment';
    case Edit = 'edit';

    /** @return list<DocumentPermission> */
    public function grants(bool $allowDownload): array
    {
        $permissions = match ($this) {
            self::View => [DocumentPermission::View],
            self::Comment => [DocumentPermission::View, DocumentPermission::Comment],
            self::Edit => [DocumentPermission::View, DocumentPermission::Comment, DocumentPermission::Edit],
        };

        if ($allowDownload) {
            $permissions[] = DocumentPermission::Download;
        }

        return $permissions;
    }
}
