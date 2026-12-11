(() => {
  const button = document.getElementById('ativar-notificacoes');
  const state = document.getElementById('estado-notificacoes');
  if (!button || !state) return;

  const KEY = 'agrovigia-alertas-ja-vistos-v1';
  const ENABLED = 'agrovigia-notificacoes-ativadas';
  let notificationReady = false;
  let systemNotificationReady = false;

  async function pending() {
    const response = await fetch('/api/alertas_mobile.php', {cache: 'no-store', credentials: 'same-origin'});
    if (!response.ok) throw new Error('Não foi possível consultar os alertas.');
    return (await response.json()).alertas || [];
  }

  async function registration() {
    if (!('serviceWorker' in navigator)) return null;
    try { return await navigator.serviceWorker.register('/sw.js'); }
    catch { return null; }
  }

  function showInPage(item) {
    state.className = 'mensagem erro';
    state.textContent = `Novo alerta: ${item.texto}`;
  }

  async function poll() {
    if (!notificationReady) return;
    try {
      const items = await pending();
      const known = new Set(JSON.parse(localStorage.getItem(KEY) || '[]'));
      for (const item of items) {
        if (known.has(item.id)) continue;
        known.add(item.id);
        showInPage(item);
        if (systemNotificationReady && Notification.permission === 'granted') {
          const reg = await registration();
          if (reg) await reg.showNotification(item.titulo, {body: item.texto, icon: '/assets/icon-192.png', tag: item.id, data: {url: '/alertas.php'}});
        }
      }
      localStorage.setItem(KEY, JSON.stringify([...known].slice(-300)));
    } catch { /* mantém a fila e tenta novamente na próxima consulta */ }
  }

  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      systemNotificationReady = 'Notification' in window && window.isSecureContext;
      if (systemNotificationReady) {
        systemNotificationReady = await Notification.requestPermission() === 'granted';
        if (systemNotificationReady) systemNotificationReady = !!(await registration());
      }
      const existing = await pending();
      localStorage.setItem(KEY, JSON.stringify(existing.map(item => item.id)));
      localStorage.setItem(ENABLED, 'sim');
      notificationReady = true;
      state.className = 'mensagem sucesso';
      state.textContent = systemNotificationReady
        ? 'Avisos do sistema ativados. Mantenha o VisãoPecuária aberto para consultar novos alertas.'
        : 'Avisos ativados nesta tela. Este endereço precisa de HTTPS para notificações do sistema; mantenha Alertas aberto.';
    } catch {
      state.className = 'mensagem erro';
      state.textContent = 'Não foi possível ativar os avisos. Verifique a conexão com o VisãoPecuária.';
    } finally {
      button.disabled = false;
    }
  });

  if (localStorage.getItem(ENABLED) === 'sim') {
    notificationReady = true;
    systemNotificationReady = 'Notification' in window && window.isSecureContext && Notification.permission === 'granted';
    poll();
  }
  setInterval(poll, 30000);
})();
