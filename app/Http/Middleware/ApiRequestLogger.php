<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Captures bounded request context early and writes one event after Laravel has
 * converted the request (including handled exceptions) into its final response.
 */
class ApiRequestLogger
{
    private const ATTRIBUTE = '_api_request_logger_context';

    public function handle(Request $request, \Closure $next): mixed
    {
        if (! config('api-logging.enabled', true) || ! $this->isApiRequest($request) || $this->isExcluded($request)) {
            return $next($request);
        }

        $query = $this->boundedSanitizedData(
            $request->query->all(),
            max(256, (int) config('api-logging.max_body_bytes', 4096)),
        );

        $request->attributes->set(self::ATTRIBUTE, [
            'started_at' => hrtime(true),
            'method' => strtoupper($request->method()),
            'path' => $this->sanitizePath($request->path()),
            'sensitive_body_endpoint' => $this->isSensitiveBodyEndpoint($request),
            'request_content_type' => $this->contentType($request->header('Content-Type')),
            'query' => $query['value'],
            'query_truncated' => $query['truncated'],
            'has_uploaded_files' => $request->allFiles() !== [],
        ]);

        return $next($request);
    }

    /** Called from the RequestHandled event, after Laravel renders exceptions. */
    public function logCompleted(Request $request, Response $response): void
    {
        $context = $request->attributes->get(self::ATTRIBUTE);

        if (! is_array($context) || $request->attributes->get(self::ATTRIBUTE.'_logged')) {
            return;
        }

        $request->attributes->set(self::ATTRIBUTE.'_logged', true);

        try {
            $maxBytes = max(256, (int) config('api-logging.max_body_bytes', 4096));
            $logBodies = (bool) config('api-logging.bodies', false);
            $requestBody = $this->requestBody($request, $context, $logBodies, $maxBytes);
            $omitResponseBody = $context['sensitive_body_endpoint'] && ! $this->isLoginEndpoint($context);
            $responseBody = $this->responseBody($response, $logBodies, $maxBytes, $omitResponseBody);
            $duration = max(0, (hrtime(true) - $context['started_at']) / 1_000_000);
            $status = $response->getStatusCode();

            $entry = [
                'method' => $context['method'],
                'path' => $this->sanitizeResolvedPath($request, $context['path']),
                'client_ip' => $request->ip(),
                'status' => $status,
                'duration_ms' => round($duration, 3),
                'query' => $context['query'],
                'query_truncated' => $context['query_truncated'],
                'request_body' => $requestBody['body'],
                'response_body' => $responseBody['body'],
            ];

            $level = $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info');
            Log::channel('apiDaily')->log($level, 'api.request.completed', $entry);
        } catch (Throwable) {
            // Diagnostics must never alter the API response or mask an exception.
        }
    }

    private function isApiRequest(Request $request): bool
    {
        return $request->is('api') || $request->is('api/*');
    }

    private function isExcluded(Request $request): bool
    {
        foreach ((array) config('api-logging.exclude_paths', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && Str::is($pattern, $request->path())) {
                return true;
            }
        }

        return false;
    }

    private function isSensitiveBodyEndpoint(Request $request): bool
    {
        foreach ((array) config('api-logging.sensitive_body_paths', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && Str::is($pattern, $request->path())) {
                return true;
            }
        }

        return false;
    }

    private function isLoginEndpoint(array $context): bool
    {
        return $context['method'] === 'POST' && $context['path'] === 'api/auth/login';
    }

    private function sanitizePath(string $path): string
    {
        return mb_substr(preg_replace('/[^\pL\pN\/_{}.-]/u', '', $path) ?? '', 0, 512);
    }

    private function sanitizeResolvedPath(Request $request, string $fallback): string
    {
        $routePath = $request->route()?->uri();
        if (is_string($routePath) && $routePath !== '') {
            return $this->sanitizePath($routePath);
        }

        // An unmatched URL can contain arbitrary values such as a reset token.
        return 'api/[unmatched]';
    }

    private function contentType(?string $contentType): ?string
    {
        if (! is_string($contentType) || $contentType === '') {
            return null;
        }

        return strtolower(trim(explode(';', $contentType, 2)[0]));
    }

