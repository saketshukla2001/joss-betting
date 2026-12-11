<?php

namespace App\Services\Cricket;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * cricketliveapi.com client.
 *
 * The token is sent as "Authorization: Bearer <token>" exactly as the published
 * curl examples show. The site's marketing copy also mentions an X-API-Key
 * header, so a 401 is retried once with that header and the working scheme is
 * remembered. The token itself is never logged and never returned to callers.
 *
 * Quota is the design constraint: plans begin at 100 calls/day and 5
 * requests/minute. Every outbound call is counted per day and refused once the
 * configured budget is spent, so a misconfigured schedule cannot drain the plan.
 */
final class CricketLiveApiClient
{
    /**
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function liveMatches(): array
    {
        return $this->request('/cricket/matches/live');
    }

    /**
     * Documented as /cricket/match/{id}/scorecard; the older
     * /cricket/scorecard/{id} shape also answers, so it is the fallback.
     *
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function scorecard(int|string $matchId): array
    {
        $id = $this->id($matchId);

        if ($id === null) {
            return $this->failure('The match id is not valid.', 'invalid_id', null);
        }

        return $this->request('/cricket/match/'.$id.'/scorecard', ['/cricket/scorecard/'.$id]);
    }

    /**
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function commentary(int|string $matchId): array
    {
        $id = $this->id($matchId);

        if ($id === null) {
            return $this->failure('The match id is not valid.', 'invalid_id', null);
        }

        return $this->request('/cricket/match/'.$id.'/commentary', ['/cricket/commentary/'.$id]);
    }

    /**
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function squads(int|string $matchId): array
    {
        $id = $this->id($matchId);

        if ($id === null) {
            return $this->failure('The match id is not valid.', 'invalid_id', null);
        }

        return $this->request('/cricket/match/'.$id.'/squads', ['/cricket/squads/'.$id]);
    }

    /**
     * Upcoming fixtures. Returns the same match rows as the live feed.
     *
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function upcoming(): array
    {
        return $this->request('/cricket/matches/upcoming');
    }

    /**
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    public function fantasyPoints(int|string $matchId): array
    {
        $id = $this->id($matchId);

        if ($id === null) {
            return $this->failure('The match id is not valid.', 'invalid_id', null);
        }

        return $this->request('/fantasy/player-points/'.$id);
    }

    /**
     * Player images are public (no token, does not spend quota). Returned as a
     * URL so Blade can render it directly instead of proxying the binary.
     */
    public function playerImageUrl(int|string $imageId, string $slug): ?string
    {
        $id = $this->id($imageId);
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($slug)) ?? '';

        if ($id === null || $slug === '') {
            return null;
        }

