<?php
require __DIR__ . '/auth.php';
$me  = require_login();
$cfg = require __DIR__ . '/config.php';
$title = $cfg['title'] ?? 'Solar Monitor';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?></title>
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="icon" href="favicon-32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<meta name="theme-color" content="#c9821f">
<style>
:root {
	--bg: #f6f7f9; --card: #fff; --text: #1b1f24; --muted: #6a737d; --line: #e3e6ea; --accent: #c9821f;
	--pv: #e9a23b; --ac: #8fb339; --load: #3a6ea5; --imp: #d1495b; --exp: #2a9d8f; --chg: #7b5ea7; --dis: #b48ad8; --soc: #6a737d; --free: #f2a7b0; --hfree: #9dbfe0; --inv: #a0522d;
}
@media (prefers-color-scheme: dark) {
	:root { --bg: #111418; --card: #1a1f25; --text: #e6e8eb; --muted: #8b949e; --line: #2b323a; --accent: #e0a040;
		--pv: #f0b85a; --ac: #b5d65a; --load: #6ea4dc; --imp: #ef6f7f; --exp: #4cc3b4; --chg: #a58bd0; --dis: #c9aef0; --soc: #8b949e; --free: #8e3a46; --hfree: #3d6288; --inv: #d9875f; }
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.4 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 1100px; margin: 0 auto; padding: 16px; }
header { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
h1 { font-size: 20px; margin: 0; font-weight: 600; }
#dot { width: 9px; height: 9px; border-radius: 50%; background: var(--muted); }
#dot.ok { background: var(--exp); } #dot.err { background: var(--imp); }
#upd { color: var(--muted); font-size: 13px; margin-left: auto; }
header form { margin: 0; }
.out { border: 1px solid var(--line); background: var(--card); color: var(--muted); border-radius: 8px; padding: 5px 10px; font: inherit; font-size: 13px; cursor: pointer; }
.out:hover { color: var(--text); }
.tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 16px; }
.card { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; }
.tile .name { font-weight: 600; display: flex; align-items: center; gap: 8px; }
.tile .name i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.tile .pw { font-size: 32px; font-weight: 650; font-variant-numeric: tabular-nums; margin: 4px 0 0; }
.tile .dir { font-size: 13px; font-weight: 600; }
.tile .meta, .tile .today { color: var(--muted); font-size: 13px; font-variant-numeric: tabular-nums; }
.tile .today { margin-top: 6px; border-top: 1px solid var(--line); padding-top: 6px; }
.bar { height: 6px; border-radius: 3px; background: var(--line); margin: 6px 0 2px; overflow: hidden; }
.bar b { display: block; height: 100%; width: 0; background: var(--chg); transition: width .4s; }
.imp { color: var(--imp); } .free { color: var(--free); } .exp { color: var(--exp); } .chg { color: var(--chg); } .dis { color: var(--chg); } .pvc { color: var(--pv); } .acc { color: var(--ac); }
.controls { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 12px; }
.seg { display: inline-flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: var(--card); }
.seg button { border: 0; background: none; color: var(--text); padding: 7px 12px; font: inherit; cursor: pointer; }
.seg button + button { border-left: 1px solid var(--line); }
.seg button.on { background: var(--accent); color: #fff; }
.nav { display: inline-flex; align-items: center; gap: 6px; }
.nav button { border: 1px solid var(--line); background: var(--card); color: var(--text); border-radius: 8px; width: 34px; height: 34px; font-size: 16px; cursor: pointer; }
#period { min-width: 130px; text-align: center; font-weight: 600; }
.card h2 { font-size: 14px; margin: 0 0 8px; color: var(--muted); font-weight: 600; }
.chart { position: relative; height: 300px; }
.stack { display: grid; gap: 12px; }
.sums { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px 16px; }
.sums div { font-variant-numeric: tabular-nums; }
.sums span { display: block; color: var(--muted); font-size: 13px; }
.sums b { font-size: 20px; font-weight: 650; }
.sums i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; }
.sums .br { grid-column: 1 / -1; margin-top: -10px; }   /* starts a new row; the margin cancels its extra gap */
#err { color: var(--imp); }
@media (max-width: 560px) { .chart { height: 240px; } .tile .pw { font-size: 28px; } }
</style>
</head>
<body>
<main>
	<header><span id="dot"></span><h1><?= htmlspecialchars($title) ?></h1><span id="upd"></span>
		<form method="post" action="login.php"><button class="out" name="action" value="logout" title="Signed in as <?= htmlspecialchars($me) ?>">Sign out</button></form></header>
	<section class="tiles" id="tiles"></section>

	<div class="controls">
		<div class="seg" id="view"><button data-v="day" class="on">Day</button><button data-v="month">Month</button><?= empty($cfg['bill_cycle']) ? '' : '<button data-v="bill">Bill</button>' ?><button data-v="year">Year</button></div>
		<div class="nav"><button id="prev" aria-label="Previous">‹</button><span id="period"></span><button id="next" aria-label="Next">›</button></div>
		<span id="err"></span>
	</div>

	<div class="stack">
		<div class="card" id="powerCard"><h2>Power (1-minute average, W)</h2><div class="chart"><canvas id="power"></canvas></div></div>
		<div class="card" id="voltCard"><h2>Voltage (1-minute average, V)</h2><div class="chart"><canvas id="volt"></canvas></div></div>
		<div class="card"><h2 id="energyTitle">Energy (kWh)</h2><div class="chart"><canvas id="energy"></canvas></div></div>
		<div class="card"><h2>Totals for period</h2><div class="sums" id="totals"></div></div>
	</div>
</main>
<script src="chart.js"></script>
<script>
const TZ = <?= json_encode($cfg['tz']) ?>;
const BAT = <?= json_encode((bool)($cfg['battery'] ?? true)) ?>;
const STRINGS = <?= (int)($cfg['strings'] ?? 2) ?>;
const AC = <?= json_encode((bool)($cfg['ac'] ?? false)) ?>;   // AC-coupled array on the inverter's CT2
const INV = <?= json_encode((bool)($cfg['inverter_output'] ?? false)) ?>;   // eps is the inverter's whole AC output
// free grid import windows, local [start, end) in minutes since midnight
const FREE = <?= json_encode(array_map(fn($w) => array_map(fn($t) => (int)explode(':', $t)[0] * 60 + (int)(explode(':', $t)[1] ?? 0), $w), $cfg['free_import'] ?? [])) ?>;
const isFree = (d = new Date()) => {
	const [h, m] = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: TZ }).split(':').map(Number);
	return FREE.some(([a, b]) => h * 60 + m >= a && h * 60 + m < b);
};
const css = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
const fmt = (v, d = 0) => v == null || !isFinite(v) ? '–' : Number(v).toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d });
// a W or Wh figure: up to 2 decimals below 10 and 1 below 100, only as many as the reading has
const w1 = x => {
	const a = Math.abs(x), d = a < 9.995 ? 2 : a < 99.95 ? 1 : 0;
	return a < 0.005 ? '0' : Number(x).toLocaleString(undefined, { maximumFractionDigits: d });
};
const kw = w => w == null ? '– W' : Math.abs(w) >= 1000 ? fmt(Math.abs(w) / 1000, 2) + ' kW' : w1(Math.abs(w)) + ' W';
const kwh = e => e == null ? '–' : Math.abs(e) < 0.9995 ? w1(e * 1000) + ' Wh' : fmt(e, 2) + ' kWh';   // energy given in kWh
// Lines are joined across up to 15 missing minutes, dotted where readings are missing; longer gaps stay blank.
// (Chart.js ignores the spanGaps limit once segments are styled, so the long ones are drawn clear.)
const JOIN_MAX = 16.5 / 60;   // hours between readings
const hop = c => c.p1.parsed.x - c.p0.parsed.x, clear = c => hop(c) > JOIN_MAX ? 'transparent' : undefined;
const JOIN = { spanGaps: JOIN_MAX, segment: { borderDash: c => hop(c) > 1.5 / 60 || c.p1.raw?.rep ? [2, 3] : undefined, borderColor: clear, backgroundColor: clear } };
const money = d => Math.abs(d) < 0.995 ? Number(d * 100).toLocaleString(undefined, { maximumFractionDigits: 1 }) + 'c' : '$' + fmt(d, 2);   // given in dollars
const IDLE = 20;   // W below which grid/battery show as idle
// all API calls go through here; an expired login bounces to the sign-in page
async function api(q) {
	const r = await fetch('api.php?' + q);
	if (r.status === 401) { location.href = 'login.php'; throw new Error('login required'); }
	return r;
}
const ymd = d => d.toLocaleDateString('en-CA', { timeZone: TZ });  // YYYY-MM-DD in site tz

