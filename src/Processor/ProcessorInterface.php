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
 * Contract for log record processors.
 *
 * Processors enrich log records with additional data before formatting.
 */
interface ProcessorInterface
{
    /**
     * Process a log record and return an enriched copy.
     */
    public function __invoke(LogRecord $record): LogRecord;
}
