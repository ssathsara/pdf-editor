<?php

namespace App\Services\Processing;

use App\Exceptions\CapabilityUnavailableException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Detects and runs optional native binaries (qpdf, Ghostscript, Tesseract,
 * LibreOffice, poppler). Commands are always passed as argument arrays —
 * never through a shell — so file names cannot inject commands.
 */
class NativeTools
{
    public const TOOLS = [
        'qpdf' => ['--version'],
        'ghostscript' => ['--version'],
        'tesseract' => ['--version'],
        'libreoffice' => ['--version'],
        'pdftoppm' => ['-v'],
        'pdftotext' => ['-v'],
    ];

    /** @var array<string, bool> */
    private array $memo = [];

    public function binary(string $tool): string
    {
        return config("docspace.binaries.{$tool}", $tool);
    }

    public function available(string $tool): bool
    {
        return $this->memo[$tool] ??= Cache::remember("native-tool:{$tool}:".md5($this->binary($tool)), 600, function () use ($tool) {
            try {
                $result = Process::timeout(10)->run([$this->binary($tool), ...self::TOOLS[$tool]]);

                // Some tools (older poppler) print their version to stderr with a non-zero exit.
                return $result->successful() || str_contains(strtolower($result->output().$result->errorOutput()), 'version');
            } catch (\Throwable) {
                return false;
            }
        });
    }

    public function require(string $tool, ?string $hint = null): void
    {
        if (! $this->available($tool)) {
            throw new CapabilityUnavailableException($tool, $hint ?? "Install {$tool} (included in the Docker image) or set its path in .env.");
        }
    }

    /** @return array<string, bool> */
    public function report(): array
    {
        return collect(array_keys(self::TOOLS))->mapWithKeys(fn ($t) => [$t => $this->available($t)])->all();
    }

    /**
     * @param  list<string>  $arguments
     */
    public function run(string $tool, array $arguments, ?int $timeout = null): string
    {
        $this->require($tool);
        $result = Process::timeout($timeout ?? config('docspace.binaries.timeout'))
            ->run([$this->binary($tool), ...$arguments]);

        // qpdf exits 3 for "succeeded with warnings".
        $ok = $result->successful() || ($tool === 'qpdf' && $result->exitCode() === 3);
        if (! $ok) {
            throw new RuntimeException(sprintf('%s failed (exit %d): %s', $tool, $result->exitCode(), mb_substr(trim($result->errorOutput()), 0, 400)));
        }

        return $result->output();
    }
}
