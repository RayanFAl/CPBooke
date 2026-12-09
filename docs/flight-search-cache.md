# Flight Search Cache — booke.ly API Contract

> **Status:** Locked (2026-12-06)  
> **Consumers:** Flutter `booknow-_mobile_app`, CPBooke backend  
> **Host:** `https://booke.ly/api/v1`  
> **Auth:** Bearer (Sanctum / same as other customer APIs)  
> **Envelope:** `{ success, message?, data, meta? }` — same as CPBooke `ApiResponse`

## Goals

| Layer | TTL / rule |
|---|---|
| **Display cache** | Up to **6 hours** (`FLIGHT_SEARCH_CACHE_TTL_SECONDS=21600`) — return cards immediately (kill the ~37s cold search) |
| **SWR refresh** | When age ≥ **1 hour** (`FLIGHT_SEARCH_CACHE_FRESH_SECONDS`), status is `stale`; if `FLIGHT_SEARCH_CACHE_SWR_ENABLED=true`, return cache + `refreshing: true` and refresh agency in background |
| **Booking session** | **Never** select/price on a stale agency `search_uuid`. Always `ensure-session` (or mobile `_refreshStaleOffer`) first |

Mobile keeps `OfferFreshness` as a client-side safety net for mid-flight 410s.

---

## Cache key

Human-readable form (also used by mobile `FlightSearchCacheKey` for OW/RT):

```text
{origin}|{destination}|{date}|{return}|{adults}|{children}|{infants}|{cabin}
```

### Normalization (server MUST apply before hash)

| Field | Rule |
|---|---|
| `origin` / `destination` | Uppercase IATA; multi-airport → sorted comma list (`MJI,TIP`) |
| `date` / `return_date` | `YYYY-MM-DD`; empty string if one-way |
| `adults` | integer ≥ 1 (default 1) |
| `children` / `infants` | integer ≥ 0 (default 0) |
| `cabin_class` | `economy` \| `business` \| `first` \| `all` (lowercase) |

Redis key:

```text
flight_search_cache:v1:{sha256(normalized_key)}
```

Value (JSON):

```json
{
  "cache_key": "MJI|TUN|2026-12-24|2026-12-31|1|0|0|economy",
  "cached_at": "2026-12-06T12:00:00Z",
  "expires_at": "2026-12-06T18:00:00Z",
  "trip_type": "roundtrip",
  "offers": [],
  "refreshing_since": null
}
```

**Out of scope (v1):** multi-city (`mc|…`). Mobile keeps talking to agency for multi-city.

---

## Cache status

| `cache.status` | Meaning | Client action |
|---|---|---|
| `fresh` | Age &lt; 1 hour (`FRESH_SECONDS`) | Render offers; still **do not** select unless `booking.session_usable` |
| `stale` | 1 hour ≤ age &lt; 6 hours (TTL) | Render immediately; expect background refresh when SWR is enabled (`refreshing` may be true) |
| `miss` | No usable cache | Wait for filled response **or** poll `search_id` after `202` |

Constants (backend config, overridable via env):

| Name | Default |
|---|---|
| `FLIGHT_SEARCH_CACHE_TTL_SECONDS` | `21600` (6h display TTL) |
| `FLIGHT_SEARCH_CACHE_FRESH_SECONDS` | `3600` (1h → `fresh`; at/after this → `stale`, SWR may refresh) |
| `FLIGHT_SEARCH_CACHE_SWR_ENABLED` | `true` (background refresh on stale hits) |

> Note: there is **no** separate `FLIGHT_SEARCH_CACHE_SWR_SECONDS`. Stale/SWR threshold is `FRESH_SECONDS`.

---

## 1. Search cache

**`POST /api/v1/flights/search-cache`**

### Request

```json
{
  "origin": "MJI",
  "destination": "TUN",
  "date": "2026-12-24",
  "return_date": "2026-12-31",
  "adults": 1,
  "children": 0,
  "infants": 0,
  "cabin_class": "economy",
  "force_refresh": false
}
```

