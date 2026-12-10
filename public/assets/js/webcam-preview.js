(() => {
  const video = document.getElementById('webcam-video');
  const select = document.getElementById('webcam-select');
  const start = document.getElementById('webcam-start');
  const stop = document.getElementById('webcam-stop');
  const status = document.getElementById('webcam-status');
  const placeholder = document.getElementById('webcam-placeholder');
  if (!video || !select || !start || !stop || !status || !placeholder) return;

  let stream = null;
  let requestId = 0;
  const message = text => { status.textContent = text; };
  const closeStream = () => {
    if (stream) stream.getTracks().forEach(track => track.stop());
    stream = null;
    video.pause();
    video.srcObject = null;
    video.hidden = true;
    placeholder.hidden = false;
    stop.disabled = true;
  };

  async function listCameras(preferred = select.value) {
    if (!navigator.mediaDevices?.enumerateDevices) return;
    try {
      const cameras = (await navigator.mediaDevices.enumerateDevices()).filter(device => device.kind === 'videoinput');
      select.replaceChildren();
      if (!cameras.length) {
        select.add(new Option('Nenhuma câmera encontrada', ''));
        select.disabled = true;
        return;
      }
      cameras.forEach((camera, index) => select.add(new Option(camera.label || `Câmera ${index + 1}`, camera.deviceId)));
      if (cameras.some(camera => camera.deviceId === preferred)) select.value = preferred;
      select.disabled = false;
    } catch {
      select.replaceChildren(new Option('Câmeras indisponíveis', ''));
      select.disabled = true;
    }
  }

  async function openCamera() {
    const currentRequest = ++requestId;
    const chosenId = select.value;
    closeStream();
    start.disabled = true;
    message('Solicitando acesso à câmera...');
    try {
      const next = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: chosenId ? { deviceId: { exact: chosenId } } : { facingMode: 'environment' }
      });
      if (currentRequest !== requestId) {
        next.getTracks().forEach(track => track.stop());
        return;
      }
      stream = next;
      video.srcObject = next;
      video.hidden = false;
      placeholder.hidden = true;
      stop.disabled = false;
      const activeId = next.getVideoTracks()[0]?.getSettings().deviceId || chosenId;
      await listCameras(activeId);
      await video.play();
      message('Prévia ao vivo. Nenhuma imagem é gravada ou enviada.');
      next.getVideoTracks()[0]?.addEventListener('ended', () => {
        if (stream === next) { closeStream(); message('A câmera foi desconectada.'); }
      });
    } catch (error) {
      if (currentRequest !== requestId) return;
      closeStream();
      const messages = {
        NotAllowedError: 'Permissão negada. Libere a câmera nas configurações do navegador e tente novamente.',
        NotFoundError: 'Nenhuma câmera disponível foi encontrada.',
        OverconstrainedError: 'A câmera escolhida não está mais disponível. Selecione outra.',
        NotReadableError: 'A câmera está em uso por outro aplicativo ou não pôde ser iniciada.'
      };
      message(messages[error.name] || 'Não foi possível abrir a câmera. Verifique a conexão e tente novamente.');
      await listCameras();
    } finally {
      if (currentRequest === requestId) start.disabled = false;
    }
  }

  if (!navigator.mediaDevices?.getUserMedia) {
    start.disabled = true;
    message('A prévia exige HTTPS ou localhost e um navegador com acesso à câmera.');
    return;
  }
  video.hidden = true;
  start.addEventListener('click', openCamera);
  select.addEventListener('change', () => { if (stream) openCamera(); });
  stop.addEventListener('click', () => {
    ++requestId;
    closeStream();
    start.disabled = false;
    message('Câmera desligada.');
  });
  navigator.mediaDevices.addEventListener?.('devicechange', () => listCameras());
  window.addEventListener('pagehide', () => { ++requestId; closeStream(); });
  listCameras();
})();
