<?php

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case TeamManager = 'team-manager';
    case Member = 'member';

    /** Owners and admins govern every document in the organization. */
    public function governsDocuments(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageTeams(): bool
    {
        return $this !== self::Member;
    }
}
