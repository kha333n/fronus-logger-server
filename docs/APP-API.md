# App API

All endpoints are under `/api/v1`, send and return JSON, and use unix
seconds (UTC) for times. Send `Accept: application/json`.

## Login

`POST /login` with `{"username": "...", "password": "...", "device_name": "Pixel 8"}`

→ `{"token": "1|abc…", "user": {"username": "...", "name": "..."}}`

Send the token on every other request: `Authorization: Bearer <token>`.
Wrong credentials give 422; more than 5 attempts a minute give 429.

`POST /logout` revokes the token. `GET /me` returns the user.

## Devices

`GET /devices` → `{"devices": [{name, model, firmware, settings, warnings_raw, last_seen_at, latest}]}`

`GET /devices/{name}` → the device plus `today` (daily summary so far) and
`this_hour`.

`latest` is one reading: `ts`, `grid_v`, `grid_hz`, `out_v`, `out_hz`,
`load_va`, `load_w`, `load_pct`, `bus_v`, `batt_v`, `batt_chg_a`,
`batt_dis_a`, `soc`, `temp_c`, `pv_v`, `pv_a`, `pv_w`, `mode`, `load_on`,
`charging`, `scc_charging`, `ac_charging`, `warning`, `fault`,
`grid_connected`. Units and meanings: the logger repo's `docs/API.md`.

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
| `soc_min`, `soc_max`, `soc_avg`, `soc_end` | Battery % |
| `batt_v_min`, `batt_v_max`, `batt_v_avg` | Battery voltage |
| `grid_v_min`, `grid_v_max`, `grid_v_avg` | Grid voltage |
| `temp_c_max` | Inverter heatsink |
| `battery_mode_seconds`, `line_mode_seconds` | Time in inverter mode B / L |
| `grid_relay_off_seconds` | Time the logger's grid relay had the grid disconnected |

Use 5-minute rows for day charts, hourly for week charts and daily for
month and year charts.
