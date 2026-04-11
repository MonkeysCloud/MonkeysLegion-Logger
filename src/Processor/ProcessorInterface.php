<?php

declare(strict_types=1);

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