| Field | Required | Notes |
|---|---|---|
| `origin` | yes | IATA or comma-separated |
| `destination` | yes | IATA or comma-separated |
| `date` | yes | Departure `YYYY-MM-DD` |
| `return_date` | no | If set → round-trip catalog |
| `adults` | no | default 1 |
| `children` | no | default 0 |
| `infants` | no | default 0 |
| `cabin_class` | no | default `all` |
| `force_refresh` | no | Bypass cache; still write new entry |

### Response `200` — hit (fresh or stale)

```json
{
  "success": true,
  "data": {
    "cache": {
      "status": "stale",
      "cache_key": "MJI|TUN|2026-12-24|2026-12-31|1|0|0|economy",
      "cached_at": "2026-12-06T12:00:00Z",
      "expires_at": "2026-12-06T13:00:00Z",
      "refreshing": true,
      "age_seconds": 1200
    },
    "offers": [
      {
        "offer_signature": "8U|801|MJI|TUN|2026-12-24T08:30:00",
        "provider_id": 12,
        "provider_code": "8U",
        "provider_name": "Africana",
        "one_way": false,
        "trip_type": "roundtrip",
        "display": {
          "airline_code": "8U",
          "flight_number": "801",
          "origin": "MJI",
          "destination": "TUN",
          "departure_at": "2026-12-24T08:30:00",
          "arrival_at": "2026-12-24T10:45:00",
          "duration_minutes": 135,
          "stops": 0,
          "cabin": "economy",
          "seats_left": 4,
          "price": {
            "total": "850.00",
            "currency": "LYD",
            "base": "800.00",
            "tax": "50.00"
          },
          "baggage": {
            "cabin": "1×7kg",
            "checked": "1×23kg"
          }
        },
        "itineraries": [],
        "card_payload": {}
      }
    ],
    "booking": {
      "session_usable": false,
      "next": "ensure-session",
      "message": "Call POST /flights/ensure-session before select/price"
    }
  }
}
```

### Response `200` — synchronous miss (agency finished within timeout)

Same shape with `cache.status = "miss"` then rewritten to stored entry; after write treat as `fresh` in subsequent calls. On the miss fill response itself:

- `cache.status`: `"fresh"`
- `cache.cached_at` / `expires_at`: just set
- `booking.session_usable`: **still `false`** for the cached payload (session tokens are stripped before store)

### Response `202` — async miss (default cold path)

Cold miss **must not** block the HTTP request on agency collect (~45–55s).
CPBooke returns `202` immediately, schedules the agency fill via `afterResponse`
(so Redis/DB is written without requiring `queue:work`), and the next
`POST search-cache` is a HIT. Nested console/queue callers (warm, artisan fill)
fill synchronously instead.

Optional poll handle shape:

```json
{
  "success": true,
  "data": {
    "cache": {
      "status": "miss",
      "refreshing": true,
      "search_id": "fsc_01J…",
      "poll_after_ms": 1500
    },
    "offers": [],
    "booking": {
      "session_usable": false,
      "next": "poll"
    }
  }
}
```

**`GET /api/v1/flights/search-cache/{search_id}`** — poll until `200` with offers or `404`/`410` if expired job.

Mobile v1 treats `202` / empty `offers` as a soft miss and starts agency immediately; the background job still warms Redis for the next search.

### Offer card rules

1. **Display only** — no live agency `search_uuid` / select token that could be used for booking.
2. Every offer MUST include stable `offer_signature` for remap:
   - Prefer segment form matching mobile share:  
     `{carrier}|{flightNumber}|{origin}|{dest}|{departureAt}`
   - Round-trip / fare rows may use richer ids; include `card_payload.offer_id` when known so `ensure-session` can prefer `oid:{provider_id}|{offer_id}`.
3. `card_payload` = raw Booknow-shaped JSON the app already maps via `FlightOffer.fromBooknowSearchResult` / `fromBooknowRoundtripOffer`, **with session fields nulled**.
4. Prices in cache are **indicative**. Final price comes from `price` after `ensure-session`.

### Guarantees

- `booking.session_usable` is **always `false`** on search-cache responses.
- Cached offers never authorize `POST /flights/select` against agency.
- Idempotent for identical normalized keys (safe to retry).

### Errors

