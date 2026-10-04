<?php

namespace App\Enums;

enum VersionSource: string
{
    case Upload = 'upload';
    case Edit = 'edit';
    case Tool = 'tool';
    case Signature = 'signature';
    case Redaction = 'redaction';
    case Restore = 'restore';
    case Ocr = 'ocr';
    case Conversion = 'conversion';
    case Template = 'template';
}
