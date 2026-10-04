<?php

namespace App\Events;

use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Foundation\Events\Dispatchable;

/** Text and geometry for a version are available (triggers AI indexing). */
class DocumentProcessed
{
    use Dispatchable;

    public function __construct(public Document $document, public DocumentVersion $version) {}
}