// energy flows: sources plot above zero, where the energy went plots below
const FLOWS = [
	{ k: 'import',    label: FREE.length ? 'Grid import (paid)' : 'Grid import', c: '--imp', sign: 1 },
	{ k: 'free',      label: 'Grid import (free)', c: '--free', sign: 1, free: true },
	{ k: 'export',    label: 'Grid export',       c: '--exp',  sign: -1 },
	{ k: 'charge',    label: 'Battery charge',    c: '--chg',  sign: -1, bat: true },
	{ k: 'discharge', label: 'Battery discharge', c: '--dis',  sign: 1, bat: true },
	{ k: 'pv',        label: AC ? 'Solar (DC)' : 'Solar', c: '--pv', sign: 1 },
	{ k: 'ac',        label: 'Solar (AC)',        c: '--ac',   sign: 1, ac: true },
	...(FREE.length ? [
		{ k: 'home_rest', label: 'Home (other times)', c: '--load',  sign: -1 },
		{ k: 'home_free', label: 'Home (free period)', c: '--hfree', sign: -1 },
	] : [{ k: 'load', label: 'Home',              c: '--load', sign: -1 }]),
].filter(f => (BAT || !f.bat) && (AC || !f.ac) && (FREE.length || !f.free));   // same order as the Shelly dashboard: mains, battery, solar (+ home)

