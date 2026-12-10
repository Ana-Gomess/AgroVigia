import * as ort from '../comparacao/ort.wasm.min.mjs';

const asset = filename => new URL('../comparacao/' + filename, import.meta.url).href;
const size = 320;
const minimumSimilarity = 0.92;
ort.env.wasm.numThreads = 1;
ort.env.wasm.wasmPaths = new URL('../comparacao/', import.meta.url).href;

let model;
const referenceVectors = new WeakMap();
let queue = Promise.resolve();

function loadModel() {
    model ??= ort.InferenceSession.create(asset('yolo11n-bovino-v1.onnx'), {
        executionProviders: ['wasm'],
    }).catch(error => {
        model = undefined;
        throw error;
    });
    return model;
}

function userError(message) {
    return Object.assign(new Error(message), {userMessage: message});
}

async function decodePhoto(blob) {
    const url = URL.createObjectURL(blob);
    try {
        const photo = new Image();
        photo.src = url;
        await photo.decode();
        const {naturalWidth: width, naturalHeight: height} = photo;
        if (width < 100 || height < 100) throw userError('A imagem está pequena demais. Tire uma foto mais nítida.');
        return photo;
    } catch (error) {
        throw error.userMessage ? error : userError('O navegador não abriu a imagem. Tente outra foto ou selecione uma imagem JPEG ou PNG.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

function renderInput(photo, crop) {
    const [x, y, width, height] = crop;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    const context = canvas.getContext('2d', {willReadFrequently: true});
    if (!context) throw userError('O navegador não conseguiu preparar a imagem.');
    const scale = size / Math.max(width, height);
    const drawWidth = Math.max(1, Math.round(width * scale));
    const drawHeight = Math.max(1, Math.round(height * scale));
    const left = Math.floor((size - drawWidth) / 2);
    const top = Math.floor((size - drawHeight) / 2);
    context.fillStyle = '#727272';
    context.fillRect(0, 0, size, size);
    context.drawImage(photo, x, y, width, height, left, top, drawWidth, drawHeight);
    const {data} = context.getImageData(0, 0, size, size);
    const plane = size * size;
    const input = new Float32Array(3 * plane);
    for (let pixel = 0; pixel < plane; pixel++) {
        input[pixel] = data[4 * pixel] / 255;
        input[pixel + plane] = data[4 * pixel + 1] / 255;
        input[pixel + 2 * plane] = data[4 * pixel + 2] / 255;
    }
    return {tensor: new ort.Tensor('float32', input, [1, 3, size, size]), left, top, scale};
}

function overlap(a, b) {
    const width = Math.max(0, Math.min(a.right, b.right) - Math.max(a.left, b.left));
    const height = Math.max(0, Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top));
    const intersection = width * height;
    return intersection / (a.area + b.area - intersection);
}

function selectCattle(output) {
    const data = output.data;
    const count = output.dims[2];
    const boxes = [];
    for (let i = 0; i < count; i++) {
        const score = data[4 * count + i];
        if (!(score >= 0.35)) continue;
        const x = data[i], y = data[count + i], w = data[2 * count + i], h = data[3 * count + i];
        if (w <= 0 || h <= 0) continue;
        boxes.push({left: x - w/2, top: y - h/2, right: x + w/2, bottom: y + h/2, area: w*h, score});
    }
    boxes.sort((a, b) => b.score - a.score);
    if (!boxes.length) throw userError('Nenhum bovino foi detectado. Centralize o animal e tente outra foto.');
    const first = boxes[0];
    if (boxes.slice(1).some(box => overlap(first, box) < 0.45)) {
        throw userError('Mais de um bovino foi detectado. Fotografe apenas o animal que deseja comparar.');
    }
    return first;
}

async function describe(blob, session, includePreview = false) {
    const photo = await decodePhoto(blob);
    const {naturalWidth: width, naturalHeight: height} = photo;
    const input = renderInput(photo, [0, 0, width, height]);
    let box;
    try {
        const output = await session.run({imagem: input.tensor}, ['bovinos']);
        try { box = selectCattle(output.bovinos); }
        finally { output.bovinos.dispose(); }
    } finally {
        input.tensor.dispose();
    }
    const x = Math.max(0, (box.left - input.left) / input.scale);
    const y = Math.max(0, (box.top - input.top) / input.scale);
    const w = Math.min(width, (box.right - input.left) / input.scale) - x;
    const h = Math.min(height, (box.bottom - input.top) / input.scale) - y;
    if (Math.min(w, h) < 48) throw userError('O bovino está distante ou cortado. Enquadre o animal por inteiro e tente de novo.');

    const crop = renderInput(photo, [x, y, w, h]);
    let descriptor;
    try {
        const result = await session.run({imagem: crop.tensor}, ['descritor']);
        try { descriptor = Float32Array.from(result.descritor.data); }
        finally { result.descritor.dispose(); }
    } finally {
        crop.tensor.dispose();
    }
    const norm = Math.hypot(...descriptor);
    if (!Number.isFinite(norm) || norm === 0) throw userError('A foto não gerou uma referência visual utilizável.');
    const vector = descriptor.map(value => value / norm);
    if (!includePreview) return {vector};
    const canvas = document.createElement('canvas');
    const scale = Math.min(1, 480 / Math.max(width, height));
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(photo, 0, 0, canvas.width, canvas.height);
    return {vector, preview: canvas.toDataURL('image/jpeg', 0.8)};
}

async function compare(photo, references) {
    if (photo.size > 24 * 1024 * 1024) throw userError('Escolha uma foto de até 24 MB.');
    const session = await loadModel();
    const query = await describe(photo, session, true);
    let matches = false, validCount = 0;
    for (const reference of references) {
        try {
            if (!referenceVectors.has(reference)) {
                referenceVectors.set(reference, await describe(reference, session));
            }
            const {vector} = referenceVectors.get(reference);
            const similarity = vector.reduce((score, value, i) => score + query.vector[i] * value, 0);
            validCount++;
            if (similarity >= minimumSimilarity) {
                matches = true;
                break;
            }
        } catch (error) {
            if (!error.userMessage) throw error;
        }
    }
    if (!validCount) throw userError('Nenhuma referência baixada pôde ser analisada. Atualize as referências do animal com conexão.');
    return {matches, preview: query.preview};
}

export function comparePhoto(photo, references) {
    // Uma execução por vez para limitar o uso de memória no celular.
    const result = queue.then(() => compare(photo, references));
    queue = result.catch(() => {});
    return result;
}
