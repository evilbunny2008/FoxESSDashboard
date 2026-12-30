<?php
// JSON API for the FoxESS dashboard.
//   ?a=live                         latest reading (fox_live, refreshed by the Node-RED logger)
//   ?a=day&date=YYYY-MM-DD          minute power curve + hourly energy for one local day
//   ?a=month&month=YYYY-MM          daily energy for one month
//   ?a=year&year=YYYY               monthly energy for one year
// With 'free_import' set in config.php, energy.import is the paid import only and energy.free
// is what was imported inside the free windows. energy.load stays the whole house load, and is
// also given split as energy.home_free (inside the windows) and energy.home_rest (outside).
require __DIR__ . '/auth.php';
require_login(true);

header('Content-Type: application/json');
header('Cache-Control: no-store');

$cfg = require __DIR__ . '/config.php';
$tz  = new DateTimeZone($cfg['tz']);
date_default_timezone_set($cfg['tz']);

// Energy flows: key => [lifetime counter column (kWh) or null, average power column (W)]
const FLOWS = [
	'pv'        => ['e_pv',        'pv'],
	'ac'        => [null,          'ct2'],     // AC-coupled array on the inverter's CT2: no counter, integrated
	'load'      => ['e_load',      'load_p'],
	'import'    => ['e_import',    'g_imp'],
	'export'    => ['e_export',    'g_exp'],
	'charge'    => ['e_charge',    'b_chg'],
	'discharge' => ['e_discharge', 'b_dis'],
];

function out($data, int $code = 200): never
{
	http_response_code($code);
	echo json_encode($data, JSON_PRESERVE_ZERO_FRACTION);
	exit;
}

function db(array $cfg): PDO
{
	$d = $cfg['db'];
	return new PDO("mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [
		PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES   => false,
	]);
}

// Energy (kWh) per flow per bucket between $from and $to (epoch, local-aligned).
// A flow whose lifetime counter is logged uses counter differences: energy in hour H =
// last counter in H − last counter before H, so gaps and restarts lose nothing.
// A flow with no counter in the period falls back to integrating the minute averages.
function energy(PDO $pdo, int $from, int $to, string $bucketFmt): array
{
	$cols = [];
	foreach (FLOWS as $k => [$c, $p]) $cols[] = ($c ? "MAX($c)" : 'NULL') . " AS c_$k, SUM(GREATEST($p, 0)) AS s_$k";
	$st = $pdo->prepare('SELECT FLOOR(ts/3600)*3600 AS h, ' . implode(', ', $cols) .
		' FROM fox_minute WHERE ts >= ? AND ts < ? GROUP BY h ORDER BY h');
	// look back up to 2 days so the first bucket has a counter baseline even after a gap
	$st->execute([$from - 172800, $to]);
	$rows = $st->fetchAll();

	$res = [];
	foreach (FLOWS as $k => $_) {
		$counter = false;
		foreach ($rows as $r) if ($r['h'] >= $from && $r["c_$k"] !== null) { $counter = true; break; }
		$prev = null;
		foreach ($rows as $r) {
			$h = (int)$r['h'];
			if ($counter) {
				if ($r["c_$k"] === null) continue;
				$c = (float)$r["c_$k"];
				$v = ($prev !== null && $h >= $from) ? max(0, $c - $prev) : null;
				$prev = $c;
				if ($v === null) continue;
			} else {
				if ($h < $from || $r["s_$k"] === null) continue;
				$v = $r["s_$k"] / 60000;   // sum of 1-minute W averages → kWh
			}
			$b = date($bucketFmt, $h);
			$res[$k][$b] = ($res[$k][$b] ?? 0) + $v;
		}
	}
	return $res;
}

// Free-import windows ('free_import' in config.php, local "HH:MM" pairs) as epoch ranges
// [a, b) for every local day overlapping $from..$to. Built per day, so DST shifts are handled.
function freeWindows(array $cfg, DateTimeZone $tz, int $from, int $to): array
{
	$out = [];
	if (empty($cfg['free_import'])) return $out;
	$day = (new DateTimeImmutable("@$from"))->setTimezone($tz)->setTime(0, 0);
	for (; $day->getTimestamp() < $to; $day = $day->modify('+1 day')) {
		foreach ($cfg['free_import'] as [$s, $e]) {
			[$sh, $sm] = array_map('intval', explode(':', $s));
			[$eh, $em] = array_map('intval', explode(':', $e));
			$a = max($from, $day->setTime($sh, $sm)->getTimestamp());
			$b = min($to, $eh === 24 ? $day->modify('+1 day')->getTimestamp() : $day->setTime($eh, $em)->getTimestamp());
			if ($b > $a) $out[] = [$a, $b];
		}
	}
	return $out;
}

