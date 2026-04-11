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
 * Adds high-resolution (microsecond) timestamp to extra.
 */
final class TimestampProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly string $format = 'Y-m-d\TH:i:s.uP',
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $dt = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $record->timestamp));
        $formatted = $dt !== false ? $dt->format($this->format) : date($this->format);

        return $record->withExtra(['timestamp_hr' => $formatted]);
    }
}