    private function requestBody(Request $request, array $context, bool $enabled, int $maxBytes): array
    {
        if ($context['sensitive_body_endpoint']) {
            return ['body' => ['omitted' => true, 'reason' => 'sensitive endpoint'], 'truncated' => false];
        }

        if (! $enabled) {
            return ['body' => ['omitted' => true, 'reason' => 'body logging disabled'], 'truncated' => false];
        }

        $contentType = $context['request_content_type'];
        if ($context['has_uploaded_files'] || $contentType === 'multipart/form-data') {
            return ['body' => ['omitted' => true, 'reason' => 'file or multipart request'], 'truncated' => false];
        }

        $raw = $request->getContent();
        $bytes = strlen($raw);
        if ($bytes > $maxBytes) {
            return [
                'body' => ['omitted' => true, 'reason' => 'body exceeded configured limit', 'limit_bytes' => $maxBytes],
                'truncated' => true,
            ];
        }

        if ($contentType === 'application/x-www-form-urlencoded') {
            parse_str($raw, $decoded);
            $data = $decoded;
        } elseif ($this->isJsonContentType($contentType)) {
            $data = $this->decodeBody($raw, $contentType);
        } else {
            return ['body' => ['omitted' => true, 'reason' => 'unsupported or unstructured request format'], 'truncated' => false];
        }

        $bounded = $this->boundedSanitizedData($data, $maxBytes);

        return ['body' => $bounded['value'], 'truncated' => $bounded['truncated']];
    }

    private function responseBody(Response $response, bool $enabled, int $maxBytes, bool $sensitiveEndpoint): array
    {
        if ($sensitiveEndpoint) {
            return ['body' => ['omitted' => true, 'reason' => 'sensitive endpoint'], 'truncated' => false, 'bytes' => null];
        }

        if (! $enabled) {
            return ['body' => ['omitted' => true, 'reason' => 'body logging disabled'], 'truncated' => false, 'bytes' => null];
        }

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return ['body' => ['omitted' => true, 'reason' => 'streamed or file response'], 'truncated' => false, 'bytes' => null];
        }

        $contentType = $this->contentType($response->headers->get('Content-Type'));
        if (! $this->isJsonContentType($contentType)) {
            return ['body' => ['omitted' => true, 'reason' => 'non-JSON response'], 'truncated' => false, 'bytes' => null];
        }

        $raw = $response->getContent();
        if (! is_string($raw)) {
            return ['body' => ['omitted' => true, 'reason' => 'unavailable response body'], 'truncated' => false, 'bytes' => null];
        }

        $bytes = strlen($raw);
        if ($bytes > $maxBytes) {
            return [
                'body' => ['omitted' => true, 'reason' => 'body exceeded configured limit', 'limit_bytes' => $maxBytes],
                'truncated' => true,
                'bytes' => $bytes,
            ];
        }

        $bounded = $this->boundedSanitizedData($this->decodeBody($raw, $contentType), $maxBytes);

        return ['body' => $bounded['value'], 'truncated' => $bounded['truncated'], 'bytes' => $bytes];
    }

    private function isJsonContentType(?string $contentType): bool
    {
        return $contentType === 'application/json' || ($contentType !== null && str_ends_with($contentType, '+json'));
    }

    private function decodeBody(string $raw, ?string $contentType): mixed
    {
        if ($raw === '') {
            return null;
        }

        if ($this->isJsonContentType($contentType)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return mb_substr($raw, 0, 1000);
    }

    /** Bound sanitized metadata too, since query strings can be arbitrarily large. */
    private function boundedSanitizedData(mixed $value, int $maxBytes): array
    {
        $sanitized = $this->sanitizeData($value);
        $encoded = json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if (is_string($encoded) && strlen($encoded) > $maxBytes) {
            return [
                'value' => ['omitted' => true, 'reason' => 'sanitized data exceeded configured limit', 'limit_bytes' => $maxBytes],
                'truncated' => true,
            ];
        }

        return ['value' => $sanitized, 'truncated' => false];
    }

    private function sanitizeData(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= 8) {
            return '[max depth]';
        }

        if (is_array($value)) {
            $clean = [];
            $count = 0;
            foreach ($value as $key => $item) {
                if (++$count > 100) {
                    $clean['_truncated_items'] = true;
                    break;
                }
                $keyString = (string) $key;
                if ($this->isSensitiveKey($keyString)) {
                    $clean[$key] = '[REDACTED]';
                } else {
                    $clean[$key] = $this->sanitizeData($item, $depth + 1);
                }
            }

            return $clean;
        }

        if (is_object($value)) {
            return $this->sanitizeData((array) $value, $depth + 1);
        }

        if (is_string($value)) {
            if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $value)
                || preg_match('/^Bearer\s+\S+/i', trim($value))
                || preg_match('/^[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}$/', $value)) {
                return '[REDACTED]';
            }

            return mb_substr($value, 0, 1000);
        }

        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return $value;
        }

        return '[unsupported value]';
    }

    private function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match(
            '/password|passwd|pwd|authorization|bearer|token|secret|api[_-]?key|client[_-]?secret|(^|[_-])code($|[_-])|verificationcode|otp|one[_-]?time|credential|cookie|session|payment|card|cvv|cvc|iban|bank|email|phone|address|birth|date[_-]?of[_-]?birth|full[_-]?name|first[_-]?name|last[_-]?name|display[_-]?name|username|search|keyword|(^|[_-])query($|[_-])|^q$|(^|[_-])name($|[_-])/i',
            $key,
        );
    }
}