// Energy (kWh) of flow $k between $a and $b: the lifetime counter at the end of the minute before
// each boundary, so the split is exact to the minute; integrates the power if no counter is near.
// $prefetch seeds the cache with many boundaries in one query (normally every minute has a row).
function energyBetween(PDO $pdo, string $k, int $a, int $b, array $prefetch = []): float
{
	static $at = [], $st = [];
	[$col, $pow] = FLOWS[$k];
	if ($prefetch) {
		foreach (array_chunk($prefetch, 1000) as $ch) {
			$q = $pdo->prepare("SELECT ts, $col FROM fox_minute WHERE $col IS NOT NULL AND ts IN (" . implode(',', array_fill(0, count($ch), '?')) . ')');
			$q->execute(array_map(fn($t) => $t - 60, $ch));
			foreach ($q as $r) $at[$k][$r['ts'] + 60] = (float)$r[$col];
		}
		return 0;
	}
	$st[$k] ??= $pdo->prepare("SELECT $col FROM fox_minute WHERE ts < ? AND ts >= ? AND $col IS NOT NULL ORDER BY ts DESC LIMIT 1");
	$c = function (int $t) use ($k, $st, &$at) {
		if (!array_key_exists($t, $at[$k] ?? [])) { $st[$k]->execute([$t, $t - 7200]); $v = $st[$k]->fetchColumn(); $at[$k][$t] = $v === false ? null : (float)$v; }
		return $at[$k][$t];
	};
	$ca = $c($a); $cb = $c($b);
	if ($ca !== null && $cb !== null) return max(0, $cb - $ca);
	$q = $pdo->prepare("SELECT SUM(GREATEST($pow, 0)) FROM fox_minute WHERE ts >= ? AND ts < ?");
	$q->execute([$a, $b]);
	return (float)$q->fetchColumn() / 60000;
}

// Move the import that fell inside the free windows out of 'import' (now paid) into 'free',
// and split the house load the same way into 'home_free' and 'home_rest'.
function splitFree(PDO $pdo, array $energy, array $windows, string $bucketFmt): array
{
	if (!$windows) return $energy;
	$energy['free'] = $energy['home_free'] = [];   // always present when windows are configured: the page expects them even before today's window
	$energy['home_rest'] = $energy['load'] ?? [];
	$hourly = str_contains($bucketFmt, 'H');
	// skip windows with no data at all (before logging began, or still to come)
	[$lo, $hi] = $pdo->query('SELECT MIN(ts), MAX(ts) FROM fox_minute')->fetch(PDO::FETCH_NUM);
	$windows = array_filter($windows, fn($w) => $lo !== null && $w[1] > $lo && $w[0] <= $hi);
	if ($windows) foreach (['import', 'load'] as $k) energyBetween($pdo, $k, 0, 0, array_merge(...array_values($windows)));
	foreach ($windows as [$a, $b]) {
		// hourly buckets are UTC-hour epochs (as in energy()), so cut the window at each hour
		$cuts = [$a];
		if ($hourly) for ($t = intdiv($a, 3600) * 3600 + 3600; $t < $b; $t += 3600) $cuts[] = $t;
		$cuts[] = $b;
		for ($i = 0; $i + 1 < count($cuts); $i++) {
			$l = date($bucketFmt, $cuts[$i]);
			foreach (['import' => ['import', 'free'], 'load' => ['home_rest', 'home_free']] as $k => [$out, $in]) {
				$v = min(energyBetween($pdo, $k, $cuts[$i], $cuts[$i + 1]), $energy[$out][$l] ?? 0);
				$energy[$in][$l] = ($energy[$in][$l] ?? 0) + $v;
				$energy[$out][$l] = ($energy[$out][$l] ?? 0) - $v;
			}
		}
	}
	return $energy;
}

