<?php

namespace App\Exceptions;

/**
 * Raised when an operation needs an engine/provider that is not installed
 * or configured (e.g. Ghostscript, Tesseract, an AI provider). The UI shows
 * this honestly instead of pretending the feature worked.
 */
class CapabilityUnavailableException extends DomainException
{
    public function __construct(string $capability, ?string $hint = null)
    {
        parent::__construct(
            __('errors.capability_unavailable', ['capability' => $capability]),
            503,
            array_filter(['capability' => $capability, 'hint' => $hint]),
        );
    }
}
