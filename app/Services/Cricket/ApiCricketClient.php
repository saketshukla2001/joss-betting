<?php

namespace App\Services\Cricket;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * API-Cricket v2 client. The key is sent only as the documented APIkey query
 * parameter and is never written to logs or returned to callers.
 */
final class ApiCricketClient
{
    public function isConfigured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * @return array{success: bool, result: mixed, error: string|null, error_code: string|null, status: int|null}
     */
    public function livescore(?string $leagueKey = null, ?string $matchKey = null): array
    {
        return $this->call('get_livescore', array_filter([
            'league_key' => $leagueKey,
            'match_key' => $matchKey,
        ], fn ($value) => is_string($value) && $value !== ''));
    }

    /**
     * @return array{success: bool, result: mixed, error: string|null, error_code: string|null, status: int|null}
     */
    public function events(string $dateStart, string $dateStop, ?string $leagueKey = null, ?string $eventKey = null): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStop)) {
            return $this->failure('The event dates are not valid.', 'invalid_dates', null);
        }

        return $this->call('get_events', array_filter([
            'date_start' => $dateStart,
            'date_stop' => $dateStop,
            'league_key' => $leagueKey,
            'event_key' => $eventKey,
        ], fn ($value) => is_string($value) && $value !== ''));
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $stored = Cache::get('api-cricket:health', []);

        return [
            'configured' => $this->isConfigured(),
            'enabled' => setting_enabled('cricket_api_cricket_enabled', true),
            'rate_limits' => (int) ($stored['rate_limits'] ?? 0),
            'last_success_at' => $stored['last_success_at'] ?? null,
            'last_failure' => $stored['last_failure'] ?? null,
        ];
    }

    /**
     * @param  array<string, string>  $params
     * @return array{success: bool, result: mixed, error: string|null, error_code: string|null, status: int|null}
     */
    private function call(string $method, array $params): array
    {
        $key = $this->key();

        if ($key === null) {
            return $this->failure('API-Cricket is not configured.', 'missing_credentials', null);
        }

        if (Cache::has('api-cricket:backoff')) {
            return $this->failure('API-Cricket is in a rate-limit backoff.', 'rate_limited', 429);
        }

        $query = ['method' => $method, 'APIkey' => $key] + $params;
        $base = rtrim((string) config('services.api_cricket.base_url', 'https://apiv2.api-cricket.com/cricket/'), '/').'/';
        $timeout = max(5, (int) config('services.api_cricket.timeout', 30));
        $connect = max(2, (int) config('services.api_cricket.connect_timeout', 5));

        try {
            $response = Http::connectTimeout($connect)
                ->timeout($timeout)
                ->acceptJson()
                ->get($base, $query);
        } catch (ConnectionException) {
            $this->rememberFailure(null, 'timeout');

            return $this->failure('API-Cricket did not respond before the timeout.', 'timeout', null);
        } catch (Throwable) {
            $this->rememberFailure(null, 'connection_failed');

            return $this->failure('API-Cricket could not be reached.', 'connection_failed', null);
        }

        $status = $response->status();

        if ($status === 429) {
            Cache::put('api-cricket:backoff', 1, max(60, (int) config('services.api_cricket.backoff_seconds', 300)));
            $this->rememberFailure(429, 'rate_limited');
            Log::warning('API-Cricket rate limit', ['method' => $method, 'status' => 429]);

            return $this->failure('API-Cricket rate limit reached.', 'rate_limited', 429);
        }

        if ($status === 408 || $status === 504) {
            $this->rememberFailure($status, 'timeout');

            return $this->failure('API-Cricket did not respond before the timeout.', 'timeout', $status);
        }

        if ($status < 200 || $status >= 300) {
            $this->rememberFailure($status, 'http_error');
            Log::warning('API-Cricket request failed', ['method' => $method, 'status' => $status]);

            return $this->failure('API-Cricket returned an error response.', 'http_error', $status);
        }

        $body = $response->json();

        if (! is_array($body) || (int) ($body['success'] ?? 0) !== 1 || ! array_key_exists('result', $body)) {
            $this->rememberFailure($status, 'invalid_response');

            return $this->failure('API-Cricket returned an unexpected payload.', 'invalid_response', $status);
        }

        $this->rememberSuccess();

        return [
            'success' => true,
            'result' => $body['result'],
            'error' => null,
            'error_code' => null,
            'status' => $status,
        ];
    }

    private function key(): ?string
    {
        $key = config('services.api_cricket.key');

        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);

        return $key === '' ? null : $key;
    }

    private function rememberSuccess(): void
    {
        $stored = Cache::get('api-cricket:health', []);
        $stored = is_array($stored) ? $stored : [];
        $stored['last_success_at'] = now()->toIso8601String();
        $stored['last_failure'] = null;
        Cache::put('api-cricket:health', $stored, 86400);
    }

    private function rememberFailure(?int $status, string $code): void
    {
        $stored = Cache::get('api-cricket:health', []);
        $stored = is_array($stored) ? $stored : [];
        $stored['last_failure'] = [
            'status' => $status,
            'code' => $code,
            'at' => now()->toIso8601String(),
        ];

        if ($code === 'rate_limited') {
            $stored['rate_limits'] = (int) ($stored['rate_limits'] ?? 0) + 1;
        }

        Cache::put('api-cricket:health', $stored, 86400);
    }

    /**
     * @return array{success: bool, result: mixed, error: string|null, error_code: string|null, status: int|null}
     */
    private function failure(string $message, string $code, ?int $status): array
    {
        return [
            'success' => false,
            'result' => null,
            'error' => $message,
            'error_code' => $code,
            'status' => $status,
        ];
    }
}
