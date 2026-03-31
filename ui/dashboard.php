<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>OBS Panel - Dashboard</title>
  <style>
    body { font-family: system-ui, Arial, sans-serif; margin: 20px; background:#fafafa; color:#111; }
    .top { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
    h1 { margin: 0; font-size: 20px; }
    .link { text-decoration:none; color:#111; border-bottom:1px dotted #999; }
    .card { background:#fff; border:1px solid #e7e7e7; border-radius:12px; padding:14px; }
    .grid { display:grid; grid-template-columns: 1fr 1fr; gap:14px; margin-top:14px; }
    .row { display:grid; grid-template-columns: 1fr auto auto; gap:10px; align-items:end; }
    .muted { color:#666; font-size:13px; }
    input { width:100%; padding:10px; border:1px solid #ddd; border-radius:10px; }
    select, button { padding:10px 12px; border:1px solid #ddd; background:#fff; border-radius:10px; cursor:pointer; }
    button:hover { background:#f3f3f3; }
    .badges { display:flex; gap:8px; flex-wrap:wrap; margin-top:10px; }
    .badge { display:inline-block; padding:4px 10px; border-radius:999px; font-size:12px; border:1px solid #ddd; background:#f7f7f7; }
    .good { border-color:#b7e3c6; background:#eefaf2; }
    .bad  { border-color:#f3b7b7; background:#fff0f0; }
    .warn { border-color:#f4e1a1; background:#fff8e1; }
    table { width:100%; border-collapse:collapse; margin-top:10px; }
    th, td { text-align:left; padding:10px; border-bottom:1px solid #eee; font-size:13px; }
    pre { background:#0b1020; color:#e8e8e8; padding:10px; border-radius:10px; overflow:auto; font-size:12px; }
    .kpi { display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-top:10px; }
    .kpi .item { border:1px solid #eee; border-radius:12px; padding:10px; }
    .kpi .label { font-size:12px; color:#666; }
    .kpi .value { font-size:14px; margin-top:4px; }
    @media (max-width: 900px){
      .grid { grid-template-columns: 1fr; }
      .row { grid-template-columns: 1fr; align-items:stretch; }
    }
  </style>
</head>
<body>

  <div class="top">
    <h1>OBS Panel — Dashboard</h1>
    <div style="display:flex; gap:12px; flex-wrap:wrap;">
      <a class="link" href="/obs-panel/ui/schedule-1.php">Editar horario</a>
      <a class="link" href="/obs-panel/ui/">Panel base</a>
    </div>
  </div>

  <div class="card" style="margin-top:14px;">
    <div class="row">
      <div>
        <div class="muted">Token de API</div>
        <input id="token" placeholder="Pega el token (config/security.php)">
      </div>

      <div>
        <div class="muted">Auto-refresh</div>
        <select id="refresh">
          <option value="0">OFF</option>
          <option value="5">Cada 5s</option>
          <option value="10" selected>Cada 10s</option>
          <option value="30">Cada 30s</option>
          <option value="60">Cada 60s</option>
        </select>
      </div>

      <div style="display:flex; gap:10px;">
        <button onclick="loadStatus()">Actualizar</button>
        <button onclick="toggleAuto()">Auto: <span id="autoState">OFF</span></button>
      </div>
    </div>

    <div class="badges" id="badges">
      <span class="badge">—</span>
    </div>

    <div class="kpi">
      <div class="item">
        <div class="label">Hora del sistema</div>
        <div class="value" id="k_time">—</div>
      </div>
      <div class="item">
        <div class="label">Ventana de hoy</div>
        <div class="value" id="k_window">—</div>
      </div>
      <div class="item">
        <div class="label">Estado esperado</div>
        <div class="value" id="k_expected">—</div>
      </div>
      <div class="item">
        <div class="label">Próxima acción</div>
        <div class="value" id="k_next">—</div>
      </div>
    </div>

  </div>

  <div class="grid">
    <div class="card">
      <h2 style="margin:0 0 8px; font-size:16px;">Logs recientes</h2>
      <div class="muted">Últimos 10 eventos de <code>action_log</code></div>
      <table>
        <thead>
          <tr>
            <th>Fecha</th>
            <th>Acción</th>
            <th>Resultado</th>
            <th>Mensaje</th>
          </tr>
        </thead>
        <tbody id="logs">
          <tr><td colspan="4">—</td></tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h2 style="margin:0 0 8px; font-size:16px;">Respuesta JSON</h2>
      <div class="muted">Útil para depuración</div>
      <pre id="raw">—</pre>
    </div>
  </div>

<script>
let timer = null;
const dayMap = {1:'Lunes',2:'Martes',3:'Miércoles',4:'Jueves',5:'Viernes',6:'Sábado',7:'Domingo'};
function dayName(n){ return dayMap[n] || String(n); }

function apiUrl(path){
  const token = document.getElementById('token').value.trim();
  const sep = path.includes('?') ? '&' : '?';
  return `${path}${sep}token=${encodeURIComponent(token)}`;
}

function badge(text, cls=''){
  return `<span class="badge ${cls}">${text}</span>`;
}

function fmtNext(next){
  if(!next) return '—';
  const d = next.day_of_week ? dayName(Number(next.day_of_week)) : '';
  return `${next.action} — ${next.time}${d ? ' ('+d+')' : ''}`;
}

async function loadStatus(){
  const token = document.getElementById('token').value.trim();
  if(!token){
    alert('Pega el token primero');
    return;
  }

  try{
    const res = await fetch(apiUrl('/obs-panel/api/scheduler-status.php'), { cache:'no-store' });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch(e) {}

    if(!res.ok){
      throw new Error(data?.error || text || `HTTP ${res.status}`);
    }

    document.getElementById('raw').textContent = JSON.stringify(data, null, 2);

    const within = !!data.within_window;
    const obs = !!data.obs_running;
    const expected = data.expected_state || '—';

    const b = [];
    b.push(badge(`Día: ${dayName(data.day_of_week)} ${data.now}`, ''));
    b.push(badge(within ? 'Dentro de ventana' : 'Fuera de ventana', within ? 'good' : 'bad'));
    b.push(badge(obs ? 'OBS corriendo' : 'OBS parado', obs ? 'good' : 'bad'));

    // Coherencia: si esperado RUNNING pero OBS parado, o viceversa → warn
    const mismatch = (expected === 'RUNNING' && !obs) || (expected === 'STOPPED' && obs);
    b.push(badge(`Esperado: ${expected}`, mismatch ? 'warn' : ''));
    document.getElementById('badges').innerHTML = b.join(' ');

    // KPIs
    document.getElementById('k_time').textContent = data.time || '—';
    const start = data.schedule_today?.start || '—';
    const stop  = data.schedule_today?.stop || '—';
    document.getElementById('k_window').textContent = `${start} → ${stop}`;
    document.getElementById('k_expected').textContent = expected;
    document.getElementById('k_next').textContent = fmtNext(data.next_action);

    // Logs
    const logs = data.recent_logs || [];
    const tbody = document.getElementById('logs');
    if(!logs.length){
      tbody.innerHTML = `<tr><td colspan="4">Sin logs</td></tr>`;
    } else {
      tbody.innerHTML = logs.map(r => `
        <tr>
          <td>${r.event_time}</td>
          <td>${r.action}</td>
          <td>${r.result}</td>
          <td>${(r.message || '').toString().slice(0,140)}</td>
        </tr>
      `).join('');
    }

  } catch(err){
    document.getElementById('badges').innerHTML = badge('ERROR', 'bad') + ' ' + badge(String(err.message), '');
    document.getElementById('raw').textContent = String(err);
  }
}

function toggleAuto(){
  const state = document.getElementById('autoState');
  if(timer){
    clearInterval(timer);
    timer = null;
    state.textContent = 'OFF';
    return;
  }
  const sec = Number(document.getElementById('refresh').value || '10');
  if(sec <= 0){
    alert('Selecciona un intervalo > 0');
    return;
  }
  state.textContent = 'ON';
  loadStatus();
  timer = setInterval(loadStatus, sec * 1000);
}
</script>

</body>
</html>
