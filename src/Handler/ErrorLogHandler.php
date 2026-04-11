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
 * Writes to PHP's error_log().
 */
final class ErrorLogHandler extends AbstractHandler
{
    public const int TYPE_SYSTEM  = 0;
    public const int TYPE_FILE    = 3;
    public const int TYPE_SAPI    = 4;

    public function __construct(
        private readonly int     $messageType = self::TYPE_SYSTEM,
        private readonly ?string $destination  = null,
        LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
    ) {
        parent::__construct($minLevel, $formatter);
    }

    protected function write(LogRecord $record): void
    {
        if ($this->destination !== null) {
            error_log($record->formatted, $this->messageType, $this->destination);
        } else {
            error_log($record->formatted, $this->messageType);
        }
    }
}