const COST = <?= json_encode(!empty($cfg['import_rates'])) ?>;   // import rates are configured
const BILL = <?= (int)($cfg['bill_cycle'][1] ?? 0) ?>;   // days in a billing period
const FEE = <?= json_encode(!empty($cfg['daily_fee'])) ?>, REBATE = <?= json_encode(!empty($cfg['daily_rebate'])) ?>, CREDIT = <?= json_encode(!empty($cfg['import_credit'])) ?>;   // fixed daily charges are configured
const EARN = <?= json_encode(!empty($cfg['export_rates'])) ?>;   // paid export windows are configured
let view = 'day', cur = new Date(ymd(new Date()) + 'T12:00:00'), todayE = null;
let powerChart, voltChart, energyChart;

Chart.defaults.color = css('--muted');
Chart.defaults.borderColor = css('--line');
Chart.defaults.font.family = 'system-ui, sans-serif';

// ---------- live tiles ----------
const TILES = [['grid', 'Grid', '--imp'], ['load', 'Home', '--load'], ['pv', AC ? 'Solar (DC)' : 'Solar', '--pv']]
	.concat(AC ? [['ac', 'Solar (AC)', '--ac']] : [], BAT ? [['bat', 'Battery', '--chg']] : []);
document.getElementById('tiles').innerHTML = TILES.map(([id, name, c]) => `
	<div class="card tile" id="t-${id}">
		<div class="name"><i style="background:var(${c})"></i>${name}</div>
		<div class="pw">–</div><div class="dir">&nbsp;</div>
		<div class="meta">&nbsp;</div><div class="today">&nbsp;</div>
	</div>`).join('');

function tile(id, pw, pwCls, dir, dirCls, meta, today) {
	const t = document.getElementById('t-' + id); if (!t) return;
	const set = (sel, html, cls) => { const e = t.querySelector(sel); e.innerHTML = html; if (cls !== undefined) e.className = sel.slice(1) + ' ' + cls; };
	set('.pw', pw, pwCls); set('.dir', dir || '&nbsp;', dirCls); set('.meta', meta || '&nbsp;');
	if (today) set('.today', today);
}
const T = (k, d = 1) => todayE ? fmt(todayE[k].total, d) : '–';

