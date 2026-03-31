const statusEl = document.getElementById('obsStatus');
const labelEl  = document.getElementById('obsLabel');
const metaEl   = document.getElementById('obsMeta');

function mapState(data) {
  if (!data.obsReachable) return 'down';
  if (!data.ok || data.error) return 'error';
  if (data.transition) return 'working';
  if (data.streaming) return 'streaming';
  return 'idle';
}

async function refreshStatus() {
  try {
    const res = await fetch('status.php', { cache: 'no-store' });
    const data = await res.json();

    const state = mapState(data);
    statusEl.dataset.state = state;

    labelEl.textContent = data.message || '—';
    metaEl.textContent  = 'Última verificación: ' +
      new Date(data.checkedAt).toLocaleTimeString();

  } catch (e) {
    statusEl.dataset.state = 'down';
    labelEl.textContent = 'Error de conexión';
    metaEl.textContent = '';
  }
}

async function startStream() {
  await fetch('stream-start.php');
  refreshStatus();
}

async function stopStream() {
  await fetch('stream-stop.php');
  refreshStatus();
}

// polling cada 3s
setInterval(refreshStatus, 3000);
refreshStatus();
