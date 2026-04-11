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

namespace MonkeysLegion\Logger\Processor;

use MonkeysLegion\Logger\LogRecord;

/**
 * Adds a unique request ID to every log record for correlation.
 */
final class UidProcessor implements ProcessorInterface
{
    private readonly string $uid;

    public function __construct(int $length = 16)
    {
        $this->uid = bin2hex(random_bytes(max(1, intdiv($length, 2))));
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->withExtra(['uid' => $this->uid]);
    }

    public function getUid(): string
    {
        return $this->uid;
    }
}