async function live() {
	const dot = document.getElementById('dot'), upd = document.getElementById('upd');
	let d;
	try { const r = await api('a=live'); d = await r.json(); if (!r.ok) throw new Error(d.error); }
	catch (e) { dot.className = 'err'; upd.textContent = e.message || 'offline'; return; }
	const v = d.data;

	const pv = v.pv ?? 0, strs = [];
	for (let s = 1; s <= STRINGS; s++) strs.push(`PV${s} ${kw(v['pv' + s])}`);
	tile('pv', kw(pv), pv > IDLE ? 'pvc' : '', pv > IDLE ? 'Generating' : 'Idle', '', strs.join(' · '),
		`Today: <span class="pvc">${T('pv')} kWh</span>`);

	if (AC) {
		// the inverter's CT2 reads a few watts either way at night: nothing below zero is production
		const ac = v.ct2 == null ? null : Math.max(0, v.ct2);
		const both = todayE ? fmt(todayE.pv.total + todayE.ac.total, 1) : '–';
		tile('ac', kw(ac), ac > IDLE ? 'acc' : '', ac == null ? 'No reading' : ac > IDLE ? 'Generating' : 'Idle', '',
			`Both arrays now: ${kw(pv + (ac ?? 0))}`,
			`Today: <span class="acc">${T('ac', 2)} kWh</span> · both ${both} kWh`);
	}

	// the inverter's AC side: + sending power out, − drawing it in to charge the battery
	const inv = INV ? v.eps : null;
	tile('load', kw(v.load), '', inv == null ? '' : `Inverter ${inv < 0 ? 'in' : 'out'} ${kw(inv)}`, '', v.inv_temp != null ? `Inverter ${fmt(v.inv_temp, 1)} °C` : '',
		FREE.length ? `Today: ${T('home_rest')} + ${T('home_free')} free period kWh` : `Today: ${T('load')} kWh`);

	const g = v.grid ?? 0, gc = Math.abs(g) < IDLE ? '' : g > 0 ? 'imp' : 'exp';
	const fr = FREE.length && isFree();
	tile('grid', kw(g), gc, (gc ? (g > 0 ? 'Importing' : 'Exporting') : 'Idle') + (fr ? ' · free import now' : ''), gc,
		[v.grid_v != null && fmt(v.grid_v, 1) + ' V', v.freq != null && fmt(v.freq, 2) + ' Hz'].filter(Boolean).join(' · '),
		`Today: <span class="imp">in ${T('import')}</span>` + (FREE.length ? ` <span class="free">+ ${T('free')} free</span>` : '') +
		` · <span class="exp">out ${T('export')}</span> kWh` + (COST && todayE ? ` · cost ${money(todayE.cost.total)}` : '') + (EARN && todayE ? ` · earned ${money(todayE.earn.total)}` : ''));

	if (BAT) {
		const b = v.battery ?? 0, bc = Math.abs(b) < IDLE ? '' : 'chg';
		tile('bat', fmt(v.soc) + ' %', '', bc ? (b < 0 ? 'Charging ' : 'Discharging ') + kw(b) : 'Idle', bc,
			`<div class="bar"><b style="width:${Math.max(0, Math.min(100, v.soc ?? 0))}%"></b></div>` +
			[v.bat_v != null && fmt(v.bat_v, 1) + ' V', v.bat_temp != null && fmt(v.bat_temp, 1) + ' °C'].filter(Boolean).join(' · '),
			`Today: <span class="chg">+${T('charge')}</span> · <span class="chg">−${T('discharge')}</span> kWh`);
	}

	dot.className = d.stale ? 'err' : 'ok';
	const at = new Date(d.ts * 1000).toLocaleTimeString();
	upd.textContent = d.stale ? `no data since ${at}` : at;
}

