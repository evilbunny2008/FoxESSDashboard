# FoxESS Dashboard

A self-hosted dashboard for a FoxESS hybrid inverter, built the same way as the [Shelly Dashboard](https://github.com/evilbunny2008/ShellyDashboard). A Node-RED flow polls the inverter over Modbus TCP and publishes readings to MQTT, a logger writes them to MariaDB (one row a minute, plus a live row every 2 seconds), and a small PHP dashboard shows them. Nothing leaves your network.

- **Live view.** Solar (per string, and an AC-coupled array on the inverter's CT2), home load, the inverter's total output, grid import/export with voltage and frequency, and battery state of charge and charge/discharge power, refreshed every 2 seconds, plus today's energy for each.
- **History.** Day view with a 1-minute power curve (solar, home, grid, battery, inverter output, SoC), grid, battery and PV string voltage, and hourly energy. Month, billing period and year views with daily or monthly energy, and import costs and export earnings if you enter your rates.
- **Energy balance.** The energy chart puts sources (solar, grid import, battery discharge) above zero and where the energy went (home, export, battery charge) below it. The totals include self-consumption and self-sufficiency.
- **Totals from the inverter's own counters, when available.** If your poller publishes the inverter's lifetime kWh counters, totals for any period are counter differences, so gaps lose nothing. Without counters, energy is integrated from the minute averages.
- Same login, look and behaviour as the Shelly dashboard: bcrypt logins, signed cookies, brute-force throttling, light/dark themes, time-zone and DST aware.

## Screenshots

*Made-up data and prices, not a real home.*

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="screenshots/day-dark.png">
  <img src="screenshots/day-light.png" alt="Day view: live tiles for home, grid, solar and battery, power and voltage curves, hourly energy and totals with costs">
</picture>

<details>
<summary>Month view</summary>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="screenshots/month-dark.png">
  <img src="screenshots/month-light.png" alt="Month view: daily energy and totals with costs">
</picture>

</details>

## How it fits together

```
FoxESS inverter ──Modbus TCP──▶ poller ──▶ MQTT foxess/live        (1 s power readings)
                                        ├──▶ MQTT foxess/energy      (60 s lifetime kWh counters, retained)
                                        └──▶ MQTT foxess/settings/*  (30 s work mode and SoC limits, retained)
                                                        │
                                   logger ◀─────────────┘
                              map fields → minute aggregate ──▶ MariaDB fox_minute (1 row / minute)
                                                          └──▶ MariaDB fox_live   (latest reading, every 2 s)
                                                                        │
                                                   PHP dashboard (api.php) ◀┘
```

## Installation

### 1. Get the code

```sh
git clone https://github.com/evilbunny2008/FoxESSDashboard.git /usr/src/FoxESSDashboard
ln -s /usr/src/FoxESSDashboard /var/www/foxess     # or point your vhost root at it
```

### 2. Configure

```sh
cd /usr/src/FoxESSDashboard
cp config.php.sample config.php
chgrp www-data config.php && chmod 640 config.php
openssl rand -hex 32        # paste into 'secret'
```

| Key | Purpose |
|---|---|
| `db` | Database connection. |
| `tz` | Time zone for day, month and year boundaries. |
| `secret` | **Required.** At least 32 random characters; signs login cookies. Changing it logs everyone out. |
| `title` | Page title. |
| `battery` | `false` hides the battery tile, series and totals. |
| `strings` | Number of PV strings shown on the Solar tile (`0` hides them). |
| `ac` | `true` when an AC-coupled array is on the inverter's CT2: it gets its own **Solar (AC)** tile, and is shown on the charts and in the totals and counted in self-consumption. |
| `inverter_output` | `true` shows the inverter's total AC output, from `eps`, on the Home tile and the power chart. Only turn it on if your inverter gives its whole output there, as an H1 G2 does with the grid on. `false` (the default) hides it. |
| `stale` | Seconds without a new reading before the live view shows offline (default 60). |
| `free_import` | Free grid import windows in local time, e.g. `[['11:00', '14:00']]`. Import inside them is shown as its own *Grid import (free)* series and total, apart from paid import, and house load is split into *Home (free period)* and *Home (other times)*, worked out from the inverter's counters to the minute. Empty (the default) turns it off. |
| `import_rates` | Import rates in local time in c/kWh including any tax, e.g. `[['00:00', '16:00', 30], ['16:00', '23:00', 45 * 1.1], ['23:00', '24:00', 30]]`. Overlapping windows add up, and import outside every window counts as free, so leave free periods out. Shown as import cost in the same places as the export earnings below, with the net of the two in the totals. Empty (the default) turns it off. |
| `export_rates` | Paid export windows in local time with a rate in c/kWh, e.g. `[['15:00', '21:00', 3], ['17:00', '19:00', 7, 12]]`. Overlapping windows add up, and the optional fourth value limits the kWh paid per day at that rate, so this pays 3c from 3pm to 9pm, plus 7c on the first 12 kWh from 5pm to 7pm. Shown as export earnings on the grid tile, in the energy chart's popup and in the totals, along with the kWh that earned it. Empty (the default) turns it off. |
| `daily_fee` | Daily connection (supply) fee in dollars, including any tax, e.g. `1.50`. Counted for every day with data and included in the net cost. `0` (the default) turns it off. |
| `daily_rebate` | Daily rebate or concession in dollars, taken off the net cost for every day with data. The net cost is then shown both with and without it. As on a bill, a negative net cost means you are in credit. A bill's rebate divided by its number of days, e.g. `28.00 / 28`. `0` (the default) turns it off. |
| `import_credit` | Daily credit for importing very little in a window, as `[start, end, kWh, dollars]`, e.g. `['17:00', '19:00', 0.05, 1]` for $1 when less than 50 Wh is imported from 5pm to 7pm. Shown as – until the window is over or the limit is reached; until then the net cost is shown both with and without the credit. Empty (the default) turns it off. |
| `bill_cycle` | Your retailer's billing period, as `[last day of any bill, days in a bill]`, e.g. `['2026-01-31', 28]`. Adds a **Bill** view next to Month, with the same daily bars and totals. Empty (the default) leaves it out. |

### 3. Create the tables

If the database and user already exist, load `setup/schema.sql` into it. Otherwise `sh setup/install-db.sh` creates the database, tables and a user with SELECT, INSERT and UPDATE rights from the values in `config.php`.

### 4. Import the Node-RED flow

You need an RS485-to-Modbus-TCP bridge (or a LAN Modbus port) on the inverter, and in Node-RED [`node-red-contrib-modbus`](https://flows.nodered.org/node/node-red-contrib-modbus), [`node-red-node-mysql`](https://flows.nodered.org/node/node-red-node-mysql) and an MQTT broker.

1. Import `setup/node-red-foxess-logger.json` (Menu → Import). This adds a **FoxESS Logger** tab.
2. Open the nodes flagged as unconfigured and select **your own** Modbus client (the bridge's IP, port 502, unit ID **247**, the FoxESS default) and MQTT broker.
3. Open the **modbus db** config node and enter the DB user and password from `config.php`.
4. Deploy. The **map fields** node shows the current PV, grid and SoC, and **minute aggregate** shows each minute it writes.

The tab has these parts, all for an H1 G2 (other models may use other registers):

- **Live poller.** Every second reads holding registers 31006–31026 (grid, load, CT2, inverter output, battery, temperatures), 39070–39073 (PV string voltage and current) and 39280–39282 (PV string power), and publishes one JSON object on `foxess/live`.
- **Energy counters.** Every 60 seconds reads 32000–32023 and publishes the lifetime and today kWh counters, retained, on `foxess/energy`.
- **Settings.** Every 30 seconds reads work mode (41000), min SoC (41009), max SoC (41010) and min SoC on grid (41011), retained, on `foxess/settings/<name>`.
- **Writes.** A non-retained message on `foxess/set/<work_mode|min_soc|max_soc|min_soc_on_grid>` writes that setting. Values are checked first (work mode 0, 1, 2 or 4, or its name; SoC 10–100 with min ≤ min on grid ≤ max), retained messages are ignored so a reconnect never replays a write, and a value equal to the one last read is skipped. Delete these nodes if you don't want anything on your broker to be able to change the inverter.
- **Logger.** Its **mqtt in** topic, `foxess/+`, picks up `foxess/live` and `foxess/energy`; **map fields** turns them into the fields below and **minute aggregate** writes `fox_minute` and `fox_live`. If you use a different poller, edit **map fields** (a copy is in `setup/map-fields.js`) and delete the poller nodes.

### 5. Set up the web server

An example for nginx, with the dashboard at the root of its own site:

```nginx
server
{
	listen 443 ssl;
	server_name foxess.example.com;
	root /var/www/foxess;
	index index.php;

	ssl_certificate     /path/to/fullchain.pem;
	ssl_certificate_key /path/to/privkey.pem;

	location ~* \.php$
	{
		try_files $uri =404;
		fastcgi_pass unix:/run/php/php-fpm.sock;
		fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
		include fastcgi_params;
	}

	location ^~ /.git
	{
		deny all;
	}

	location ^~ /setup/
	{
		deny all;
	}

	location /
	{
		try_files $uri $uri/ =404;
	}
}
```

**Keep the two `deny all` blocks**, or their equivalent in another web server. `.git` has the whole repository, including your local commits and any login saved in a remote's URL, and nothing in `setup/` needs to be reached from a browser. If the dashboard is in a folder of another site, put the folder in front, e.g. `/foxess/.git`.

Check it by opening `/.git/config` in a browser. It should be refused.

### 6. Add a login

```sh
php setup/passwd.php admin          # generates and prints a random password
```

`setup/passwd.php` works exactly like the Shelly one (`-p`, `-l`, `-d`).

## Mapped fields

**map fields** turns the poller's payloads into these fields. It keeps the counters from the latest `foxess/energy` message and adds them to each `foxess/live` reading; `grid_ct` (+ export) is flipped to + import. Only `pv`, `grid` and `soc` are really needed; leave anything you don't have as `null`.

| Field | Unit | |
|---|---|---|
| `pv1`, `pv2` | W | Per-string PV power. `pv` is their sum if not given. |
| `pv1_v`, `pv2_v` | V | PV string voltages |
| `pv` | W | Total PV power (the DC strings) |
| `ct2` | W | The inverter's second CT, for an AC-coupled array: + producing. No lifetime counter, so its energy is always integrated from the minute averages. |
| `load` | W | House load. If your poller doesn't give it, work it out in **map fields** as `pv + grid + battery`, plus `ct2` if you have an AC-coupled array. Otherwise Home stays blank. |
| `eps` | W | The inverter's "EPS power" register. With the grid on, an H1 G2 gives its whole AC output here, not only the backed-up circuits. + out, − in to charge the battery. Saved as a minute average and peak, and shown if `inverter_output` is on. |
| `grid` | W | **+ importing**, − exporting |
| `battery` | W | **+ discharging**, − charging |
| `soc` | % | Battery state of charge |
| `bat_v`, `bat_temp`, `inv_temp` | V, °C, °C | Battery voltage and temperature, inverter temperature |
| `grid_v`, `freq` | V, Hz | Grid voltage and frequency |
| `pv_kwh`, `load_kwh`, `import_kwh`, `export_kwh`, `charge_kwh`, `discharge_kwh` | kWh | The inverter's **lifetime** counters |

If your grid or battery sign is the other way round, put a minus in front in **map fields**.

FoxESS counters usually have 0.1 kWh resolution, so with counters the hourly bars are in 0.1 kWh steps, and any total can be out by up to 0.1 kWh from rounding. Each flow picks its method for the period shown: counters if any are logged in that period, otherwise integration.

### How close it is to your electricity meter

**Expect the grid figures to differ from your bill by a few per cent.** They come from the inverter's own CT clamp, which is less accurate than a billing meter. On one H1 G2, compared with the meter's 5-minute data over nine days:

| | Inverter compared with the meter |
|---|---|
| Grid import | About 4% low every day |
| Grid export | About 3.5% high overall, from 1% to 13% on single days |

The export difference was about 0.4 kWh a day on average, so it is a much bigger percentage on days with little export. Import costs, export earnings and the net cost are worked out from the same figures, so they are estimates too. Use your retailer's meter data to check a bill.

**Setting meter compensation to −100 W doesn't mean 100 W goes out at your meter.** Despite the name, it doesn't correct the inverter's readings either. It sets how much the inverter tries to export, by its own clamp, while the battery is running the house. That clamp reads about 40 W too much export at low power, so the real figure is smaller:

| Setting | Inverter shows | Really exported |
|---|---|---|
| −100 W | About 95 W | About 60 W |
| −150 W | About 140 W | About 97 W |

These are from the same inverter, so yours may differ. Set it by a separate meter or your retailer's data, not by this dashboard. A small steady export helps to avoid short paid imports when something switches on, but it uses battery all night.

## Reference

### Database

| Table | |
|---|---|
| `fox_minute` | One row per minute, primary key `ts` (Unix time of the minute start, UTC). Power columns are 1-minute averages; grid and battery are stored as separate import/export and charge/discharge averages (`g_imp`, `g_exp`, `b_chg`, `b_dis`), so integration stays exact when the sign flips within a minute. `e_*` are the lifetime counters at the end of the minute. About 525,000 rows a year. A minute with no readings repeats the last good one with `n = 0`, for up to 15 minutes; the graphs draw it dotted. |
| `fox_live` | A single row (`id = 1`) holding the latest mapped reading as JSON. |

### API

All endpoints need a signed-in session and return JSON (`401` otherwise).

| Request | Returns |
|---|---|
| `api.php?a=live` | Latest reading, its age and whether it is stale |
| `api.php?a=day&date=YYYY-MM-DD` | Minute power curve and hourly energy |
| `api.php?a=month&month=YYYY-MM` | Daily energy |
| `api.php?a=bill&date=YYYY-MM-DD` | Daily energy for the billing period with that date in it |
| `api.php?a=year&year=YYYY` | Monthly energy |

## Files

| Path | |
|---|---|
| `index.php` | Dashboard |
| `login.php`, `auth.php` | Sign-in page and session handling |
| `api.php` | JSON API |
| `config.php.sample` | Configuration template (`config.php` is gitignored) |
| `chart.js` | Bundled [Chart.js](https://www.chartjs.org) 4.5.1 (MIT) |
| `setup/schema.sql`, `setup/install-db.sh` | Database schema and installer |
| `setup/node-red-foxess-logger.json` | Node-RED flow: Modbus poller, settings reads and writes, and logger |
| `setup/map-fields.js` | Copy of the **map fields** function |
| `setup/passwd.php` | User management (CLI only) |

## License

Released into the public domain; see [LICENSE](LICENSE). Chart.js is MIT licensed.
