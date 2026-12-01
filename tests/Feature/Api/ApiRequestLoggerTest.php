<?php

namespace Tests\Feature\Api;

use App\Logging\PrettyApiJsonFormatter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ApiRequestLoggerTest extends TestCase
{
    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = storage_path('framework/testing/api-request-logger.log');
        @unlink($this->logPath);
        config([
            'api-logging.enabled' => true,
            'api-logging.level' => 'debug',
            'api-logging.bodies' => true,
            'api-logging.max_body_bytes' => 512,
            'api-logging.exclude_paths' => [],
            'logging.channels.apiDaily' => [
                'driver' => 'single',
                'path' => $this->logPath,
                'level' => 'debug',
                'replace_placeholders' => false,
            ],
        ]);
        app('log')->forgetChannel('apiDaily');

        Route::get('/api/logger/success', fn () => response()->json(['ok' => true]));
        Route::post('/api/logger/created', fn () => response()->json(['id' => 7], 201));
        Route::post('/api/logger/validation', function () {
            request()->validate(['password' => ['required']]);

            return response()->json(['ok' => true]);
        });
        Route::get('/api/logger/unauthorized', fn () => abort(401));
        Route::get('/api/logger/auth-required', fn () => response()->json(['ok' => true]))
            ->middleware('auth:sanctum');
        Route::get('/api/logger/forbidden', fn () => abort(403));
        Route::get('/api/logger/throttled', fn () => response()->json(['ok' => true]))
            ->middleware('throttle:1,1')->name('logger.throttled');
        Route::get('/api/logger/too-many', fn () => response()->json(['message' => 'limited'], 429));
        Route::get('/api/logger/server-error', fn () => throw new \RuntimeException('test failure'));
        Route::post('/api/logger/echo', fn () => response()->json(request()->all()));
        Route::post('/api/logger/upload', fn () => response()->json(['ok' => true]));
        Route::get('/api/logger/binary', fn () => response('not for capture', 200, ['Content-Type' => 'application/octet-stream']));
        Route::get('/api/logger/excluded', fn () => response()->json(['ok' => true]));
        Route::get('/logger/web', fn () => response('web route'));
    }

    protected function tearDown(): void
    {
        @unlink($this->logPath);
        parent::tearDown();
    }

    public function test_it_logs_successful_and_created_requests_once_with_safe_metadata(): void
    {
        $this->withHeaders(['X-Request-ID' => 'request-123'])->getJson('/api/logger/success')->assertOk();
        $this->postJson('/api/logger/created')->assertCreated();

        $log = $this->logContents();
        $this->assertSame(2, substr_count($log, 'testing.INFO: api.request.completed'));
        $this->assertStringContainsString('"path":"api/logger/success"', $log);
        $this->assertStringContainsString('"status":201', $log);
        $this->assertStringContainsString('"duration_ms":', $log);
        foreach ([
            '"request_content_type"', '"response_content_type"', '"request_headers"',
            '"log_level"', '"event"', '"timestamp"', '"request_id"',
            '"request_body_truncated"', '"request_body_bytes"', '"has_uploaded_files"',
            '"response_body_truncated"', '"response_body_bytes"',
        ] as $removedField) {
            $this->assertStringNotContainsString($removedField, $log);
        }
    }

    public function test_it_logs_validation_authentication_authorization_not_found_throttle_and_server_errors(): void
    {
        $this->postJson('/api/logger/validation')->assertUnprocessable();
        $this->getJson('/api/logger/unauthorized')->assertUnauthorized();
        $this->getJson('/api/logger/auth-required')->assertUnauthorized();
        $this->getJson('/api/logger/forbidden')->assertForbidden();
        $this->getJson('/api/logger/missing')->assertNotFound();
        $this->getJson('/api/logger/throttled')->assertOk();
        $this->getJson('/api/logger/throttled')->assertTooManyRequests();
        $this->getJson('/api/logger/too-many')->assertTooManyRequests();
        $this->getJson('/api/logger/server-error')->assertInternalServerError();

        $log = $this->logContents();
        foreach ([422, 401, 403, 404, 200, 429, 500] as $status) {
            $this->assertStringContainsString('"status":'.$status, $log);
        }
        $this->assertSame(9, substr_count($log, 'testing.ERROR: api.request.completed')
            + substr_count($log, 'testing.WARNING: api.request.completed')
            + substr_count($log, 'testing.INFO: api.request.completed'));
    }

    public function test_it_redacts_sensitive_request_and_response_fields_and_query_values(): void
    {
        Route::get('/api/logger/response-secrets', fn () => response()->json([
            'access_token' => 'REAL_RESPONSE_CREDENTIAL_VALUE',
            'verificationCode' => 'RESPONSE_CODE_SECRET',
            'profile' => ['email' => 'person@example.test', 'display' => 'safe'],
        ]));

        $this->withHeaders(['Authorization' => 'Bearer REAL_AUTHORIZATION_HEADER_SECRET'])
            ->postJson('/api/logger/echo?api_key=query-secret&filter=active', [
                'password' => 'request-secret',
                'code' => 'REQUEST_CODE_SECRET',
                'user' => ['email' => 'person@example.test', 'name' => 'Private Name', 'role' => 'player'],
            ])->assertOk();
        $this->post('/api/logger/echo', ['password' => 'FORM_SECRET_VALUE'])->assertOk();
        $this->getJson('/api/logger/response-secrets')->assertOk();

        $log = $this->logContents();
        foreach (['request-secret', 'query-secret', 'REAL_RESPONSE_CREDENTIAL_VALUE', 'person@example.test', 'Private Name', 'REAL_AUTHORIZATION_HEADER_SECRET', 'FORM_SECRET_VALUE', 'RESPONSE_CODE_SECRET', 'REQUEST_CODE_SECRET'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('[REDACTED]', $log);
        $this->assertStringContainsString('"filter":"active"', $log);
    }

    public function test_login_request_is_omitted_but_sanitized_response_is_logged(): void
    {
        Route::post('/api/auth/login', fn () => response()->json([
            'message' => 'Login successful',
            'token' => 'AUTHENTICATION_TEST_TOKEN',
            'user' => ['email' => 'private-login@example.test', 'name' => 'Login User'],
        ]));

        $this->postJson('/api/auth/login', [
            'email' => 'private-login@example.test',
            'password' => 'LOGIN_PASSWORD_TEST_VALUE',
        ])->assertOk();

        $log = $this->logContents();
        $this->assertStringContainsString('"method":"POST"', $log);
        $this->assertStringContainsString('"status":200', $log);
        $this->assertSame(1, substr_count($log, '"reason":"sensitive endpoint"'));
        $this->assertStringContainsString('"message":"', $log);
        $this->assertStringContainsString('"user":', $log);
        foreach (['AUTHENTICATION_TEST_TOKEN', 'private-login@example.test', 'LOGIN_PASSWORD_TEST_VALUE', 'Login User'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('[REDACTED]', $log);
    }

    public function test_large_json_bodies_are_omitted_with_a_truncation_marker(): void
    {
        $this->postJson('/api/logger/echo', ['note' => str_repeat('x', 800)])->assertOk();

        $log = $this->logContents();
        $this->assertStringNotContainsString('"request_body_truncated"', $log);
        $this->assertStringContainsString('body exceeded configured limit', $log);
        $this->assertStringNotContainsString(str_repeat('x', 100), $log);
    }

    public function test_oversized_query_metadata_is_bounded(): void
    {
        $this->getJson('/api/logger/success?filter='.str_repeat('z', 800))->assertOk();

        $log = $this->logContents();
        $this->assertStringContainsString('"query_truncated":true', $log);
        $this->assertStringContainsString('sanitized data exceeded configured limit', $log);
        $this->assertStringNotContainsString(str_repeat('z', 100), $log);
    }

    public function test_uploads_and_non_text_responses_are_not_captured(): void
    {
        $this->post('/api/logger/upload', ['file' => UploadedFile::fake()->create('private.txt', 1, 'text/plain')])
            ->assertOk();
        $this->get('/api/logger/binary')->assertOk();

        $log = $this->logContents();
        $this->assertStringContainsString('file or multipart request', $log);
        $this->assertStringContainsString('non-JSON response', $log);
        $this->assertStringNotContainsString('private.txt', $log);
    }

    public function test_excluded_paths_disabled_logging_and_unrelated_web_pages_are_not_logged(): void
    {
        config(['api-logging.exclude_paths' => ['api/logger/excluded']]);
        $this->getJson('/api/logger/excluded')->assertOk();
        $this->get('/logger/web')->assertOk();
        $this->assertFileDoesNotExist($this->logPath);

        config(['api-logging.enabled' => false]);
        $this->getJson('/api/logger/success')->assertOk();
        $this->assertFileDoesNotExist($this->logPath);
    }

    public function test_logger_channel_failure_does_not_change_the_api_response(): void
    {
        config(['api-logging.enabled' => true]);
        config(['logging.channels.apiDaily.path' => '/proc/api-logger-cannot-write/laravel.log']);
        app('log')->forgetChannel('apiDaily');

        $this->getJson('/api/logger/success')->assertOk()->assertExactJson(['ok' => true]);
    }

    public function test_webhook_style_binary_file_responses_are_skipped(): void
    {
        $file = storage_path('framework/testing/api-logger-payload.bin');
        file_put_contents($file, "\x00\x01secret");
        try {
            Route::get('/api/logger/file', fn () => new BinaryFileResponse($file));
            $this->get('/api/logger/file')->assertOk();
            $this->assertStringContainsString('streamed or file response', $this->logContents());
            $this->assertStringNotContainsString('secret', $this->logContents());
        } finally {
            @unlink($file);
        }
    }

    public function test_api_log_formatter_writes_readable_pretty_json_records(): void
    {
        $record = new LogRecord(
            new \DateTimeImmutable('2026-10-30T12:00:00+00:00'),
            'apiDaily',
            Level::Info,
            'api.request.completed',
            ['method' => 'GET', 'status' => 200],
        );

        $formatted = (new PrettyApiJsonFormatter)->format($record);
        $decoded = json_decode(trim($formatted), true);

        $this->assertArrayNotHasKey('log_level', $decoded);
        $this->assertArrayNotHasKey('event', $decoded);
        $this->assertSame('GET', $decoded['method']);
        $this->assertSame(200, $decoded['status']);
        $this->assertStringContainsString("\n    \"method\"", $formatted);
        $this->assertStringEndsWith("\n\n", $formatted);
    }

    private function logContents(): string
    {
        clearstatcache(true, $this->logPath);

        return is_file($this->logPath) ? file_get_contents($this->logPath) : '';
    }
}
