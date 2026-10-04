<?php

namespace App\Services\Security;

use RuntimeException;

/**
 * ClamAV clamd client using the INSTREAM protocol (tcp:// or unix:// socket).
 * The docker-compose "clamav" profile provides a clamd service.
 */
class ClamAvScanner implements MalwareScanner
{
    public function __construct(private readonly string $socket, private readonly int $timeout = 30) {}

    public function name(): string
    {
        return 'clamav';
    }

    public function isActive(): bool
    {
        return true;
    }

    public function scan(string $localPath): ScanResult
    {
        $conn = @stream_socket_client($this->socket, $errno, $errstr, $this->timeout);
        if ($conn === false) {
            throw new RuntimeException("ClamAV unreachable at {$this->socket}: {$errstr}");
        }
        stream_set_timeout($conn, $this->timeout);

        fwrite($conn, "zINSTREAM\0");
        $file = fopen($localPath, 'rb');
        while (! feof($file)) {
            $chunk = fread($file, 8192);
            if ($chunk === '' || $chunk === false) {
                break;
            }
            fwrite($conn, pack('N', strlen($chunk)).$chunk);
        }
        fclose($file);
        fwrite($conn, pack('N', 0));

        $response = trim((string) stream_get_contents($conn), "\0\r\n ");
        fclose($conn);

        if (str_ends_with($response, 'OK')) {
            return ScanResult::clean();
        }
        if (preg_match('/:\s(.+)\sFOUND$/', $response, $m)) {
            return ScanResult::infected($m[1]);
        }

        throw new RuntimeException('Unexpected ClamAV response: '.$response);
    }
}
