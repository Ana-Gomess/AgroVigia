(() => {
    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function addComparison(target, pack) {
        if (!pack.alerta.animal) return;

        const group = element('section', '', 'comparar-alerta');
        group.append(element('h3', 'Comparar com as referências'));
        const references = (pack.referencias || []).filter(reference => reference.blob instanceof Blob);
        if (!references.length) {
            group.append(element('p', 'Este alerta não tem fotos de referência baixadas. Cadastre referências na ficha e atualize os alertas com conexão.', 'ajuda'));
            target.append(group);
            return;
        }

        group.append(element('p', 'Fotografe só um bovino, de um ângulo parecido com as referências. A análise acontece neste aparelho.', 'ajuda'));
        if (!location.protocol.startsWith('https') && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            group.append(element('p', 'Para abrir a câmera do celular, o site precisa estar em HTTPS.', 'ajuda'));
        }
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

        const status = element('p', '', 'ajuda');
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        const preview = element('img', '', 'foto-analise comparar-foto');
        preview.alt = 'Foto selecionada para comparação';
        preview.hidden = true;

        async function compare(input) {
            const photo = input.files[0];
            input.value = '';
            if (!photo) return;

            cameraButton.disabled = galleryButton.disabled = true;
            status.textContent = 'Comparando a foto neste aparelho…';
            preview.hidden = true;
            preview.removeAttribute('src');
            try {
                const engine = await import('./comparacao_local.mjs');
                const result = await engine.comparePhoto(photo, references.map(reference => reference.blob));
                preview.src = result.preview;
                preview.hidden = false;
                if (result.matches) {
                    status.textContent = 'Possível correspondência com o animal do alerta. Confira a foto e as referências antes de confirmar.';
                } else {
                    status.textContent = 'Não foi possível confirmar a correspondência. Tente outra foto, com boa luz e ângulo parecido com as referências.';
                }
            } catch (error) {
                status.textContent = error?.userMessage || 'A comparação não está disponível neste aparelho. Com conexão, abra Alertas e aguarde a preparação do modo offline.';
            } finally {
                cameraButton.disabled = galleryButton.disabled = false;
            }
        }

        for (const input of [camera, gallery]) {
            input.addEventListener('change', () => compare(input));
        }
        actions.append(cameraButton, galleryButton, camera, gallery);
        group.append(actions, status, preview);
        target.append(group);
    }

    window.agroVigiaAddComparison = addComparison;
})();