function buckets(array $energy, array $labels): array
{
	$out = [];
	foreach (array_merge(array_keys(FLOWS), isset($energy['free']) ? ['free', 'home_free', 'home_rest'] : []) as $k) {
		$v = array_map(fn($l) => round($energy[$k][$l] ?? 0, 5), $labels);
		$out[$k] = ['data' => $v, 'total' => round(array_sum($v), 5)];
	}
	return $out;
}

$a = $_GET['a'] ?? '';

try {
	switch ($a) {
	case 'live':
		$r = db($cfg)->query('SELECT ts, data FROM fox_live WHERE id = 1')->fetch();
		if (!$r) out(['error' => 'no data yet'], 503);
		$age = time() - (int)$r['ts'];
		out(['ts' => (int)$r['ts'], 'age' => $age, 'stale' => $age > ($cfg['stale'] ?? 60),
			'data' => json_decode($r['data'], true)]);

	case 'day':
		$d = DateTimeImmutable::createFromFormat('!Y-m-d', $_GET['date'] ?? '', $tz) ?: new DateTimeImmutable('today', $tz);
		$from = $d->getTimestamp();
		$to   = $d->modify('+1 day')->getTimestamp();   // DST-safe (23/25 h days)
		$pdo  = db($cfg);

		$st = $pdo->prepare('SELECT ts, pv, load_p, g_imp - g_exp AS grid, b_dis - b_chg AS bat, soc, ct2, grid_v, bat_v, pv1_v, pv2_v
			FROM fox_minute WHERE ts >= ? AND ts < ? ORDER BY ts');
		$st->execute([$from, $to]);
		$r1 = fn($v) => $v === null ? null : round($v, 1);
		$r2 = fn($v) => $v === null ? null : round($v, 2);   // W
		$power = [];
		foreach ($st as $r) {
			$power[] = [(int)$r['ts'], $r2($r['pv']), $r2($r['load_p']), $r2($r['grid']), $r2($r['bat']), $r1($r['soc']), $r2($r['ct2']), $r1($r['grid_v']), $r1($r['bat_v']), $r1($r['pv1_v']), $r1($r['pv2_v'])];
		}
		$labels = [];
		for ($t = $from; $t < $to; $t += 3600) $labels[] = date('Y-m-d H', $t);
		$labels = array_values(array_unique($labels));   // DST fall-back repeats an hour
		out(['date' => $d->format('Y-m-d'), 'from' => $from, 'to' => $to,
			'labels' => array_map(fn($l) => substr($l, 11) . ':00', $labels),
			'energy' => buckets(splitFree($pdo, energy($pdo, $from, $to, 'Y-m-d H'), freeWindows($cfg, $tz, $from, $to), 'Y-m-d H'), $labels),
			'power' => $power]);

	case 'month':
		$d = DateTimeImmutable::createFromFormat('!Y-m', $_GET['month'] ?? '', $tz) ?: new DateTimeImmutable('first day of this month midnight', $tz);
		$from = $d->getTimestamp();
		$to   = $d->modify('+1 month')->getTimestamp();
		$labels = [];
		for ($x = $d; $x->getTimestamp() < $to; $x = $x->modify('+1 day')) $labels[] = $x->format('Y-m-d');
		$pdo = db($cfg);
		out(['month' => $d->format('Y-m'), 'labels' => array_map(fn($l) => (int)substr($l, 8), $labels),
			'energy' => buckets(splitFree($pdo, energy($pdo, $from, $to, 'Y-m-d'), freeWindows($cfg, $tz, $from, $to), 'Y-m-d'), $labels)]);

	case 'year':
		$y = preg_match('/^\d{4}$/', $_GET['year'] ?? '') ? (int)$_GET['year'] : (int)date('Y');
		$d = (new DateTimeImmutable('now', $tz))->setDate($y, 1, 1)->setTime(0, 0);
		$from = $d->getTimestamp();
		$to   = $d->modify('+1 year')->getTimestamp();
		$labels = [];
		for ($m = 1; $m <= 12; $m++) $labels[] = sprintf('%04d-%02d', $y, $m);
		$pdo = db($cfg);
		out(['year' => $y, 'labels' => ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
			'energy' => buckets(splitFree($pdo, energy($pdo, $from, $to, 'Y-m'), freeWindows($cfg, $tz, $from, $to), 'Y-m'), $labels)]);

	default:
		out(['error' => 'unknown action'], 400);
	}
} catch (PDOException $e) {
	error_log('foxess api: ' . $e->getMessage());
	out(['error' => 'database error'], 500);
}
