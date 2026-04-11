<?php

declare(strict_types=1);

/**
 * MonkeysLegion Logger v2
 *
 * @package   MonkeysLegion\Logger
 * @author    MonkeysCloud <jorge@monkeyscloud.com>
 * @license   MIT
 *
 * @requires  PHP 8.4
 */

namespace MonkeysLegion\Logger\Handler;

use MonkeysLegion\Logger\Formatter\FormatterInterface;
use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogRecord;

/**
 * Writes log records to a file or PHP stream (php://stdout, etc.).
 *
 * Creates directories automatically. Uses LOCK_EX for concurrency safety.
 */
final class StreamHandler extends AbstractHandler
{
    /** @var resource|null */
    private mixed $stream = null;

    private readonly string $path;

    /**
     * @param string               $path      File path or PHP stream URL.
     * @param LogLevel             $minLevel  Minimum level to handle.
     * @param FormatterInterface|null $formatter
     * @param int                  $filePermission Octal permission for new files.
     * @param bool                 $useLocking     Use LOCK_EX for writes.
     */
    public function __construct(
        string $path,
        LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
        private readonly int $filePermission = 0o644,
        private readonly bool $useLocking = true,
    ) {
        parent::__construct($minLevel, $formatter);
        $this->path = $path;
    }

    protected function write(LogRecord $record): void
    {
        $stream = $this->getStream();

        $line = $record->formatted . PHP_EOL;

        if ($this->useLocking) {
            flock($stream, LOCK_EX);
        }

        fwrite($stream, $line);

        if ($this->useLocking) {
            flock($stream, LOCK_UN);
        }
    }

    public function close(): void
    {
        if ($this->stream !== null && is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
    }

    /**
     * @return resource
     */
    private function getStream(): mixed
    {
        if ($this->stream !== null && is_resource($this->stream)) {
            return $this->stream;
        }

        // Create directory if needed (unless it's a stream URL)
        if (!str_contains($this->path, '://')) {
            $dir = dirname($this->path);
            if (!is_dir($dir)) {
                mkdir($dir, 0o755, true);
            }
        }

        $stream = fopen($this->path, 'a');

        if ($stream === false) {
            throw new \RuntimeException("Unable to open log file: {$this->path}");
        }

        // Set file permissions for newly created files
        if (!str_contains($this->path, '://') && $this->filePermission !== 0) {
            @chmod($this->path, $this->filePermission);
        }

        $this->stream = $stream;

        return $stream;
    }
}
