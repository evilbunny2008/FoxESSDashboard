-- FoxESS inverter statistics schema (the database itself is created by install-db.sh,
-- using the name in config.php).

-- One row per minute, written by the Node-RED "FoxESS Logger" tab.
-- ts = unix epoch of the minute start (UTC; bucketed to local time in PHP).
-- Power columns are 1-minute averages in W. Grid and battery are split into their two
-- directions so energy can be integrated exactly even when the sign flips within a minute.
-- e_* = the inverter's lifetime kWh counters at the end of the minute (NULL if not read).
--       When present, energy for any period = counter difference, so gaps lose nothing.
CREATE TABLE IF NOT EXISTS fox_minute (
	ts      INT UNSIGNED      NOT NULL PRIMARY KEY,
	n       SMALLINT UNSIGNED NOT NULL,          -- readings averaged (0 = none, last minute repeated)
	pv      FLOAT, pv_max FLOAT,                 -- total PV power
	pv1     FLOAT, pv2    FLOAT,                 -- per string
	ct2     FLOAT,                               -- inverter CT2 (an AC-coupled array), + = producing
	load_p  FLOAT, load_max FLOAT,               -- house load
	eps_p   FLOAT, eps_max FLOAT,                -- "EPS power" register: the inverter's whole AC output
	g_imp   FLOAT, g_exp  FLOAT,                 -- grid import / export (both >= 0)
	g_min   FLOAT, g_max  FLOAT,                 -- signed grid power extremes (+ import)
	b_chg   FLOAT, b_dis  FLOAT,                 -- battery charge / discharge (both >= 0)
	soc     FLOAT,                               -- battery state of charge %
	bat_v   FLOAT, bat_t  FLOAT, inv_t FLOAT,    -- battery V, battery °C, inverter °C
	grid_v  FLOAT, freq   FLOAT,
	pv1_v   FLOAT, pv2_v  FLOAT,                 -- PV string voltages
	e_pv DOUBLE, e_load DOUBLE, e_import DOUBLE, e_export DOUBLE, e_charge DOUBLE, e_discharge DOUBLE
) ENGINE=InnoDB;
-- tables made before the string voltages were logged
ALTER TABLE fox_minute ADD COLUMN IF NOT EXISTS pv1_v FLOAT AFTER freq, ADD COLUMN IF NOT EXISTS pv2_v FLOAT AFTER pv1_v;
-- tables made before the EPS power was logged
ALTER TABLE fox_minute ADD COLUMN IF NOT EXISTS eps_p FLOAT AFTER load_max, ADD COLUMN IF NOT EXISTS eps_max FLOAT AFTER eps_p;

-- Latest reading (single row, id = 1), refreshed every 2 s for the live tiles.
CREATE TABLE IF NOT EXISTS fox_live (
	id   TINYINT UNSIGNED NOT NULL PRIMARY KEY,
	ts   INT UNSIGNED     NOT NULL,
	data TEXT             NOT NULL               -- JSON, the mapped reading
) ENGINE=InnoDB;