// ---------- history ----------
document.getElementById('view').onclick = e => {
	const b = e.target.closest('button'); if (!b) return; view = b.dataset.v;
	[...b.parentNode.children].forEach(x => x.classList.toggle('on', x === b)); load();
};
const step = n => {
	if (view === 'day') cur.setDate(cur.getDate() + n);
	else if (view === 'month') cur.setMonth(cur.getMonth() + n, 1);
	else if (view === 'bill') cur.setDate(cur.getDate() + n * BILL);
	else cur.setFullYear(cur.getFullYear() + n);
	load();
};
document.getElementById('prev').onclick = () => step(-1);
document.getElementById('next').onclick = () => step(1);

function periodParam() {
	const s = ymd(cur);
	if (view === 'day') return ['date', s, cur.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })];
	if (view === 'month') return ['month', s.slice(0, 7), cur.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })];
	if (view === 'bill') return ['date', s, '…'];   // the reply says which days the bill covers
	return ['year', s.slice(0, 4), s.slice(0, 4)];
}

let loads = 0;   // replies can arrive out of order: only the newest request may draw
async function load() {
	const id = ++loads;
	const [k, v, label] = periodParam();
	document.getElementById('period').textContent = label;
	for (const c of ['powerCard', 'voltCard']) document.getElementById(c).style.display = view === 'day' ? '' : 'none';
	const err = document.getElementById('err'); err.textContent = '';
	let d;
	try {
		const r = await api(`a=${view}&${k}=${v}`); d = await r.json();
		if (!r.ok) throw new Error(d.error || r.status);
	} catch (e) { if (id === loads) err.textContent = 'Could not load data: ' + e.message; return; }
	if (id !== loads) return;

	if (view === 'bill') {
		const day = (v, o = {}) => new Date(v + 'T12:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', ...o });
		document.getElementById('period').textContent = day(d.start) + ' – ' + day(d.end, { year: 'numeric' });
	}
	if (view === 'day') { drawPower(d); drawVolts(d); }
	drawEnergy(d);
	drawTotals(d);
}

// every third hour by the clock, so the labels stay right on days when daylight saving starts or ends
function hourTicks(d) {
	const out = [];
	for (let x = 0; x * 3600 < d.to - d.from; x++) {
		const h = Number(new Date((d.from + x * 3600) * 1000).toLocaleTimeString('en-GB', { hour: '2-digit', hourCycle: 'h23', timeZone: TZ }).slice(0, 2));
		if (h % 3 === 0) out.push({ value: x, at: String(h).padStart(2, '0') + ':00' });
	}
	return [...out, { value: (d.to - d.from) / 3600, at: '24:00' }];
}

function drawPower(d) {
	const x = r => (r[0] - d.from) / 3600;
	const line = (label, c, idx, extra = {}) => ({
		label, borderColor: css(c), backgroundColor: css(c), borderWidth: 1.5, pointRadius: 0, ...JOIN,
		data: d.power.filter(r => r[idx] != null).map(r => ({ x: x(r), y: r[idx], rep: r[11] })), ...extra
	});
	const ds = [line('Grid (+ import)', '--imp', 3)];
	if (BAT) ds.push(line('Battery (+ discharge)', '--chg', 4));
	ds.push(line(AC ? 'Solar (DC)' : 'Solar', '--pv', 1, { fill: 'origin', backgroundColor: css('--pv') + '40' }));
	if (AC) ds.push(line('Solar (AC)', '--ac', 6, { fill: 'origin', backgroundColor: css('--ac') + '40' }));
	ds.push(line('Home', '--load', 2));
	if (INV) ds.push(line('Inverter (+ out)', '--inv', 12));
	if (BAT) ds.push(line('SoC %', '--soc', 5, { yAxisID: 'soc', borderDash: [4, 3], borderWidth: 1 }));
	const opt = {
		responsive: true, maintainAspectRatio: false, animation: false, parsing: false, normalized: true,
		interaction: { mode: 'nearest', axis: 'x', intersect: false },
		scales: {
			x: { type: 'linear', min: 0, max: (d.to - d.from) / 3600, afterBuildTicks: ax => { ax.ticks = hourTicks(d); }, ticks: { callback: (v, i, t) => t[i].at } },
			y: { title: { display: true, text: 'W' } },
			soc: { display: BAT, position: 'right', min: 0, max: 100, grid: { drawOnChartArea: false }, title: { display: true, text: 'SoC %' } }
		},
		plugins: {
			legend: { labels: { boxWidth: 12 } },
			tooltip: { callbacks: {
				title: it => new Date((d.from + it[0].parsed.x * 3600) * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: TZ }),
				label: it => `${it.dataset.label}: ${it.dataset.yAxisID === 'soc' ? fmt(it.parsed.y) + ' %' : w1(it.parsed.y) + ' W'}` } }
		}
	};
	if (powerChart) { powerChart.data.datasets = ds; powerChart.options = opt; powerChart.update(); }
	else powerChart = new Chart(document.getElementById('power'), { type: 'line', data: { datasets: ds }, options: opt });
}

