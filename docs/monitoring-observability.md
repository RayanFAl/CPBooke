# Monitoring & Observability (Phase 1)

## What you get

Admin page: `/admin/monitoring`

### 1) Operational signals
- Queue Jobs / Failed Jobs
- Exceptions / Slow Requests / API Errors
- Wallet Alerts / Settlement Alerts
- Email / WhatsApp failures
- Pending Approvals

### 2) System Health (🟢 / 🟡 / 🔴)
Application · Database · Queue · Cache · Mail · SMS · WhatsApp · BookNow · Insurance · eSIM · Payment

### 3) Background jobs
Scheduled via `routes/console.php`:

| Job | Cadence |
|-----|---------|
| `RunSystemHealthProbesJob` | every 5 min |
| `CheckProviderWalletsJob` | every 15 min |
| `RemindOpenSettlementsJob` | daily 08:00 |
| `ExpirePendingApprovalsJob` | hourly |
| `RetryFailedNotificationsJob` | every 30 min |
| `CleanupMonitoringDataJob` | daily 02:30 (`withoutOverlapping`, batched deletes) |

Optional async approvals:
```env
MONITORING_APPROVALS_ASYNC=true
```
Then approved actions run via `ExecuteApprovalActionJob` (Queue → Worker → Completed).

### 4) Local ops

```bash
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder

# process queue
php artisan queue:work

# run scheduler (production: cron * * * * * php artisan schedule:run)
php artisan schedule:work

# manual dispatch
php artisan monitoring:dispatch all
php artisan monitoring:dispatch health
```

## Tables
- `system_health_checks` — probe history
- `application_events` — exceptions, slow requests, system alerts
- `user_api_logs` — per-user API request/response traffic (Admin → **API Traffic**)
- `provider_api_logs` — provider-related payloads (Admin → **Provider API Logs**)

### Request correlation
API requests resolve a single `correlation_id` (max **64** chars) via `AssignRequestCorrelation` (API prepend, after `ForceJsonResponse`): prefer valid `X-Request-Id`, else valid `X-Correlation-Id`, else UUIDv4. The same value is returned as response header `X-Correlation-Id`, stored on user/provider API logs, forwarded outbound as `X-Correlation-Id` (unless a valid custom provider header is already configured), and optionally embedded in provider event metadata. `search_uuid` remains a separate business reference on flight meta logs.

### User API traffic logging
Enabled by default via `USER_API_LOGGING_ENABLED=true`. Every `/api/*` call stores method, path, user, status, duration, IP, redacted request/response bodies.

### Provider API logs
Admin page: **System → Provider API Logs** (`audit.view`). Bodies are redacted on write and again on read (`PayloadRedactor` / `config/provider_api_logging.php`).

**Current writers:**
- `BooknowOrderSyncService` — inbound order sync (`sync.flight|hotel|insurance|esim|bundle`)
- `ProviderConnectionTestService` — connection tests (`provider.connection_test`)
- `ProviderApiHttpClient` — **metadata-only** for flight search/results (`flight.search`, `flight.roundtrip_search`, `flight.results`, `flight.roundtrip_results`). Bodies are never stored. Successful results polls are deduplicated (first success per search_uuid+provider) when `PROVIDER_API_FLIGHT_RESULTS_LOG_MODE=failures_and_first_success` (default). Use `failures_only` to skip success logs. Dedupe TTL: `PROVIDER_API_FLIGHT_RESULTS_DEDUPE_TTL_MINUTES` (default **10**, clamped 1–60).

**Not instrumented:** hotel/eSIM/insurance outbound agency calls, flight price/book/issue, wallet balance, airlines catalog.

### Retention cleanup
`CleanupMonitoringDataJob` runs daily at **02:30** (scheduler `withoutOverlapping(180)` + queue `WithoutOverlapping` mutex) and deletes in batches of `MONITORING_CLEANUP_BATCH_SIZE` (default **1000**, clamped 1–5000). Retention `<= 0` or non-numeric skips that table (warning logged); never treated as “delete everything”.

| Data | Retention | Config |
|---|---|---|
| `user_api_logs` (customer movement) | **30 days** | `USER_API_LOGGING_RETENTION_DAYS` |
| `provider_api_logs` | **30 days** | `MONITORING_PROVIDER_API_LOGS_RETENTION_DAYS` |
| `application_events` | 30 days | `MONITORING_EVENTS_RETENTION_DAYS` |
| `provider_api_events` | 30 days | `MONITORING_API_EVENTS_RETENTION_DAYS` |
| `system_health_checks` | 14 days | `MONITORING_HEALTH_RETENTION_DAYS` |
| `audit_logs` | 180 days | `AUDIT_RETENTION_DAYS` |
