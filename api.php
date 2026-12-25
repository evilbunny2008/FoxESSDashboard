<?php
// JSON API for the FoxESS dashboard.
//   ?a=live                         latest reading (fox_live, refreshed by the Node-RED logger)
//   ?a=day&date=YYYY-MM-DD          minute power curve + hourly energy for one local day
//   ?a=month&month=YYYY-MM          daily energy for one month
//   ?a=year&year=YYYY               monthly energy for one year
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

function buckets(array $energy, array $labels): array
{
	$out = [];
	foreach (FLOWS as $k => $_) {
		$v = array_map(fn($l) => round($energy[$k][$l] ?? 0, 3), $labels);
		$out[$k] = ['data' => $v, 'total' => round(array_sum($v), 2)];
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

		$st = $pdo->prepare('SELECT ts, pv, load_p, g_imp - g_exp AS grid, b_dis - b_chg AS bat, soc, ct2
			FROM fox_minute WHERE ts >= ? AND ts < ? ORDER BY ts');
		$st->execute([$from, $to]);
		$r1 = fn($v) => $v === null ? null : round($v, 1);
		$power = [];
		foreach ($st as $r) {
			$power[] = [(int)$r['ts'], $r1($r['pv']), $r1($r['load_p']), $r1($r['grid']), $r1($r['bat']), $r1($r['soc']), $r1($r['ct2'])];
		}
		$labels = [];
		for ($t = $from; $t < $to; $t += 3600) $labels[] = date('Y-m-d H', $t);
		$labels = array_values(array_unique($labels));   // DST fall-back repeats an hour
		out(['date' => $d->format('Y-m-d'), 'from' => $from, 'to' => $to,
			'labels' => array_map(fn($l) => substr($l, 11) . ':00', $labels),
			'energy' => buckets(energy($pdo, $from, $to, 'Y-m-d H'), $labels), 'power' => $power]);

	case 'month':
		$d = DateTimeImmutable::createFromFormat('!Y-m', $_GET['month'] ?? '', $tz) ?: new DateTimeImmutable('first day of this month midnight', $tz);
		$from = $d->getTimestamp();
		$to   = $d->modify('+1 month')->getTimestamp();
		$labels = [];
		for ($x = $d; $x->getTimestamp() < $to; $x = $x->modify('+1 day')) $labels[] = $x->format('Y-m-d');
		out(['month' => $d->format('Y-m'), 'labels' => array_map(fn($l) => (int)substr($l, 8), $labels),
			'energy' => buckets(energy(db($cfg), $from, $to, 'Y-m-d'), $labels)]);

	case 'year':
		$y = preg_match('/^\d{4}$/', $_GET['year'] ?? '') ? (int)$_GET['year'] : (int)date('Y');
		$d = (new DateTimeImmutable('now', $tz))->setDate($y, 1, 1)->setTime(0, 0);
		$from = $d->getTimestamp();
		$to   = $d->modify('+1 year')->getTimestamp();
		$labels = [];
		for ($m = 1; $m <= 12; $m++) $labels[] = sprintf('%04d-%02d', $y, $m);
		out(['year' => $y, 'labels' => ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
			'energy' => buckets(energy(db($cfg), $from, $to, 'Y-m'), $labels)]);

	default:
		out(['error' => 'unknown action'], 400);
	}
} catch (PDOException $e) {
	error_log('foxess api: ' . $e->getMessage());
	out(['error' => 'database error'], 500);
}