// grid, battery and PV string voltage: far apart in level, so each gets its own axis
function drawVolts(d) {
	const line = (label, c, idx, axis) => ({
		label, borderColor: css(c), backgroundColor: css(c), borderWidth: 1.5, pointRadius: 0, ...JOIN, yAxisID: axis,
		data: d.power.filter(r => r[idx] != null).map(r => ({ x: (r[0] - d.from) / 3600, y: r[idx], rep: r[11] }))
	});
	const ds = [line('Grid', '--imp', 7, 'y')];
	if (BAT) ds.push(line('Battery', '--chg', 8, 'bat'));
	for (let s = 1; s <= Math.min(STRINGS, 2); s++) ds.push(line(STRINGS > 1 ? `Solar PV${s}` : 'Solar (DC)', s === 1 ? '--pv' : '--ac', 8 + s, 'pv'));
	const hasPv = ds.some(x => x.yAxisID === 'pv' && x.data.length);
	const opt = {
		responsive: true, maintainAspectRatio: false, animation: false, parsing: false, normalized: true,
		interaction: { mode: 'nearest', axis: 'x', intersect: false },
		scales: {
			x: { type: 'linear', min: 0, max: (d.to - d.from) / 3600, afterBuildTicks: ax => { ax.ticks = hourTicks(d); }, ticks: { callback: (v, i, t) => t[i].at } },
			y: { title: { display: true, text: 'Grid V' }, grace: '5%' },
			bat: { display: BAT, position: 'right', grace: '5%', grid: { drawOnChartArea: false }, title: { display: true, text: 'Battery V' } },
			pv: { display: hasPv, position: 'right', grace: '5%', grid: { drawOnChartArea: false }, title: { display: true, text: 'Solar V' } }
		},
		plugins: {
			legend: { labels: { boxWidth: 12 } },
			tooltip: { callbacks: {
				title: it => new Date((d.from + it[0].parsed.x * 3600) * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: TZ }),
				label: it => `${it.dataset.label}: ${fmt(it.parsed.y, 1)} V` } }
		}
	};
	if (voltChart) { voltChart.data.datasets = ds; voltChart.options = opt; voltChart.update(); }
	else voltChart = new Chart(document.getElementById('volt'), { type: 'line', data: { datasets: ds }, options: opt });
}

function drawEnergy(d) {
	document.getElementById('energyTitle').textContent =
		`Energy per ${view === 'day' ? 'hour' : view === 'year' ? 'month' : 'day'} (kWh): sources above, uses below`;
	const data = {
		labels: d.labels,
		datasets: FLOWS.map(f => ({
			label: f.label, data: d.energy[f.k].data.map(x => x * f.sign),
			backgroundColor: css(f.c), borderRadius: 2, stack: 'flow'   // one stack: sources go above zero, uses below, in a single column
		}))
	};
	const opt = {
		responsive: true, maintainAspectRatio: false, animation: false,
		interaction: { mode: 'index', intersect: false },
		scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, ticks: { callback: v => fmt(Math.abs(v), 1) } } },
		plugins: { legend: { labels: { boxWidth: 12 } }, tooltip: { callbacks: { label: it => `${it.dataset.label}: ${kwh(Math.abs(it.parsed.y))}`,
			footer: it => [[d.energy.cost?.data, 'Import cost'], [d.energy.earn?.data, 'Export earnings'], [d.daily.fee, 'Connection fee'], [d.daily.credit, 'Low-import credit'], [d.daily.rebate, 'Rebate']]
				.map(([a, l]) => [l, it.length ? a?.[it[0].dataIndex] : 0]).filter(x => x[1] >= 0.0005).map(([l, v]) => `${l}: ${money(v)}`) } } }
	};
	if (energyChart) { energyChart.data = data; energyChart.options = opt; energyChart.update(); }
	else energyChart = new Chart(document.getElementById('energy'), { type: 'bar', data, options: opt });
}

