"""Inferência experimental leve para a demonstração hospedada."""
from pathlib import Path
import numpy as np
import onnxruntime as ort
from PIL import Image, ImageOps

ROOT = Path(__file__).resolve().parents[1]
MODEL = ROOT / "public/assets/comparacao/yolo11n-bovino-v1.onnx"
SIZE = 320


def session():
    options = ort.SessionOptions()
    options.intra_op_num_threads = 1
    options.inter_op_num_threads = 1
    return ort.InferenceSession(str(MODEL), sess_options=options, providers=["CPUExecutionProvider"])


def encode(image):
    image = ImageOps.exif_transpose(image).convert("RGB")
    width, height = image.size
    if width < 32 or height < 32:
        raise ValueError("Imagem pequena demais para análise.")
    scale = SIZE / max(width, height)
    resized = image.resize((round(width * scale), round(height * scale)))
    canvas = Image.new("RGB", (SIZE, SIZE), (114, 114, 114))
    canvas.paste(resized, ((SIZE - resized.width) // 2, (SIZE - resized.height) // 2))
    array = np.asarray(canvas, dtype=np.float32) / 255.0
    return np.transpose(array, (2, 0, 1))[None, ...]


def detect(image, model):
    raw = model.run(["bovinos"], {"imagem": encode(image)})[0][0]
    candidates = []
    for i in np.flatnonzero(raw[4] >= 0.35):
        x, y, width, height = raw[:4, i]
        if width <= 0 or height <= 0:
            continue
        candidates.append((float(raw[4, i]), np.array([x-width/2, y-height/2, x+width/2, y+height/2])))
    candidates.sort(key=lambda item: item[0], reverse=True)
    selected = []
    for score, box in candidates:
        overlap = False
        for _, previous in selected:
            xy1 = np.maximum(box[:2], previous[:2])
            xy2 = np.minimum(box[2:], previous[2:])
            area = np.prod(np.maximum(xy2 - xy1, 0))
            box_area = np.prod(np.maximum(box[2:] - box[:2], 0))
            prev_area = np.prod(np.maximum(previous[2:] - previous[:2], 0))
            if area / max(box_area + prev_area - area, 1) >= 0.45:
                overlap = True
                break
        if not overlap:
            selected.append((score, box))
    return selected


def descriptor(image, model):
    raw = model.run(["descritor"], {"imagem": encode(image)})[0].reshape(-1)
    norm = np.linalg.norm(raw)
    if not np.isfinite(norm) or norm == 0:
        raise ValueError("A foto não gerou uma referência visual utilizável.")
    return raw / norm
