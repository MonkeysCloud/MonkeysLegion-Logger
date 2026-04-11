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
 * Daily rotating file handler.
 *
 * Creates a new log file each day (e.g., app-2026-04-10.log)
 * and automatically cleans up old files exceeding maxFiles.
 */
final class RotatingFileHandler extends AbstractHandler
{
    private readonly string $directory;
    private readonly string $filenameBase;
    private readonly string $extension;

    private ?StreamHandler $currentHandler = null;
    private string $currentDate = '';

    public function __construct(
        string $path,
        LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
        private readonly int $maxFiles = 14,
        private readonly string $dateFormat = 'Y-m-d',
    ) {
        parent::__construct($minLevel, $formatter);

        $pathInfo          = pathinfo($path);
        $this->directory   = $pathInfo['dirname'] ?? '.';
        $this->filenameBase = $pathInfo['filename'];
        $this->extension   = isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '.log';
    }

    public function handle(LogRecord $record): bool
    {
        if (!$this->handles($record->level)) {
            return false;
        }

        $today = date($this->dateFormat);

        if ($today !== $this->currentDate) {
            $this->rotate($today);
        }

        return $this->currentHandler?->handle($record) ?? false;
    }

    public function close(): void
    {
        $this->currentHandler?->close();
        $this->currentHandler = null;
    }

    /**
     * Get the current dated log file path.
     */
    public function getCurrentPath(): string
    {
        $date = $this->currentDate !== '' ? $this->currentDate : date($this->dateFormat);
        return $this->directory . '/' . $this->filenameBase . '-' . $date . $this->extension;
    }

    private function rotate(string $date): void
    {
        $this->currentHandler?->close();

        $this->currentDate   = $date;
        $this->currentHandler = new StreamHandler(
            path:      $this->getCurrentPath(),
            minLevel:  $this->getMinLevel(),
            formatter: $this->getFormatter(),
        );

        if ($this->maxFiles > 0) {
            $this->cleanup();
        }
    }

    /**
     * Remove log files older than maxFiles days.
     */
    private function cleanup(): void
    {
        $pattern = $this->directory . '/' . $this->filenameBase . '-*' . $this->extension;
        $files   = glob($pattern);

        if ($files === false || count($files) <= $this->maxFiles) {
            return;
        }

        // Sort oldest first
        sort($files);

        $toDelete = count($files) - $this->maxFiles;
        for ($i = 0; $i < $toDelete; $i++) {
            @unlink($files[$i]);
        }
    }

    /**
     * Not used — handle() delegates to the inner StreamHandler.
     * Required by AbstractHandler contract.
     */
    protected function write(LogRecord $record): void
    {
        // No-op: handle() delegates to $this->currentHandler
    }
}
