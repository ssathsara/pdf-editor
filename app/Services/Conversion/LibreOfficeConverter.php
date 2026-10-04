<?php

namespace App\Services\Conversion;

use App\Exceptions\CapabilityUnavailableException;
use App\Exceptions\DomainException;
use App\Services\Processing\NativeTools;
use App\Services\Storage\TemporaryFiles;

/**
 * Office ⇄ PDF conversion through headless LibreOffice. Each run gets its
 * own user profile directory so concurrent queue workers do not collide.
 */
class LibreOfficeConverter
{
    /** target => [LibreOffice filter, import filter for PDF input] */
    private const TARGETS = [
        'pdf' => ['pdf', null],
        'docx' => ['docx:"MS Word 2007 XML"', 'writer_pdf_import'],
        'pptx' => ['pptx:"Impress MS PowerPoint 2007 XML"', 'impress_pdf_import'],
    ];

    public function __construct(private readonly NativeTools $tools) {}

    public function supports(string $from, string $to): bool
    {
        return ($to === 'pdf' && in_array($from, ['docx', 'xlsx', 'pptx'], true))
            || ($from === 'pdf' && in_array($to, ['docx', 'pptx'], true));
    }

    /** @return string path of the converted file */
    public function convert(string $input, string $fromKind, string $to, TemporaryFiles $temp): string
    {
        if (! $this->supports($fromKind, $to)) {
            throw new CapabilityUnavailableException("{$fromKind} → {$to}", $fromKind === 'pdf' && $to === 'xlsx'
                ? 'PDF → Excel needs a table-extraction provider; the integration point is App\Services\Conversion (pending).'
                : null);
        }
        $this->tools->require('libreoffice', 'Office conversion uses LibreOffice (installed in the Docker image).');

        $outDir = $temp->directory();
        $profile = $temp->directory();
        [$filter, $import] = self::TARGETS[$to];
        $args = [
            '-env:UserInstallation=file:///'.ltrim(str_replace('\\', '/', $profile), '/'),
            '--headless', '--norestore', '--nologo', '--nolockcheck',
        ];
        if ($import !== null) {
            $args[] = '--infilter='.$import;
        }
        array_push($args, '--convert-to', $filter, '--outdir', $outDir, $input);

        $this->tools->run('libreoffice', $args);

        $produced = glob($outDir.DIRECTORY_SEPARATOR.'*.'.$to) ?: [];
        if ($produced === []) {
            throw new DomainException(__('errors.conversion_failed'), 422);
        }

        return $produced[0];
    }
}
