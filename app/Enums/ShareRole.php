<?php

namespace App\Enums;

/** Role granted by a document share. Each case is a Spatie role name. */
enum ShareRole: string
{
    case Viewer = 'viewer';
    case Reviewer = 'reviewer';
    case Signer = 'signer';
    case Editor = 'editor';
}
