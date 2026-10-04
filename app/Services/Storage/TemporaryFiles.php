<?php

namespace App\Services\Storage;

use Illuminate\Support\Str;

/**
 * Scratch files for processing jobs. Everything created through an instance
 * is removed by cleanup() (call it in a finally block) and, as a safety net,
 * by the scheduled docspace:cleanup command.
 */
class TemporaryFiles
{
    /** @var list<string> */
    private array $paths = [];

    public static function root(): string
    {
        $root = storage_path('app/tmp/docspace');
        if (! is_dir($root)) {
            mkdir($root, 0770, true);
        }

        return $root;
    }

    public function path(string $extension = 'tmp'): string
    {
        $path = self::root().DIRECTORY_SEPARATOR.Str::ulid().'.'.ltrim($extension, '.');
        $this->paths[] = $path;

        return $path;
    }

    public function directory(): string
    {
        $dir = self::root().DIRECTORY_SEPARATOR.Str::ulid();
        mkdir($dir, 0770, true);
        $this->paths[] = $dir;

        return $dir;
    }

    public function write(string $contents, string $extension = 'tmp'): string
    {
        $path = $this->path($extension);
        file_put_contents($path, $contents);

        return $path;
    }

    public function cleanup(): void
    {
        foreach (array_reverse($this->paths) as $path) {
            self::remove($path);
        }
        $this->paths = [];
    }

    public static function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::remove($path.DIRECTORY_SEPARATOR.$entry);
                }
            }
            @rmdir($path);
        } elseif (is_file($path)) {
            @unlink($path);
        }
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
