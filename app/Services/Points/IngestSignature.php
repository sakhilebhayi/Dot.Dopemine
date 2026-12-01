<?php

namespace App\Services\Points;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Verifies the signature a platform's server puts on every call to the points API.
 *
 * Version 2 (EA-1, `X-InfoDot-Signature-Version: 2`) signs the whole request, so a signature is only good for the one
 * request it was made for:
 *
 *     v2\n{timestamp}\n{nonce}\n{METHOD}\n{path}\n{canonical query}\n{sha256 hex of the raw body}
 *
 * with HMAC-SHA256 and the platform's secret, inside the tolerance window, and each nonce is accepted once per
 * platform (a replay inside the window is refused). The canonical query is the query parameters sorted by name and
 * encoded with RFC 3986 (see canonicalQuery()).
 *
 * Version 1 (`{timestamp}.{raw body}`, no method, path, query or nonce) is accepted only while
 * `points.ingest.accept_v1` is true, for the migration window while InfoDot moves to v2.
 */
class IngestSignature
{
    public const VERSION_HEADER = 'X-InfoDot-Signature-Version';

    public const NONCE_HEADER = 'X-InfoDot-Nonce';

    /** Whether the request is signed with this secret (any accepted version). Consumes the v2 nonce when it is. */
    public static function valid(Request $request, string $secret, string $platform = 'default'): bool
    {
        if ($request->header(self::VERSION_HEADER) === '2') {
            return self::validV2($request, $secret, $platform);
        }

        return (bool) config('points.ingest.accept_v1', true) && self::validV1($request, $secret);
    }

    /** The canonical string a v2 signature covers. Public so tests and the reference client sign exactly the same thing. */
    public static function canonicalV2(string $timestamp, string $nonce, string $method, string $path, array $query, string $body): string
    {
        return implode("\n", ['v2', $timestamp, $nonce, strtoupper($method), $path, self::canonicalQuery($query), hash('sha256', $body)]);
    }

    /** @param  array<array-key, mixed>  $query */
    public static function canonicalQuery(array $query): string
    {
        $sort = function (array &$value) use (&$sort): void {
            ksort($value, SORT_STRING);
            foreach ($value as &$child) {
                if (is_array($child)) {
                    $sort($child);
                }
            }
        };
        $sort($query);

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function validV2(Request $request, string $secret, string $platform): bool
    {
        $timestamp = (string) $request->header('X-InfoDot-Timestamp');
        $nonce = (string) $request->header(self::NONCE_HEADER);
        $signature = (string) $request->header('X-InfoDot-Signature');
        $path = strtok($request->getRequestUri(), '?') ?: '/';

        $key = $secret !== '' ? $secret : hash('sha256', 'dopemine-ingest-unconfigured-platform');
        $expected = 'sha256='.hash_hmac('sha256', self::canonicalV2($timestamp, $nonce, $request->getMethod(), $path, $request->query(), $request->getContent()), $key);
        $given = str_starts_with($signature, 'sha256=') ? $signature : 'sha256='.$signature;

        $wellFormed = ctype_digit($timestamp) && preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) === 1;

        if (! hash_equals($expected, $given) || ! $wellFormed || $secret === '' || ! self::fresh((int) $timestamp)) {
            return false;
        }

        // First use of this nonce wins; any later request carrying it (a replay) is refused for the whole window.
        $tolerance = (int) config('points.ingest.tolerance', 300);
        $fresh = Cache::add('points:nonce:'.$platform.':'.$nonce, 1, now()->addSeconds(2 * $tolerance + 60));

        self::sweepExpiredNonces();

        return $fresh;
    }

    /**
     * The database cache store only deletes an expired row when something reads it again, and a nonce is never read
     * again, so without this the cache table would grow by one row per request for ever. About one request in a
     * hundred clears the expired nonce rows. Other cache stores expire keys themselves.
     */
    private static function sweepExpiredNonces(): void
    {
        $store = (string) config('cache.default');

        if (config("cache.stores.{$store}.driver") !== 'database' || random_int(1, max(1, (int) config('points.ingest.nonce_sweep_odds', 100))) !== 1) {
            return;
        }

        $prefix = (string) config('cache.prefix', '');

        $start = $prefix.'points:nonce:';
        $table = DB::connection(config("cache.stores.{$store}.connection"))->table((string) config("cache.stores.{$store}.table", 'cache'));

        $table->whereRaw('substr('.$table->getGrammar()->wrap('key').', 1, ?) = ?', [strlen($start), $start])
            ->where('expiration', '<', now()->timestamp)
            ->delete();
    }

    private static function validV1(Request $request, string $secret): bool
    {
        $timestamp = (int) $request->header('X-InfoDot-Timestamp');
        $signature = (string) $request->header('X-InfoDot-Signature');

        // Always do the HMAC, even for an unconfigured platform, so a missing secret costs the same as a wrong signature.
        $key = $secret !== '' ? $secret : hash('sha256', 'dopemine-ingest-unconfigured-platform');
        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $key);
        $given = str_starts_with($signature, 'sha256=') ? $signature : 'sha256='.$signature;

        return hash_equals($expected, $given) && $timestamp !== 0 && self::fresh($timestamp) && $secret !== '';
    }

    private static function fresh(int $timestamp): bool
    {
        return $timestamp !== 0 && abs(now()->timestamp - $timestamp) <= (int) config('points.ingest.tolerance', 300);
    }
}