| HTTP | `code` | When |
|---|---|---|
| 401 | `unauthenticated` | Missing/invalid token |
| 422 | `validation_failed` | Bad IATA/dates/pax |
| 502 / 503 | `provider_unavailable` | Agency down on miss with no cache |
| 504 | `provider_timeout` | Miss + timeout and no `202` path |

---

## 2. Ensure booking session

**`POST /api/v1/flights/ensure-session`**

Creates a **new** agency search session and remaps the chosen display offer (and optionally siblings) onto live booking tokens.

### Request

```json
{
  "origin": "MJI",
  "destination": "TUN",
  "date": "2026-12-24",
  "return_date": "2026-12-31",
  "adults": 1,
  "children": 0,
  "infants": 0,
  "cabin_class": "economy",
  "offer_signature": "8U|801|MJI|TUN|2026-12-24T08:30:00",
  "preferred_provider_id": 12
}
```

| Field | Required | Notes |
|---|---|---|
| search fields | same as search-cache | Must match the cache key that produced the card |
| `offer_signature` | yes | From cached offer |
| `preferred_provider_id` | no | Hint for remap / scout order |

### Response `200`

```json
{
  "success": true,
  "data": {
    "session": {
      "search_uuid": "a1b2c3d4-…",
      "started_at": "2026-12-06T12:55:01Z",
      "session_usable": true,
      "expires_hint_seconds": 720
    },
    "offer": {
      "offer_signature": "8U|801|MJI|TUN|2026-12-24T08:30:00",
      "provider_id": 12,
      "provider_code": "8U",
      "booking_session_uuid": "a1b2c3d4-…",
      "card_payload": {},
      "matched": true,
      "match_method": "offer_id"
    },
    "price_delta": {
      "cached_total": "850.00",
      "live_total": "875.00",
      "currency": "LYD",
      "changed": true
    }
  }
}
```

### Response `404` — offer gone

```json
{
  "success": false,
  "message": "Selected offer is no longer available",
  "code": "offer_unavailable",
  "data": {
    "offer_signature": "8U|801|MJI|TUN|2026-12-24T08:30:00",
    "alternatives_hint": "Re-run search-cache or show fum_fare_expired"
  }
}
```

Mobile maps this to existing fare-expired UX (`fum_fare_expired` / refresh-and-retry).

### Guarantees

- Always hits agency for a **new** session (may reuse in-flight scout for same key within a few seconds via short lock — implementation detail).
- Remap order: `offer_id` → segment signature → fail.
- Does **not** replace agency `select` / `price` / `book`; it only mint a usable session + live offer payload.

---

## Mobile integration (after backend ships)

```text
search → POST search-cache → paint offers
user continues → if !session_usable OR OfferFreshness ≠ fresh
              → POST ensure-session (or existing _refreshStaleOffer)
              → select / price / book
410 on select → OfferFreshness log + refresh path (unchanged safety net)
```

Do **not** wire mobile to these paths until CPBooke returns real `200`s; otherwise the UI points at missing endpoints.

---

## CPBooke implementation checklist

1. Config + Redis store (`flight_search_cache:v1:*`)
2. Agency client reuse (`provider_api` catalog `flight.search` / results)
3. Strip booking tokens before cache write
4. SWR job / lock (`refreshing_since`) to avoid stampede
5. `ensure-session` remap + tests (hit/miss/stale/force/ensure/404)
6. Feature tests with faked agency HTTP
7. Optional: mirror this file under `CPBooke/docs/`

---

## Examples

JSON fixtures live in [`examples/flight-search-cache/`](examples/flight-search-cache/).  
OpenAPI sketch: [`openapi/flight-search-cache.openapi.yaml`](openapi/flight-search-cache.openapi.yaml).

| File | Case |
|---|---|
| `search-cache.request.json` | Canonical OW/RT request |
| `search-cache.stale-hit.response.json` | 1h window, SWR refreshing |
| `search-cache.fresh-hit.response.json` | Age &lt; 15m |
| `search-cache.async-miss.response.json` | 202 poll shape |
| `ensure-session.request.json` | Remap before select |
| `ensure-session.success.response.json` | Live session |
| `ensure-session.unavailable.response.json` | 404 offer gone |
