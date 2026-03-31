<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>OBS Panel - Horarios</title>
  <style>
    body{font-family:system-ui,Arial,sans-serif;margin:20px;background:#fafafa;color:#111}
    .top{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
    .card{background:#fff;border:1px solid #e7e7e7;border-radius:12px;padding:14px;margin-top:12px}
    h1{margin:0;font-size:20px}
    .muted{color:#666;font-size:13px}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    input,select{padding:8px;border:1px solid #ddd;border-radius:10px}
    input[type="time"]{width:120px}
    input[type="text"]{width:220px}
    button{padding:9px 12px;border:1px solid #ddd;background:#fff;border-radius:10px;cursor:pointer}
    button:hover{background:#f3f3f3}
    .badge{display:inline-block;padding:4px 8px;border-radius:999px;border:1px solid #ddd;background:#f7f7f7;font-size:12px}
    .good{border-color:#b7e3c6;background:#eefaf2}
    .bad{border-color:#f3b7b7;background:#fff0f0}
    table{width:100%;border-collapse:collapse;margin-top:10px}
    th,td{text-align:left;padding:10px;border-bottom:1px solid #eee;font-size:13px;vertical-align:top}
    .day{margin-top:18px;font-weight:600}
    a{color:#111;text-decoration:none;border-bottom:1px dotted #999}
  </style>
</head>
<body>

<div class="top">
  <div>
    <div class="muted">Parroquia Virgen de Loreto · Panel de transmisión</div>
    <h1>Editar horario (multi-franja)</h1>
  </div>
  <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
    <a href="/obs-panel/ui/dashboard.php">Dashboard</a>
    <a href="/obs-panel/api/schedule-slots-list.php" target="_blank">Ver JSON</a>
  </div>
</div>

<div class="card">
  <div class="row">
    <div>
      <div class="muted">Token de API</div>
      <input id="token" style="width:100%;padding:10px" placeholder="Pega aquí tu token">
      <div class="muted" style="margin-top:8px;">Se guarda en este navegador (localStorage).</div>
    </div>
    <div style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
      <button onclick="loadSlots()">Cargar</button>
      <button onclick="applyMassPreset()">Aplicar horario de misas</button>
    </div>
  </div>
  <div id="msg" style="margin-top:10px;font-size:13px;"></div>
</div>

<div class="card">
  <div class="muted">Franjas</div>
  <div id="container"></div>
</div>

<script>
const STORAGE_KEY = 'obs_panel_token';
const dayMap = {1:'Lunes',2:'Martes',3:'Miércoles',4:'Jueves',5:'Viernes',6:'Sábado',7:'Domingo'};
const days = [1,2,3,4,5,6,7];

function apiUrl(path){
  const token = document.getElementById('token').value.trim();
  const sep = path.includes('?') ? '&' : '?';
  return `${path}${sep}token=${encodeURIComponent(token)}`;
}

function setMsg(text, ok=true){
  const el = document.getElementById('msg');
  el.innerHTML = ok ? `<span class="badge good">OK</span> ${text}` : `<span class="badge bad">ERROR</span> ${text}`;
}

async function fetchJsonGet(path){
  const res = await fetch(apiUrl(path), {cache:'no-store'});
  const text = await res.text();
  let data=null; try{ data=JSON.parse(text);}catch(e){}
  if(!res.ok) throw new Error(data?.error || text || `HTTP ${res.status}`);
  return data;
}

async function fetchJsonPost(path, body){
  const res = await fetch(apiUrl(path), {
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify(body),
    cache:'no-store'
  });
  const text = await res.text();
  let data=null; try{ data=JSON.parse(text);}catch(e){}
  if(!res.ok) throw new Error(data?.error || text || `HTTP ${res.status}`);
  return data;
}

function toHHMM(t){ return (t||'').toString().slice(0,5); }

function rowHtml(r){
  const en = Number(r.enabled) === 1;
  return `
    <tr data-id="${r.id}">
      <td>#${r.id}</td>
      <td><input type="time" class="start" value="${toHHMM(r.start_time)}"></td>
      <td><input type="time" class="stop" value="${toHHMM(r.stop_time)}"></td>
      <td>
        <select class="enabled">
          <option value="1" ${en?'selected':''}>Sí</option>
          <option value="0" ${!en?'selected':''}>No</option>
        </select>
      </td>
      <td><input type="text" class="label" placeholder="Etiqueta (opcional)" value="${(r.label||'').replaceAll('"','&quot;')}"></td>
      <td style="display:flex; gap:8px; flex-wrap:wrap;">
        <button onclick="saveRow(${r.id})">Guardar</button>
        <button onclick="deleteRow(${r.id})">Borrar</button>
      </td>
    </tr>
  `;
}

function newRowHtml(day){
  // id=0 significa "nuevo" en UI (no existe en DB)
  const tmpId = 'new_' + Math.random().toString(16).slice(2);
  return `
    <tr data-id="${tmpId}" data-day="${day}">
      <td>Nuevo</td>
      <td><input type="time" class="start" value="06:00"></td>
      <td><input type="time" class="stop" value="06:45"></td>
      <td>
        <select class="enabled">
          <option value="1" selected>Sí</option>
          <option value="0">No</option>
        </select>
      </td>
      <td><input type="text" class="label" placeholder="Etiqueta (opcional)"></td>
      <td style="display:flex; gap:8px; flex-wrap:wrap;">
        <button onclick="saveNew('${tmpId}', ${day})">Crear</button>
      </td>
    </tr>
  `;
}

function render(rows){
  const byDay = {};
  rows.forEach(r => {
    const d = Number(r.day_of_week);
    byDay[d] = byDay[d] || [];
    byDay[d].push(r);
  });

  const c = document.getElementById('container');
  c.innerHTML = '';

  days.forEach(d => {
    const sec = document.createElement('div');
    sec.innerHTML = `
      <div class="day">${dayMap[d]}</div>
      <table>
        <thead>
          <tr><th>ID</th><th>Inicio</th><th>Fin</th><th>Activo</th><th>Etiqueta</th><th>Acciones</th></tr>
        </thead>
        <tbody id="day_${d}">
          ${(byDay[d]||[]).map(rowHtml).join('') || `<tr><td colspan="6" class="muted">— sin franjas —</td></tr>`}
        </tbody>
      </table>
      <div style="margin-top:10px;">
        <button onclick="addSlotRow(${d})">Añadir franja</button>
      </div>
    `;
    c.appendChild(sec);
  });
}

async function loadSlots(){
  try{
    const data = await fetchJsonGet('/obs-panel/api/schedule-slots-list.php');
    render(data.rows || []);
    setMsg('Franjas cargadas');
    localStorage.setItem(STORAGE_KEY, document.getElementById('token').value.trim());
  }catch(err){
    setMsg(err.message, false);
  }
}

function addSlotRow(day){
  const tb = document.getElementById('day_' + day);
  // Si estaba vacío con “sin franjas”, lo limpiamos
  if (tb.querySelector('td[colspan="6"]')) tb.innerHTML = '';
  tb.insertAdjacentHTML('beforeend', newRowHtml(day));
}

async function saveRow(id){
  try{
    const tr = document.querySelector(`tr[data-id="${id}"]`);
    const start = tr.querySelector('.start').value;
    const stop = tr.querySelector('.stop').value;
    const enabled = Number(tr.querySelector('.enabled').value);
    const label = tr.querySelector('.label').value.trim();

    const payload = {
      id: Number(id),
      // el day_of_week no se edita en esta fila (ya viene por DB), lo resolvemos buscando el contenedor
      day_of_week: getDayOfRow(tr),
      start_time: start,
      stop_time: stop,
      enabled: enabled,
      label: label || null
    };

    await fetchJsonPost('/obs-panel/api/schedule-slots-save.php', payload);
    setMsg(`Guardado #${id}`);
    await loadSlots();
  }catch(err){
    setMsg(err.message, false);
  }
}

function getDayOfRow(tr){
  // Buscar el day por el id del tbody padre: day_X
  const tbody = tr.closest('tbody');
  const m = (tbody?.id || '').match(/^day_(\d)$/);
  return m ? Number(m[1]) : 1;
}

async function saveNew(tmpId, day){
  try{
    const tr = document.querySelector(`tr[data-id="${tmpId}"]`);
    const start = tr.querySelector('.start').value;
    const stop = tr.querySelector('.stop').value;
    const enabled = Number(tr.querySelector('.enabled').value);
    const label = tr.querySelector('.label').value.trim();

    const payload = { day_of_week: day, start_time: start, stop_time: stop, enabled, label: label || null };
    await fetchJsonPost('/obs-panel/api/schedule-slots-save.php', payload);

    setMsg(`Franja creada en ${dayMap[day]}`);
    await loadSlots();
  }catch(err){
    setMsg(err.message, false);
  }
}

async function deleteRow(id){
  if(!confirm(`¿Borrar la franja #${id}?`)) return;
  try{
    await fetchJsonPost('/obs-panel/api/schedule-slots-delete.php', { id: Number(id) });
    setMsg(`Borrada #${id}`);
    await loadSlots();
  }catch(err){
    setMsg(err.message, false);
  }
}

async function applyMassPreset(){
  // Carga el horario que definiste:
  // L-V: 05:55–06:45, 10:55–11:45, 17:55–18:45
  // S:   17:55–18:45
  // D:   08:55–10:00, 10:55–12:00, 15:55–17:00, 17:55–19:00
  // Estrategia: borrar todas las franjas existentes y recrear.
  if(!confirm('Esto reemplazará TODAS las franjas actuales por el horario de misas. ¿Continuar?')) return;

  try{
    // 1) traer y borrar todo
    const data = await fetchJsonGet('/obs-panel/api/schedule-slots-list.php');
    const rows = data.rows || [];
    for (const r of rows){
      await fetchJsonPost('/obs-panel/api/schedule-slots-delete.php', { id: Number(r.id) });
    }

    // 2) insertar preset
    const add = (day, start, stop, label, enabled=1) =>
      fetchJsonPost('/obs-panel/api/schedule-slots-save.php', { day_of_week: day, start_time: start, stop_time: stop, enabled, label });

    for (let d=1; d<=5; d++){
      await add(d,'05:55','06:45','Misa 06:00');
      await add(d,'10:55','11:45','Misa 11:00');
      await add(d,'17:55','18:45','Misa 18:00');
    }
    await add(6,'17:55','18:45','Misa 18:00');

    await add(7,'08:55','10:00','Misa 09:00');
    await add(7,'10:55','12:00','Misa 11:00');
    await add(7,'15:55','17:00','Misa 16:00');
    await add(7,'17:55','19:00','Misa 18:00');

    setMsg('Horario de misas aplicado');
    await loadSlots();
  }catch(err){
    setMsg(err.message, false);
  }
}

(function init(){
  const saved = localStorage.getItem(STORAGE_KEY);
  if(saved) document.getElementById('token').value = saved;
  loadSlots();
})();
</script>
</body>
</html>
