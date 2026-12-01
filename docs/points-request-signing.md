# Signing requests to the Dot Points API (version 2)

Every server-to-server call to Dot.Dopemine's points API (`/api/ingest/contributions` and `/api/points/*`) is signed
by the calling platform's server with that platform's own secret (`DOPEMINE_INGEST_SECRET_<PLATFORM>` here, the
matching secret on the platform). Version 2 replaces the original scheme (EA-1, finding S-01): a signature now covers
the whole request and can be used once.

## Headers

| Header | Value |
| --- | --- |
| `X-InfoDot-Signature-Version` | `2` |
| `X-InfoDot-Timestamp` | Unix seconds; must be within `POINTS_INGEST_TOLERANCE` (300 s) of Dopemine's clock |
| `X-InfoDot-Nonce` | 16–64 characters from `A-Z a-z 0-9 _ -`, random per request (32 random characters is right) |
| `X-InfoDot-Signature` | `sha256=` + lowercase hex HMAC-SHA256 of the canonical string below |

## Canonical string

Seven lines joined with `\n` (no trailing newline):

```
v2
{timestamp}
{nonce}
{HTTP method, upper case}
{path as sent, without the query string, e.g. /api/points/redemptions}
{canonical query}
{lowercase hex SHA-256 of the raw body; for an empty body, of the empty string}
```

The canonical query is the query parameters sorted by name (byte order, nested arrays sorted too) and encoded with
RFC 3986, exactly PHP's `http_build_query($sorted, '', '&', PHP_QUERY_RFC3986)`. No query gives an empty line.
`App\Services\Points\IngestSignature::canonicalV2()` is the reference implementation.

## What Dopemine checks

1. The HMAC matches for one configured platform secret (constant-time compare).
2. The timestamp is fresh.
3. The nonce has not been seen from that platform within the window (a replay gets `401 invalid_signature`).
4. The platform holds the capability the endpoint needs (`config/points.php` `ingest.capabilities`), otherwise
   `403 forbidden_capability`:

| Capability | Endpoints |
| --- | --- |
| `award` | `POST /api/ingest/contributions` |
| `spend` | `POST /api/points/redemptions` |
| `read` | `GET /api/points/{uuid}`, `GET /api/points/rewards`, `GET /api/points/redemptions` |
| `pull` | `/api/points/expiry-warnings`, `/api/points/digests` and their `…/result` reports |

## Retries

A retry is a new request: new timestamp, new nonce, new signature. The idempotency keys in the bodies (event id,
redemption `idempotency_key`) are what make a retry safe, not the signature.

## Migration from version 1

Version 1 (`HMAC("{timestamp}.{raw body}")`, no version header) is accepted while `POINTS_SIGNATURE_ACCEPT_V1` is
true (the default during the migration). Once every platform sends version 2, set it to `false` on the host (or the
code default is changed to `false` in a later release), after which a v1 request gets `401`.
