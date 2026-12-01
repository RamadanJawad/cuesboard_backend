<?php

namespace App\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

/** Writes one pretty-printed JSON object per API event, separated by a blank line. */
class PrettyApiJsonFormatter extends JsonFormatter
{
    public function format(LogRecord $record): string
    {
        $normalized = $this->normalizeRecord($record);
        $context = $normalized['context'] ?? [];
        $formatted = [];

        if (is_array($context)) {
            $formatted = array_merge($formatted, $context);
        } else {
            $formatted['context'] = $context;
        }

        return json_encode(
            $formatted,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        )."\n\n";
    }
}
