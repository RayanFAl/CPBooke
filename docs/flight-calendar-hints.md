# Flight Calendar Fare Hints — booke.ly API Contract

> **Status:** Implemented (2026-12-07)  
> **Consumers:** Flutter DualMonthCalendar / date picker  
> **Host:** `{PASSENGER_API_ORIGIN}/api/v1`  
> **Auth:** Bearer (Sanctum)  
> **Envelope:** `{ success, message?, data, meta? }`

## Separation from search-cache

| Cache | Purpose | TTL |
|---|---|---|
| `POST /flights/search-cache` | Display offer cards | **6 hours** (`FLIGHT_SEARCH_CACHE_TTL_SECONDS`); `fresh` for 1 hour, then SWR when enabled |
| `GET /flights/calendar-hints` | Indicative **min price per day** | **14 days** (`FLIGHT_CALENDAR_HINTS_TTL_SECONDS=1209600`); stale overwrite after **1 day** (`STALE_SECONDS=86400`) |

Hints are **never** used for booking. Booking still goes through `ensure-session` + agency.

## Storage

Per-month Redis/DB key:

```text
flight_calendar_hints:v1:{sha256(origin|destination|adults|children|infants|cabin)}:{YYYY-MM}
```

Normalization matches search-cache (uppercase IATA, sorted multi-airport, cabin lowercase).

**GET defaults** when pax/cabin omitted: `economy`, adults `1`, children/infants `0`.

## Update on every search-cache write (synchronous)

After a successful `storeCards` (miss fill, force refresh, SWR refresh — and also after a usable cache hit that re-touches hints), CPBooke **synchronously** updates calendar hints via `FlightCalendarHintsService::ingestFromSearchCacheWrite`.

- Does **not** dispatch `UpdateFlightCalendarHintsJob` (removed; ingest is inline).
- Does **not** depend on `queue:work` for hint updates — important when `QUEUE_CONNECTION=database`.

Merge rules:

1. Take `min(display.price.total)` from cached cards for that departure `date`.
2. Round-trip: update the **outbound date** hint with the full-trip min price.
3. Write if missing; lower price always wins; higher price only if existing hint age ≥ `FLIGHT_CALENDAR_HINTS_STALE_SECONDS`.

### Other population paths (unchanged)

These remain available and are **not** mutually exclusive:

| Path | When |
|---|---|
| Search-cache write → sync ingest | Normal app/search traffic |
| Admin Flight Calendar → Fill day | Ops UI (`FillFlightCalendarDayJob`) |
| Artisan `flights:fill-calendar-hints` | Manual/offline fill |
| Scheduled warm | Only if enabled (see below) |

## API

### `GET /api/v1/flights/calendar-hints`

Query: `origin`, `destination`, `month` (`YYYY-MM`); optional `cabin_class`, `adults`, `children`, `infants`.

See [`examples/flight-calendar-hints/`](examples/flight-calendar-hints/).

## Warm job (optional, off by default)

- `FLIGHT_CALENDAR_HINTS_WARM_ENABLED` defaults to **`false`**.
- When enabled, `WarmFlightCalendarHintsJob` runs daily at `00:00` in `FLIGHT_CALENDAR_HINTS_WARM_TIMEZONE` (default `Africa/Tripoli`).
- It queues per-day `WarmFlightCalendarHintsDayJob` fills for `FLIGHT_CALENDAR_HINTS_WARM_ROUTES` over `WARM_DAYS` with `WARM_DELAY_SECONDS` between jobs.
- Each day job calls `searchCache()` (may return `202` async miss if the fill queue is idle); successful writes still ingest calendar hints synchronously.

Leaving warm disabled means the calendar fills from real searches, Admin Fill, or artisan only.

## Mobile note

Wire DualMonthCalendar to this endpoint. Missing days are `null` in `data.hints`.
