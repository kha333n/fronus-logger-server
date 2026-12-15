# App API

All endpoints are under `/api/v1`, send and return JSON, and use unix
seconds (UTC) for times. Send `Accept: application/json`.

## Login

`POST /login` with `{"username": "...", "password": "...", "device_name": "Pixel 8"}`

→ `{"token": "1|abc…", "user": {"username": "...", "name": "..."}}`. The token can read and change settings.

Send the token on every other request: `Authorization: Bearer <token>`.
Wrong credentials give 422; more than 5 attempts a minute give 429.

`POST /logout` revokes the token. `GET /me` returns the user.

## Devices

`GET /devices` → `{"devices": [{name, model, firmware, settings, warnings_raw, last_seen_at, latest}]}`

`GET /devices/{name}` → the device plus:

| Field | Meaning |
|---|---|
| `today`, `this_hour` | Summaries so far |
| `age_seconds` | Age of the latest reading (normally under 20) |
| `online` | Logger sent data in the last minute |
| `active_alerts` | Alerts still active |
| `settings_pending` | A settings change has not reached the logger yet |
| `relay_cuts_grid` | Whether the logger's relay really switches the grid. `false` while it is not wired in (the last day has readings with the relay open and grid voltage present): then no grid voltage is a real outage. While `true` and the relay is open, the inverter's line-fail is the relay's doing and opens no alert. |
| `local` | `{ip, ssid, bssid, port, username, password}` of the logger on its home Wi-Fi |
| `logger.relay` (in `GET /devices/{name}`) | Why the grid relay is as it is now, in words from the logger, e.g. "battery 51%, above the reserve" or "...; grid on in 7 min" |
| `today_totals` | Today's totals, same keys as the stats `totals` (split, `saved`, `wasted`) |
| `inverter` | The inverter's settings as it reports them, in words (see Settings) |
| `logger` | `{fw, ip, ssid, last_upload_at, rssi, free_heap, uptime_s, queued, thinned}` |

**Live data.** Away from home, refresh `GET /devices/{name}` every ~10 s.
At home (phone on the Wi-Fi named in `local.ssid`, or `local.ip` reachable),
read the logger directly: `GET http://{ip}/events` is a server-sent event
stream of every value as it changes (digest auth with `username`/`password`),
for example `event: state` / `data: {"id":"sensor/Battery","value":24,...}`.

`latest` is one reading: `ts`, `grid_v`, `grid_hz`, `out_v`, `out_hz`,
`load_va`, `load_w`, `load_pct`, `bus_v`, `batt_v`, `batt_chg_a`,
`batt_dis_a`, `soc`, `temp_c`, `pv_v`, `pv_a`, `pv_w`, `mode`, `load_on`,
`charging`, `scc_charging`, `ac_charging`, `warning`, `fault`,
`grid_connected`, and `grid_w`: **estimated** grid import (the inverter does not
measure it: load plus uncovered battery charging while in line mode `L`).
Units and meanings: the logger repo's `docs/API.md`.

## Raw readings (last 30 days)

`GET /devices/{name}/readings?from=&to=&limit=`

Defaults: the last hour, 2,000 rows (max 5,000), oldest first. If more rows
exist, `next_from` is set: request again with `from=next_from`.

## Summaries

`GET /devices/{name}/summaries?period=5min|hour|day&from=&to=`

Defaults: last 24 h (5min), 48 h (hour) or 30 days (day). Each row:

| Field | Meaning |
|---|---|
| `period`, `period_start` | Period type and its start (local `timezone` boundary) |
| `samples`, `covered_seconds` | Readings used and the time they cover |
| `pv_wh`, `load_wh`, `batt_charge_wh`, `batt_discharge_wh` | Energy in the period |
| `pv_w_avg`, `pv_w_max`, `load_w_avg`, `load_w_max` | Power |
| `grid_wh`, `grid_w_avg` | Estimated grid import |
| `soc_min`, `soc_max`, `soc_avg`, `soc_end` | Battery % |
| `batt_v_min`, `batt_v_max`, `batt_v_avg` | Battery voltage |
| `grid_v_min`, `grid_v_max`, `grid_v_avg` | Grid voltage |
| `temp_c_max` | Inverter heatsink |
| `battery_mode_seconds`, `line_mode_seconds` | Time in inverter mode B / L |
| `grid_relay_off_seconds` | Time the logger's grid relay had the grid disconnected |

Use 5-minute rows for day charts, hourly for week charts and daily for
month and year charts.

## Stats (charts and totals)

`GET /devices/{name}/stats?range=day|month|year|total&date=YYYY-MM-DD`

```json
{"range": "month", "timezone": "Asia/Karachi", "from": 1764529200, "to": 1767207600,
 "totals": {"pv_kwh": 412.5, "load_kwh": 380.1, "grid_kwh": 61.2, "batt_charge_kwh": 120.3,
            "batt_discharge_kwh": 98.7, "self_powered_pct": 83.9, "savings": 19134.0,
            "currency": "PKR", "grid_is_estimate": true},
 "series": [{"t": 1764529200, "pv_kwh": 14.1, "load_kwh": 12.6, "grid_kwh": 2.0, ...}]}
```

| range | series |
|---|---|
| `day` | every 5 minutes: `pv_w`, `load_w`, `grid_w`, `soc`, `batt_v` (averages) |
| `month` | one row per day, energy in kWh |
| `year` | one row per month |
| `total` | one row per year |

Every reading is split into where its energy came from and went:

| Key | Meaning |
|---|---|
| `house_sun_kwh`, `house_batt_kwh`, `house_grid_kwh` | the house load by source; they add up to `load_kwh` |
| `sun_batt_kwh`, `grid_batt_kwh` | battery charging by source |
| `own_use_kwh` | the inverter's own grid draw (`inverter_loss_w` while grid voltage is present) |
| `losses_kwh` | (solar + grid + battery out) − (house + battery in): conversion losses, totals only |

