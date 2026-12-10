# Fronus logger server

API-only Laravel backend for the
[Fronus ESP32 logger](https://github.com/kha333n/fronus-logger-esp32). It
receives readings from the logger, keeps them, builds summaries, and serves
JSON to the Android app. There is no web UI.

- **Logger upload:** `POST /api/v1/readings` with an upload token
  (format: the logger repo's `docs/API.md`). Duplicates are ignored.
- **App:** username/password login returns a token for the read endpoints.
  See [docs/APP-API.md](docs/APP-API.md).
- **Summaries:** every 5 minutes the scheduler rebuilds 5-minute, hourly and
  daily summaries (energy in Wh, averages, min/max, time on battery…).
- **Stats:** day curves and month/year/total bars with energy totals and
  savings from your tariff (`GET /devices/{name}/stats`).
- **Remote settings:** grid relay mode and limits, inverter output and charger
  priority. The logger picks them up on its next upload.
- **Alerts:** named alerts from the inverter's warning bits, plus "logger
  offline" (scheduler runs `fronus:watch` every minute).
- **Grid import** is estimated (the inverter does not measure it).
- **Retention:** raw readings (one per ~10 s) are kept for 30 days. Summaries
  are kept forever: the 5-minute rows replace the raw data for old charts.

## Data volume

| Kind | Rows per day | Kept |
|---|---|---|
| Raw readings | ~8,640 | 30 days (`FRONUS_RAW_RETENTION_DAYS`) |
| 5-minute summaries | 288 | forever |
| Hourly summaries | 24 | forever |
| Daily summaries | 1 | forever |

## Setup

Requires PHP 8.3+, Composer, and PostgreSQL (MySQL/MariaDB and SQLite also work).

```sh
composer install --no-dev
cp .env.example .env && php artisan key:generate   # then set DB_* in .env
php artisan migrate --force
php artisan fronus:user <username>                 # app login; asks for a password
php artisan fronus:token fronus-inverter           # upload token for the logger
```

Put the upload token and `https://<your-host>/api/v1/readings` into the
logger's **Backend token** and **Backend URL** fields on its web page.

Run the scheduler every minute (cron or supervisor):

```sh
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Other commands: `fronus:token --list`, `fronus:token --revoke=<id>`,
`fronus:summarize --from=2026-12-01` (rebuild), `fronus:prune`.

## Settings (.env)

| Variable | Default | Meaning |
|---|---|---|
| `FRONUS_TIMEZONE` | `Asia/Karachi` | Day and hour boundaries for summaries |
| `FRONUS_RAW_RETENTION_DAYS` | `30` | Raw readings older than this are deleted after summarising |
| `FRONUS_MAX_GAP_SECONDS` | `120` | A gap longer than this between readings counts as missing data |

## How summaries are calculated

Each reading counts for the time until the next reading. When data stops or
a gap longer than `FRONUS_MAX_GAP_SECONDS` follows, it counts for the normal
sampling interval instead, so outages add no energy. Energy is power × that
time; averages are weighted by it. `covered_seconds` shows how much of the
period the data actually covers.

## Tests

```sh
./vendor/bin/pest
```

## License

MIT
