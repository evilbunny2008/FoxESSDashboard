// Maps the FoxESS Modbus flow's MQTT messages onto the logger's fields.
//   foxess/energy (every 60 s, retained): lifetime kWh counters, kept here until the next one
//   foxess/live   (every 1 s): power readings; each one goes on to "minute aggregate"
// Logger sign convention: grid + = import / − = export, battery + = discharge / − = charge.
const p = msg.payload;
if (!p || typeof p !== 'object') return null;
const n = v => (v === undefined || v === null || v === '' || !isFinite(Number(v))) ? null : Number(v);

if (msg.topic === 'foxess/energy') {
  context.set('energy', {
    pv_kwh:        n(p.solar_total),
    load_kwh:      n(p.load_total),
    import_kwh:    n(p.grid_import_total),
    export_kwh:    n(p.feed_in_total),
    charge_kwh:    n(p.battery_charge_total),
    discharge_kwh: n(p.battery_discharge_total),
  });
  return null;
}
if (msg.topic !== 'foxess/live') return null;

const grid = n(p.grid_ct);
const r = {
  pv1:      n(p.pv1_power),
  pv2:      n(p.pv2_power),
  pv1_v:    n(p.pv1_voltage),
  pv2_v:    n(p.pv2_voltage),
  pv:       n(p.pv_power),
  ct2:      n(p.ct2),                 // the second CT, on the AC-coupled array: W as the inverter reports it
  load:     n(p.load_power),
  eps:      n(p.eps_power),           // register 31012: reads as the inverter's whole AC output, not only the EPS circuits
  grid:     grid === null ? null : -grid,   // grid_ct is + export, so flip it
  battery:  n(p.battery_power),             // already + discharge / − charge
  soc:      n(p.battery_soc),
  bat_v:    n(p.battery_voltage),
  bat_temp: n(p.battery_temp),
  inv_temp: n(p.inverter_temp),
  grid_v:   n(p.grid_voltage),
  freq:     n(p.grid_frequency),
  ...(context.get('energy') || {}),
};
if (r.pv === null && (r.pv1 !== null || r.pv2 !== null)) r.pv = (r.pv1 || 0) + (r.pv2 || 0);

node.status({ text: `PV ${r.pv ?? '–'} W · grid ${r.grid ?? '–'} W · SoC ${r.soc ?? '–'} %` + (context.get('energy') ? '' : ' · no counters yet') });
msg.payload = r;
return msg;