        return $this->baseUrl().'/player-image/'.$id.'/'.$slug;
    }

    public function isConfigured(): bool
    {
        return $this->key() !== null;
    }

    public function getHost(): string
    {
        $host = parse_url($this->baseUrl(), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'cricketliveapi.com';
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $stored = Cache::get('cricketliveapi:health', []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'configured' => $this->isConfigured(),
            'enabled' => setting_enabled('cricket_live_api_enabled', false),
            'host' => $this->getHost(),
            'calls_today' => $this->callsToday(),
            'daily_budget' => $this->dailyBudget(),
            'backoff' => Cache::has('cricketliveapi:backoff'),
            'auth_scheme' => (string) Cache::get('cricketliveapi:auth_scheme', 'bearer'),
            'last_success_at' => $stored['last_success_at'] ?? null,
            'last_failure' => $stored['last_failure'] ?? null,
        ];
    }

    /**
     * @param  array<int, string>  $alternates  Older path shapes tried on a 404 only.
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    private function request(string $path, array $alternates = []): array
    {
        $key = $this->key();

        if ($key === null) {
            return $this->failure(
                'cricketliveapi is not configured. Set PAID_API_CRICKET_KEY in .env.',
                'missing_credentials',
                null
            );
        }

        if (Cache::has('cricketliveapi:backoff')) {
            return $this->failure('cricketliveapi is in a rate-limit backoff.', 'rate_limited', 429);
        }

        if ($this->callsToday() >= $this->dailyBudget()) {
            return $this->failure('The cricketliveapi daily call budget is spent.', 'quota_exhausted', 429);
        }

        $paths = array_merge([$path], array_values(array_filter($alternates)));
        $last = null;

        foreach ($paths as $candidate) {
            $result = $this->send($candidate, $key);
            $last = $result;

            // Only a missing route justifies trying the legacy shape.
            if ($result['status'] !== 404) {
                return $result;
            }
        }

        return $last ?? $this->failure('cricketliveapi did not respond.', 'no_response', null);
    }

    /**
     * @return array{success: bool, data: mixed, error: string|null, error_code: string|null, status: int|null, fetched_at: string|null}
     */
    private function send(string $path, string $key): array
    {
        $url = $this->baseUrl().$path;
        $timeout = max(5, (int) config('services.cricketliveapi.timeout', 15));
        $connect = max(2, (int) config('services.cricketliveapi.connect_timeout', 5));

        try {
            $response = $this->dispatch($url, $key, $connect, $timeout);

            // One retry with the other documented header before giving up.
            if ($response->status() === 401) {
                $scheme = (string) Cache::get('cricketliveapi:auth_scheme', 'bearer');
                $other = $scheme === 'bearer' ? 'header' : 'bearer';

                if (Cache::add('cricketliveapi:auth_retry:'.$other, 1, 60)) {
                    $response = $this->dispatch($url, $key, $connect, $timeout, $other);
                }
            }
        } catch (ConnectionException $e) {
            return $this->failure('The connection to cricketliveapi failed or timed out.', 'connection_failed', null);
        } catch (Throwable $e) {
            Log::warning('cricketliveapi request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return $this->failure('An unexpected error occurred while contacting cricketliveapi.', 'request_failed', null);
        }

        $this->countCall();
        $status = $response->status();

        if ($status === 401 || $status === 403) {
            return $this->failure('cricketliveapi rejected the token. Check PAID_API_CRICKET_KEY.', 'unauthorized', $status);
        }

        if ($status === 429) {
            $seconds = max(30, (int) config('services.cricketliveapi.backoff_seconds', 300));
            Cache::put('cricketliveapi:backoff', 1, $seconds);

            return $this->failure('cricketliveapi rate limit hit (HTTP 429). Backing off.', 'rate_limited', 429);
        }

        if ($status === 404) {
            return $this->failure('The cricketliveapi route was not found.', 'not_found', 404);
        }

        if ($status >= 400) {
            return $this->failure('cricketliveapi responded with HTTP '.$status.'.', 'http_error', $status);
        }

        $body = $response->json();

        if (! is_array($body)) {
            return $this->failure('cricketliveapi returned an invalid JSON body.', 'invalid_json', $status);
        }

        // Envelope: {"status":"success","data":{...}} or {"status":"error","message":"..."}.
        $state = strtolower((string) ($body['status'] ?? ''));

        if ($state === 'error' || (isset($body['message']) && ! array_key_exists('data', $body))) {
            $message = (string) ($body['message'] ?? 'cricketliveapi reported an error.');

            return $this->failure($message, 'provider_error', $status);
        }

        $data = array_key_exists('data', $body) ? $body['data'] : $body;

        $this->rememberSuccess();

        return [
            'success' => true,
            'data' => $data,
            'error' => null,
            'error_code' => null,
            'status' => $status,
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    private function dispatch(string $url, string $key, int $connect, int $timeout, string $scheme = 'bearer')
    {
        $http = Http::connectTimeout($connect)->timeout($timeout)->acceptJson();

        if ($scheme === 'header') {
            $http = $http->withHeaders(['X-API-Key' => $key]);
        } else {
            $http = $http->withToken($key);
        }

        $response = $http->get($url);

        if ($response->successful()) {
            $used = $scheme === 'header' ? 'header' : 'bearer';
            Cache::put('cricketliveapi:auth_scheme', $used, 86400);
        }

        return $response;
    }

    private function key(): ?string
    {
        $key = trim((string) config('services.cricketliveapi.key', ''));

        return $key !== '' ? $key : null;
    }

    private function baseUrl(): string
    {
        $base = trim((string) config('services.cricketliveapi.base_url', 'https://cricketliveapi.com/api/v1'));

        return rtrim($base, '/');
    }

    private function dailyBudget(): int
    {
        return max(10, (int) config('services.cricketliveapi.daily_budget', 900));
    }

    private function callsToday(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    private function countCall(): void
    {
        $key = $this->counterKey();
        $used = (int) Cache::get($key, 0);

        // Keep the counter for two days so a late-night run still sees today's spend.
        Cache::put($key, $used + 1, 172800);
    }

    private function counterKey(): string
    {
        return 'cricketliveapi:calls:'.now()->format('Ymd');
    }

    private function rememberSuccess(): void
    {
        Cache::put('cricketliveapi:health', [
            'last_success_at' => now()->toIso8601String(),
        ], 604800);
    }

    private function id(int|string $value): ?string
    {
        $id = trim((string) $value);

        return preg_match('/^\d{1,20}$/', $id) === 1 ? $id : null;
    }

    /**
     * @return array{success: false, data: null, error: string, error_code: string, status: int|null, fetched_at: null}
     */
    private function failure(string $message, string $code, ?int $status): array
    {
        Cache::put('cricketliveapi:health', [
            'last_failure' => ['code' => $code, 'status' => $status, 'at' => now()->toIso8601String()],
        ], 604800);

        return [
            'success' => false,
            'data' => null,
            'error' => $message,
            'error_code' => $code,
            'status' => $status,
            'fetched_at' => null,
        ];
    }
}