// the sum of a period: [label, value]. Like a power bill, a cost is positive and being in credit is
// negative. With a rebate it is given both with and without, as a retailer's own figures may leave it out
function netCost(net, rebate, note = '') {
	const label = 'Net cost' + note, usd = v => (v <= -0.005 ? '-$' : '$') + fmt(Math.abs(v), 2);
	if (!REBATE) return [label, (net >= 0.0005 ? '-' : '') + money(Math.abs(net))];
	return [label + ' (with / without rebate)', usd(-net) + ' / ' + usd(rebate - net)];
}
// one figure, or two while today's low-import credit can still go either way
const netCosts = (net, daily) => (daily.credit_open > 0 ? [[net + daily.credit_open, ' if credit earned'], [net, ' if credit missed']] : [[net]])
	.map(([v, note]) => netCost(v, daily.rebate_total, note));

function drawTotals(d) {
	const t = k => d.energy[k].total;
	const solar = t('pv') + (AC ? t('ac') : 0);
	const imp = t('import') + (FREE.length ? t('free') : 0);
	const net = (EARN ? t('earn') : 0) + d.daily.credit_total + d.daily.rebate_total - (COST ? t('cost') : 0) - d.daily.fee_total;
	const pct = (a, b) => b > 0 ? fmt(Math.max(0, Math.min(100, a / b * 100))) + ' %' : '–';
	const cell = (label, val, c) => `<div><span>${c ? `<i style="background:var(${c})"></i>` : ''}${label}</span><b>${val}</b></div>`;
	const BR = '<div class="br"></div>';   // a row each for the grid, battery, solar, home and money
	const flows = (...ks) => FLOWS.filter(f => ks.includes(f.k)).map(f => cell(f.label, kwh(t(f.k)), f.c)).join('');
	document.getElementById('totals').innerHTML =
		flows('import', 'free') + (FREE.length ? cell('Grid import (total)', kwh(imp)) : '') +
		flows('export') + (EARN ? cell('Grid export (paid)', kwh(t('paid'))) : '') +
		BR + (BAT ? flows('charge', 'discharge') + BR : '') +
		flows('pv', 'ac') + (AC ? cell('Solar (total)', kwh(solar)) : '') +
		cell('Self-consumption', pct(solar - t('export'), solar)) +
		BR + flows('home_rest', 'home_free', 'load') + (FREE.length ? cell('Home (total)', kwh(t('load'))) : '') +
		cell('Self-sufficiency', pct(t('load') - imp, t('load'))) +
		(COST || EARN || FEE || REBATE || CREDIT ? BR : '') +
		(COST ? cell('Import cost', money(t('cost'))) : '') +
		(EARN ? cell('Export earnings', money(t('earn'))) : '') +
		(FEE ? cell('Connection fee', money(d.daily.fee_total)) : '') +
		(CREDIT ? cell('Low-import credit', d.daily.credit_total == null ? '–' : '$' + fmt(d.daily.credit_total, 2)) : '') +
		((COST || FEE) && (EARN || CREDIT || REBATE) ? netCosts(net, d.daily).map(n => cell(...n)).join('') : '');
}

async function today() {
	try { const r = await api('a=day&date=' + ymd(new Date())); if (r.ok) todayE = (await r.json()).energy; } catch {}
}

today().then(live);
load();
setInterval(live, 2000);
setInterval(() => { today(); if (view === 'day' && ymd(cur) === ymd(new Date())) load(); }, 60000);
</script>
</body>
</html>
