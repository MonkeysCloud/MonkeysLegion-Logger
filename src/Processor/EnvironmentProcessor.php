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
 * Adds hostname, PHP version, SAPI, and environment to extra.
 */
final class EnvironmentProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->withExtra([
            'hostname'    => gethostname() ?: 'unknown',
            'php_version' => PHP_VERSION,
            'sapi'        => PHP_SAPI,
            'pid'         => getmypid() ?: 0,
        ]);
    }
}
