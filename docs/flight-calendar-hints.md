# Flight Calendar Fare Hints — booke.ly API Contract

> **Status:** Implemented (2026-12-07)  
> **Consumers:** Flutter DualMonthCalendar / date picker  
> **Host:** `{PASSENGER_API_ORIGIN}/api/v1`  
> **Auth:** Bearer (Sanctum)  
> **Envelope:** `{ success, message?, data, meta? }`

## Separation from search-cache

| Cache | Purpose | TTL |
|---|---|---|
| `POST /flights/search-cache` | Display offer cards | **1 hour** + SWR ~15m |
| `GET /flights/calendar-hints` | Indicative **min price per day** | **14 days** (stale overwrite after 1 day) |

Hints are **never** used for booking. Booking still goes through `ensure-session` + agency.

## Storage

Per-month Redis/DB key:

```text
flight_calendar_hints:v1:{sha256(origin|destination|adults|children|infants|cabin)}:{YYYY-MM}
```

Normalization matches search-cache (uppercase IATA, sorted multi-airport, cabin lowercase).

**GET defaults** when pax/cabin omitted: `economy`, adults `1`, children/infants `0`.

## Update on every search-cache write

After a successful `storeCards` (miss fill, force refresh, SWR refresh), CPBooke **synchronously** updates calendar hints via `FlightCalendarHintsService::ingestFromSearchCacheWrite` (does **not** depend on `queue:work` — important when `QUEUE_CONNECTION=database`).

1. Take `min(display.price.total)` from cached cards for that departure `date`.
2. Round-trip: update the **outbound date** hint with the full-trip min price.
3. Merge: write if missing; lower price always wins; higher price only if existing hint age ≥ `FLIGHT_CALENDAR_HINTS_STALE_SECONDS`.

Gentle offline fill: `php artisan flights:fill-calendar-hints --origin=MJI --destination=TUN --month=2026-12 --delay=20 --skip-existing`

## API

### `GET /api/v1/flights/calendar-hints`

Query: `origin`, `destination`, `month` (`YYYY-MM`); optional `cabin_class`, `adults`, `children`, `infants`.

See [`examples/flight-calendar-hints/`](examples/flight-calendar-hints/).

## Warm job (optional)

`WarmFlightCalendarHintsJob` daily `00:00` `Africa/Tripoli` when `FLIGHT_CALENDAR_HINTS_WARM_ENABLED=true`.  
Queues per-day search-cache fills for `FLIGHT_CALENDAR_HINTS_WARM_ROUTES` over `WARM_DAYS` with `WARM_DELAY_SECONDS` between jobs.

## Mobile note

Wire DualMonthCalendar to this endpoint. Missing days are `null` in `data.hints`.
