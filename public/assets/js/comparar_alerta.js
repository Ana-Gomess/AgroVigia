/* VisãoPecuaria — comparação offline no aparelho + criação do alerta.
   A foto enviada pelo fazendeiro é comparada com as referências do boi do
   alerta (YOLO local). O resultado entra numa fila IndexedDB e é enviado
   automaticamente ao servidor na próxima sincronização, virando um alerta
   pendente com a foto anexada. */
(() => {
    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function openDb() {
        return new Promise((resolve, reject) => {
            const req = indexedDB.open('agrovigia-offline-v1', 2);
            req.onupgradeneeded = () => {
                const d = req.result;
                if (!d.objectStoreNames.contains('queue')) d.createObjectStore('queue', { keyPath: 'id' });
                if (!d.objectStoreNames.contains('animals')) d.createObjectStore('animals', { keyPath: 'identificacao' });
                if (!d.objectStoreNames.contains('meta')) d.createObjectStore('meta', { keyPath: 'key' });
                if (!d.objectStoreNames.contains('alertPacks')) d.createObjectStore('alertPacks', { keyPath: 'id' });
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    function queuePut(item) {
        return openDb().then(db => new Promise((resolve, reject) => {
            const tx = db.transaction('queue', 'readwrite');
            tx.objectStore('queue').put(item);
            tx.oncomplete = () => { db.close(); resolve(); };
            tx.onerror = () => { db.close(); reject(tx.error); };
        }));
    }

    function hojeLocal() {
        const d = new Date();
        const p = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
    }

    function addComparison(target, pack) {
        if (!pack.alerta.animal) return;

        const group = element('section', '', 'comparar-alerta');
        group.append(element('h3', 'Comparar: é este boi do alerta?'));
        const references = (pack.referencias || []).filter(reference => reference.blob instanceof Blob);
        if (!references.length) {
            group.append(element('p', 'Este alerta não tem fotos de referência baixadas. Cadastre referências na ficha e sincronize os alertas com conexão.', 'ajuda'));
            target.append(group);
            return;
        }

        group.append(element('p', 'Fotografe só o boi do alerta, de um ângulo parecido com as referências. A análise acontece neste aparelho, mesmo sem internet.', 'ajuda'));
        if (!location.protocol.startsWith('https') && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            group.append(element('p', 'Para abrir a câmera do celular, o site precisa estar em HTTPS.', 'ajuda'));
        }

        const status = element('p', '', 'ajuda');
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        const preview = element('img', '', 'foto-analise comparar-foto');
        preview.alt = 'Foto selecionada para comparação';
        preview.hidden = true;

        const observacao = element('input');
        observacao.type = 'text';
        observacao.maxLength = 300;
        observacao.placeholder = 'Observação sua (opcional): ex.: manca da pata traseira';
        const obsWrap = element('div');
        obsWrap.append(observacao);

        const createButton = element('button', 'Criar alerta com esta foto');
        createButton.type = 'button';
        createButton.className = 'botao-preto criar-alerta-foto';
        createButton.hidden = true;

        const actions = element('div', '', 'acoes-animal');
        const cameraButton = element('button', 'Tirar foto e comparar');
        const galleryButton = element('button', 'Escolher foto', 'botao-secundario');
        cameraButton.type = galleryButton.type = 'button';

        const camera = element('input');
        const gallery = element('input');
        for (const input of [camera, gallery]) {
            input.type = 'file';
            input.accept = 'image/*';
            input.hidden = true;
        }
        camera.setAttribute('capture', 'environment');
        cameraButton.addEventListener('click', () => camera.click());
        galleryButton.addEventListener('click', () => gallery.click());

        let ultimoResultado = null;

        async function compare(input) {
            const photo = input.files[0];
            input.value = '';
            if (!photo) return;

            cameraButton.disabled = galleryButton.disabled = true;
            createButton.hidden = true;
            ultimoResultado = null;
            status.textContent = 'Comparando a foto neste aparelho…';
            preview.hidden = true;
            preview.removeAttribute('src');
            try {
                const engine = await import('./comparacao_local.mjs');
                const result = await engine.comparePhoto(photo, references.map(reference => reference.blob));
                preview.src = result.preview;
                preview.hidden = false;
                ultimoResultado = result;
                if (result.matches) {
                    status.textContent = 'A IA encontrou possível correspondência com o boi deste alerta. Confira a foto e as referências e crie o alerta abaixo.';
                    createButton.textContent = 'É este boi — criar alerta';
                } else {
                    status.textContent = 'A IA não confirmou a correspondência. Tente outra foto com boa luz — ou crie o alerta mesmo assim, se você reconheceu o animal no pasto.';
                    createButton.textContent = 'Criar alerta mesmo assim';
                }
                createButton.hidden = false;
            } catch (error) {
                status.textContent = error?.userMessage || 'A comparação não está disponível neste aparelho. Com conexão, abra Alertas e aguarde a sincronização automática.';
            } finally {
                cameraButton.disabled = galleryButton.disabled = false;
            }
        }

        createButton.addEventListener('click', async () => {
            if (!ultimoResultado) return;
            createButton.disabled = true;
            status.textContent = 'Salvando o alerta neste aparelho…';
            const previewData = ultimoResultado.preview && ultimoResultado.preview.length <= 2500000 ? ultimoResultado.preview : '';
            const item = {
                id: crypto.randomUUID(),
                tipo: 'alerta-foto',
                criadoEm: Date.now(),
                dados: {
                    animal_identificacao: pack.alerta.animal.identificacao,
                    data_ocorrencia: hojeLocal(),
                    resultado: ultimoResultado.matches ? 'possivel' : 'nao-confirmada',
                    observacao: observacao.value.trim().slice(0, 300),
                    origem: String(pack.alerta.titulo || '').slice(0, 160),
                    local: String(pack.alerta.local || '').slice(0, 100),
                    foto_preview: previewData,
                },
            };
            try {
                await queuePut(item);
            } catch {
                status.textContent = 'Não foi possível salvar o alerta neste aparelho. Libere espaço e tente novamente.';
                createButton.disabled = false;
                return;
            }
            createButton.hidden = true;
            observacao.value = '';
            const aoSincronizar = evento => {
                if (evento.detail?.id === item.id) {
                    status.textContent = 'Alerta criado no servidor com a sua foto. Ele aparece em Alertas como pendente de conferência.';
                    window.removeEventListener('visaopecuaria-alerta-sincronizado', aoSincronizar);
                }
            };
            window.addEventListener('visaopecuaria-alerta-sincronizado', aoSincronizar);
            window.dispatchEvent(new Event('visaopecuaria-sincronizar-alertas'));
            status.textContent = navigator.onLine
                ? 'Alerta salvo. Enviando automaticamente para o servidor…'
                : 'Alerta salvo neste aparelho. Ele será enviado automaticamente assim que a conexão voltar — você não precisa fazer mais nada.';
        });

        for (const input of [camera, gallery]) {
            input.addEventListener('change', () => compare(input));
        }
        actions.append(cameraButton, galleryButton, camera, gallery);
        group.append(actions, status, preview, obsWrap, createButton);
        target.append(group);
    }

    window.visaoPecuariaAddComparison = addComparison;
    window.agroVigiaAddComparison = addComparison;
})();