Line mode: the grid runs the house; solar charges the battery first and the grid
the rest. Other modes: solar runs the house first, the battery covers the rest.
`grid_kwh` = house_grid + grid_batt + own_use. `own_use` is always valued with the
current `inverter_loss_w` (time with grid present × the setting), for old periods too.
On grid the inverter reports 0 W for loads under ~150 W; those readings count as
`fronus.unmeasured_load_w` (100 W), reported as `load_estimated_kwh` (part of `load_kwh`).

- `battery_solar_share` = sun_batt / (sun_batt + grid_batt) over the range
- `self_powered_pct` = (house_sun + house_batt × battery_solar_share) / load
- `saved` = (house_sun + house_batt × battery_solar_share) kWh × the price in force each day: energy not bought
- `wasted` = `grid_kwh` × the price in force each day: everything bought
- `savings` = `saved` (old name)

Both are `null` until a price is set. Month, year and total bars carry their own
split, `saved`, `wasted` and `self_powered_pct`; day points carry
`house_sun_w`, `house_batt_w`, `house_grid_w`, `grid_on` (0–1: share of the five minutes
with grid voltage at the inverter; `null` before it was recorded) and `load_est_w`
(the estimated part of the house load).

## Settings

`GET /devices/{name}/settings` → `{desired, reported, pending, settings_rev, applied_rev, tariff_per_kwh, currency, grid_lost_alert_soc, inverter_loss_w, tariff_history, options}`

Inverter settings are words in the API (`"charger_priority": "solar_only"`,
`"buzzer": "off"`); the server turns them into the inverter's codes for the
logger (config `fronus.inverter_codes`, checked on this inverter). `options`
describes the inverter settings the app may change (`label`, `group`, `type`,
allowed `values`, display `labels`, `help`): the ones tested on this inverter
on 15 Dec 2026 (firmware repo, docs/INVERTER-SETTINGS.md). Everything else is
set on the inverter itself; `display` gives labels, units and value names for
showing it read-only. Max charging current (`max_charge_a`) is shown only: the
inverter refuses changes to it with its BMS battery type. The battery
switch voltages (`back_to_grid_v`, `back_to_battery_v`, `cutoff_v`) are not
shown: with a LiFePO4 battery the inverter uses percentages for these, which
it does not report over PI30 (QDOP is refused).

`PUT /devices/{name}/settings` with any of:

| Key | Values | Goes to |
|---|---|---|
| `grid_mode` | `auto`, `on`, `off` | Logger's grid relay (not an inverter setting) |
| `grid_on_soc` | 5–95 | Logger's grid relay, battery reserve: in Auto the grid connects only when the battery is at or below this and solar is below the house load |
| `grid_solar_margin` | 0–200 % | Auto: grid off, even on a low battery, while solar is this much above the house load (default 20) |
| `grid_switch_min` | 1–60 min | Auto: minimum time between switches, against clouds (default 10) |
| `output_priority` | `sbu`, `solar_first`, `utility_first` | Inverter |
| `charger_priority` | `solar_only`, `solar_first`, `solar_and_grid` | Inverter (codes on this unit: 2 OSO, 3 CSO, 1 SNU) |
| `input_range` | `appliance`, `ups` | Inverter |
| `max_ac_charge_a` | 2, 10, 20, 30, 40, 50, 60 | Inverter: max grid charging current, A |
| `buzzer`, `backlight`, `source_alarm`, `lcd_return`, `overload_restart`, `over_temp_restart`, `overload_bypass`, `fault_record`, `led_light` | `on`, `off` | Inverter (`power_saving` is shown only) |
| `tariff_per_kwh`, `currency` | price per kWh | Server only (savings); each change is kept in `tariff_history` |
| `grid_lost_alert_soc` | 5–95, or null | Server only: the `grid_lost_low_battery` alert ("Grid off, battery low", pushed once per outage) opens when the grid is off, the battery is at or below this %, and solar is below the house load; it clears when the grid is back or the battery is 5 points above. A grid outage alone is only an `info` entry ("Grid off") |
| `inverter_loss_w` | 0–500 W | Server only: the inverter's own draw from the grid while it is connected (default 100), added to the grid estimate |
| `tariff_from` | `YYYY-MM-DD` (optional) | Date the new price starts; default now. Use it to enter past prices |

Logger settings reach the logger with its next upload (about 10 s); `pending`
turns false once it confirms. The logger sends an inverter command only for a
value that differs from what the inverter reports (firmware 0.6.0 or later;
older firmware applies only the two priorities), and refuses the read-only
ones. Other keys in a PUT are ignored. Changes made on the
logger's own page show up here as well.

## Push notifications

`POST /push-token` `{token, platform: "android"}` → 204 registers the phone's
Firebase Cloud Messaging token; `DELETE /push-token` `{token}` removes it.
New `warning` and `fault` alerts are pushed (notification channel `alerts`,
data `{type: "alert_open", code, severity, started_at}`). Needs
`FCM_CREDENTIALS` (service-account JSON path) on the server.

## Alerts

`GET /devices/{name}/alerts?active=1&limit=50` → `{"alerts": [{code, severity, title, started_at, ended_at, active}]}`

Codes come from the inverter's warning bits (e.g. `battery_low_alarm`,
`line_fail` = grid off, `over_load`, `inverter_fault`) plus `logger_offline`
when no data arrives for 2 minutes. `severity` is `fault`, `warning` or `info`;
`info` ones (such as `power_loss` at night) are normal and can be hidden.
