/* VisãoPecuária — alertas offline neste aparelho.
   Com conexão, baixa automaticamente ficha do boi, foto, vídeo e referências
   de cada alerta pendente (IndexedDB) e envia os alertas criados pela
   comparação no aparelho assim que a conexão volta. */
(() => {
    const DB = 'agrovigia-offline-v1', VERSION = 2, STORE = 'alertPacks', DAYS = 7;
    const LIMITE_VIDEO_BYTES = 20 * 1024 * 1024;
    let syncBusy = false, pendSyncBusy = false;

    const openDb = () => new Promise((resolve, reject) => {
        const req = indexedDB.open(DB, VERSION);
        req.onupgradeneeded = () => {
            const d = req.result;
            if (!d.objectStoreNames.contains('queue')) d.createObjectStore('queue', { keyPath: 'id' });
            if (!d.objectStoreNames.contains('animals')) d.createObjectStore('animals', { keyPath: 'identificacao' });
            if (!d.objectStoreNames.contains('meta')) d.createObjectStore('meta', { keyPath: 'key' });
            if (!d.objectStoreNames.contains(STORE)) d.createObjectStore(STORE, { keyPath: 'id' });
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });

    function request(store, mode, action) {
        return openDb().then(db => new Promise((resolve, reject) => {
            const tx = db.transaction(store, mode);
            const req = action(tx.objectStore(store));
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
            tx.oncomplete = () => db.close();
        }));
    }
    const allPacks = () => request(STORE, 'readonly', s => s.getAll());
    const getPack = id => request(STORE, 'readonly', s => s.get(id));
    const putPack = p => request(STORE, 'readwrite', s => s.put(p));
    const delPack = id => request(STORE, 'readwrite', s => s.delete(id));
    const getMeta = async key => { try { return await request('meta', 'readonly', s => s.get(key)); } catch { return null; } };
    const putMeta = v => request('meta', 'readwrite', s => s.put(v));
    const queueAll = () => request('queue', 'readonly', s => s.getAll()).catch(() => []);
    const queuePut = item => request('queue', 'readwrite', s => s.put(item));
    const queueDel = id => request('queue', 'readwrite', s => s.delete(id));

    async function expirar() {
        const agora = Date.now();
        for (const p of await allPacks()) if (!p.manter && p.expiraEm <= agora) await delPack(p.id);
    }

    async function imagem(url, blobAnterior) {
        if (!url) return null;
        try {
            const rr = await fetch(url, { credentials: 'same-origin' });
            if (!rr.ok || !rr.headers.get('content-type')?.startsWith('image/')) return null;
            return await rr.blob();
        } catch { return blobAnterior || null; }
    }

    async function baixarVideo(alerta, anterior) {
        const meta = alerta.video;
        if (!meta?.url) return null;
        if (anterior?.video?.blob && anterior.alerta?.video?.url === meta.url) return anterior.video.blob;
        try {
            const rr = await fetch(meta.url, { credentials: 'same-origin' });
            if (!rr.ok) return null;
            const tamanho = Number(rr.headers.get('content-length') || 0);
            if (tamanho > LIMITE_VIDEO_BYTES) return null;
            const blob = await rr.blob();
            if (blob.size > LIMITE_VIDEO_BYTES || !blob.type.startsWith('video/')) return null;
            return blob;
        } catch { return null; }
    }

    /* Envia os alertas criados pela comparação no aparelho (fila IndexedDB). */
    async function sincronizarCriados() {
        if (!navigator.onLine || pendSyncBusy) return 0;
        pendSyncBusy = true;
        let enviados = 0;
        try {
            const token = await getMeta('csrf');
            if (!token?.value) return 0;
            const itens = (await queueAll())
                .filter(item => item.tipo === 'alerta-foto')
                .sort((a, b) => (a.criadoEm || 0) - (b.criadoEm || 0));
            for (const item of itens) {
                if (!navigator.onLine) break;
                const response = await fetch('/api/offline.php', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf: token.value, itens: [item] }),
                });
                let resultado = {};
                try { resultado = await response.json(); } catch { break; }
                if (!response.ok) break;
                const estado = resultado.resultados?.[0];
                if (estado?.ok) {
                    await queueDel(item.id);
                    enviados++;
                    window.dispatchEvent(new CustomEvent('visaopecuaria-alerta-sincronizado', { detail: { id: item.id } }));
                } else {
                    item.erro = estado?.mensagem || 'Sincronização pendente.';
                    await queuePut(item);
                }
            }
        } catch { /* segue na fila; nova tentativa na próxima sincronização */ }
        finally { pendSyncBusy = false; }
        return enviados;
    }
    window.visaoPecuariaSincronizar = sincronizarCriados;

    async function baixar() {
        const state = document.getElementById('offline-sync-status');
        if (!navigator.onLine || syncBusy) return;
        syncBusy = true;
        if (state) state.textContent = 'Sincronizando automaticamente: alertas, ficha, foto e vídeo para uso offline…';
        try {
            await expirar();
            const r = await fetch('/api/alertas_offline.php', { cache: 'no-store', credentials: 'same-origin' });
            if (!r.ok) throw Error();
            const dados = await r.json();
            const alertas = dados.alertas || [];
            if (dados.csrf) await putMeta({ key: 'csrf', value: dados.csrf });
            let baixados = 0, comparaveis = 0, incompletos = 0;
            for (const a of alertas) {
                const anterior = await getPack(a.id);
                const foto = await imagem(a.foto, a.foto === anterior?.alerta.foto ? anterior?.foto : null) ?? (a.foto === anterior?.alerta.foto ? anterior?.foto : null);
                const refs = [];
                for (const url of a.referencias || []) {
                    const blob = await imagem(url, anterior?.referencias.find(ref => ref.url === url)?.blob);
                    if (blob) refs.push({ url, blob });
                }
                const evidencias = [];
                for (const url of a.evidencias || []) {
                    const blob = await imagem(url, anterior?.evidencias?.find(item => item.url === url)?.blob);
                    if (blob) evidencias.push({ url, blob });
                }
                if ((a.foto && !foto) || refs.length !== (a.referencias || []).length || evidencias.length !== (a.evidencias || []).length) { incompletos++; continue; }
                const videoBlob = await baixarVideo(a, anterior);
                await putPack({
                    id: a.id, alerta: a, foto, evidencias, referencias: refs,
                    video: a.video ? { ...a.video, blob: videoBlob } : null,
                    baixadoEm: anterior?.baixadoEm || Date.now(),
                    expiraEm: anterior?.manter ? anterior.expiraEm : Date.now() + DAYS * 86400000,
                    manter: !!anterior?.manter,
                });
                baixados++;
                if (a.animal && refs.length) comparaveis++;
            }
            if (navigator.storage?.persist) navigator.storage.persist().catch(() => {});
            const enviados = await sincronizarCriados();
            const pendentes = (await queueAll()).filter(item => item.tipo === 'alerta-foto').length;
            const preparado = await comparacaoPreparada();
            if (state) {
                state.className = preparado ? 'mensagem sucesso' : 'mensagem';
                state.textContent = (preparado
                    ? `${baixados} alerta(s) sincronizado(s) neste aparelho. ${comparaveis} com ficha e referências para comparar sem conexão.`
                    : 'Alertas salvos neste aparelho. Aguarde a preparação da comparação offline em um endereço HTTPS.')
                    + (enviados ? ` ${enviados} alerta(s) criado(s) no aparelho enviado(s) ao servidor.` : '')
                    + (pendentes ? ` ${pendentes} alerta(s) criado(s) no aparelho aguardando envio.` : '')
                    + (incompletos ? ` ${incompletos} pacote(s) indisponível(eis) no servidor no momento.` : '');
            }
            window.dispatchEvent(new Event('agrovigia-pacotes-atualizados'));
        } catch {
            await sincronizarCriados().catch(() => {});
            if (state) {
                state.className = 'mensagem erro';
                state.textContent = 'Não foi possível baixar todos os pacotes offline. Confira a conexão e o espaço disponível no celular.';
            }
        } finally { syncBusy = false; }
    }

    async function comparacaoPreparada() {
        if (!('caches' in window) || !navigator.serviceWorker?.controller) return false;
        try { return Boolean(await caches.match('/assets/comparacao/yolo11n-bovino-v1.onnx', { cacheName: 'agrovigia-offline-v14' })); }
        catch { return false; }
    }

    function anexarAcoes() {
        document.querySelectorAll('[data-pacote-offline]').forEach(async el => {
            if (el.dataset.offlineBound) return;
            el.dataset.offlineBound = 'sim';
            const id = el.dataset.pacoteOffline;
            const manter = document.createElement('button');
            manter.type = 'button';
            manter.className = 'botao-secundario';
            manter.textContent = 'Manter offline';
            const tirar = document.createElement('button');
            tirar.type = 'button';
            tirar.className = 'botao-texto';
            tirar.textContent = 'Remover do celular';
            const buttons = document.createElement('div');
            buttons.className = 'acoes-animal';
            buttons.append(manter, tirar);
            el.append(buttons);
            const refresh = async () => { const p = await getPack(id); manter.textContent = p?.manter ? 'Mantido neste celular' : 'Manter offline'; };
            await refresh();
            manter.addEventListener('click', async () => {
                const p = await getPack(id);
                if (p) { p.manter = !p.manter; if (p.manter) p.expiraEm = 0; else p.expiraEm = Date.now() + DAYS * 86400000; await putPack(p); await refresh(); }
            });
            tirar.addEventListener('click', async () => { await delPack(id); await refresh(); });
        });
    }

    const mediaUrls = [];
    const dataBr = valor => {
        if (!valor) return 'Não informada';
        const d = new Date(String(valor).includes('T') ? valor : valor + 'T12:00:00');
        return isNaN(d) ? valor : d.toLocaleDateString('pt-BR');
    };

    async function render() {
        const root = document.getElementById('lista-alertas-offline');
        if (!root) return;
        const status = document.getElementById('offline-cache-status');
        let packs;
        try { await expirar(); packs = (await allPacks()).sort((a, b) => b.baixadoEm - a.baixadoEm); }
        catch { if (status) status.textContent = 'Não foi possível abrir os alertas armazenados neste navegador.'; return; }
        for (const url of mediaUrls.splice(0)) URL.revokeObjectURL(url);
        root.replaceChildren();
        if (status) status.hidden = Boolean(packs.length);
        if (!packs.length) {
            if (status) status.textContent = 'Nenhum alerta salvo neste aparelho ainda. Com conexão, os alertas são sincronizados automaticamente ao abrir esta aba.';
            return;
        }
        for (const p of packs) {
            const card = document.createElement('article');
            card.className = 'painel alerta-cartao';
            const text = document.createElement('div');
            text.className = 'alerta-conteudo';
            const h = document.createElement('h2');
            h.textContent = p.alerta.titulo;
            const desc = document.createElement('p');
            desc.textContent = p.alerta.descricao;
            desc.className = 'alerta-descricao';
            const local = document.createElement('p');
            local.textContent = 'Local: ' + (p.alerta.local || 'Não informado');
            local.className = 'alerta-local';
            text.append(h, desc, local);

            if (p.alerta.animal) {
                const a = p.alerta.animal;
                const ficha = document.createElement('div');
                ficha.className = 'ficha-alerta';
                const ft = document.createElement('strong');
                ft.textContent = `Ficha do boi: ${a.nome ? a.nome + ' · ' : ''}${a.identificacao}`;
                ficha.append(ft);
                const linhas = [
                    [a.raca, 'Raça'], [a.sexo, 'Sexo'],
                ].filter(([v]) => v).map(([v, rotulo]) => `${rotulo}: ${v}`);
                if (a.nascimento) linhas.push('Nascimento: ' + dataBr(a.nascimento));
                if (a.observacoes) linhas.push('Observações: ' + a.observacoes);
                if (linhas.length) {
                    const fp = document.createElement('p');
                    fp.textContent = linhas.join(' · ');
                    ficha.append(fp);
                }
                if (a.total_ocorrencias) {
                    const hp = document.createElement('p');
                    hp.textContent = `Arquivo: ${a.total_ocorrencias} ocorrência(s) registrada(s)`;
                    ficha.append(hp);
                }
                if (a.ultimos_manejos?.length) {
                    const titulo = document.createElement('p');
                    titulo.innerHTML = '<strong>Últimos manejos:</strong>';
                    ficha.append(titulo);
                    const ul = document.createElement('ul');
                    for (const m of a.ultimos_manejos) {
                        const li = document.createElement('li');
                        li.textContent = `${m.tipo} · ${dataBr(m.data_manejo)}${m.item ? ' · ' + m.item : ''}${m.peso_kg ? ' · ' + m.peso_kg + ' kg' : ''}`;
                        ul.append(li);
                    }
                    ficha.append(ul);
                }
                text.append(ficha);
            }

            const expiry = document.createElement('p');
            expiry.className = 'ajuda';
            expiry.textContent = p.manter ? 'Mantido neste celular' : `Disponível offline até ${new Date(p.expiraEm).toLocaleString('pt-BR')}`;
            text.append(expiry);

            const actions = document.createElement('div');
            actions.className = 'acoes-animal';
            const pin = document.createElement('button');
            pin.type = 'button';
            pin.className = 'botao-secundario';
            pin.textContent = p.manter ? 'Desafixar' : 'Manter offline';
            pin.addEventListener('click', async () => { p.manter = !p.manter; p.expiraEm = p.manter ? 0 : Date.now() + DAYS * 86400000; await putPack(p); render(); });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'botao-texto';
            remove.textContent = 'Remover';
            remove.addEventListener('click', async () => { await delPack(p.id); render(); });
            actions.append(pin, remove);
            text.append(actions);

            if (window.visaoPecuariaAddComparison) window.visaoPecuariaAddComparison(text, p);
            else window.agroVigiaAddComparison?.(text, p);

            const media = document.createElement('div');
            media.className = 'alerta-foto';
            const addTitulo = rotulo => {
                const t = document.createElement('p');
                t.className = 'alerta-midia-titulo';
                t.textContent = rotulo;
                media.append(t);
            };
            const addImage = (blob, alt) => {
                if (!(blob instanceof Blob) || !blob.type.startsWith('image/')) return;
                const img = document.createElement('img');
                img.className = 'foto-analise';
                img.alt = alt;
                img.src = URL.createObjectURL(blob);
                mediaUrls.push(img.src);
                media.append(img);
            };
            if (p.foto) { addTitulo('Foto do que foi detectado'); addImage(p.foto, 'Foto do alerta disponível offline'); }
            for (const item of p.evidencias || []) { addTitulo('Evidência sintética'); addImage(item.blob, 'Evidência sintética da demonstração'); }
            if (p.video?.blob) {
                addTitulo('Vídeo do momento do alerta');
                const video = document.createElement('video');
                video.className = 'alerta-video';
                video.controls = true;
                video.playsInline = true;
                video.preload = 'metadata';
                video.src = URL.createObjectURL(p.video.blob);
                mediaUrls.push(video.src);
                if (p.alerta.video?.segundo != null) video.addEventListener('loadedmetadata', () => { try { video.currentTime = p.alerta.video.segundo; } catch {} });
                media.append(video);
            } else if (p.alerta.video) {
                addTitulo('Vídeo do momento do alerta');
                const nota = document.createElement('p');
                nota.className = 'ajuda';
                nota.textContent = `Vídeo "${p.alerta.video.nome || 'da câmera'}"${p.alerta.video.segundo != null ? ` · trecho aos ${p.alerta.video.segundo} segundos` : ''} — grande demais para baixar automaticamente; abra com conexão para assistir.`;
                media.append(nota);
            }
            if ((p.referencias || []).length) {
                addTitulo('Fotos de referência do boi');
                for (const ref of p.referencias) addImage(ref.blob, 'Foto de referência do animal');
            }
            card.append(text, media);
            root.append(card);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        anexarAcoes();
        document.getElementById('abrir-offline-alertas')?.addEventListener('click', () => location.href = '/offline_alertas.php');
        if (navigator.onLine) baixar();
        if (document.getElementById('lista-alertas-offline')) render();
        window.addEventListener('agrovigia-pacotes-atualizados', render);
        window.addEventListener('visaopecuaria-sincronizar-alertas', () => sincronizarCriados());
        setInterval(() => { if (document.visibilityState === 'visible') baixar(); }, 30000);
    });
    window.addEventListener('online', baixar);
    window.addEventListener('agrovigia-atualizar-pacotes', baixar);
    navigator.serviceWorker?.addEventListener('controllerchange', baixar);
})();
