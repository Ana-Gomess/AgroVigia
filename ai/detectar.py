import json
import os
import sys
import contextlib
from pathlib import Path

def main():
    os.environ.setdefault('OMP_NUM_THREADS', '2')
    os.environ.setdefault('MKL_NUM_THREADS', '2')
    os.environ.setdefault('YOLO_CONFIG_DIR', str(Path(__file__).resolve().parent.parent / 'storage' / 'yolo_config'))
    with contextlib.redirect_stdout(sys.stderr):
        from ultralytics import YOLO
        from PIL import Image, ImageOps
        import torch
        torch.set_num_threads(2)
    root = Path(__file__).resolve().parent
    model = root / 'models' / 'yolo11n.pt'
    if not model.is_file():
        raise RuntimeError('Modelo não encontrado. Consulte o README para instalá-lo.')
    with contextlib.redirect_stdout(sys.stderr):
        # Uploads PHP usam extensão .tmp; decodifique o conteúdo da imagem.
        with Image.open(sys.argv[1]) as image:
            rgb = ImageOps.exif_transpose(image).convert('RGB')
            result = YOLO(str(model)).predict(source=rgb, conf=0.35, classes=[19], verbose=False)[0]
            width, height = rgb.size
            deteccoes = []
            for box in result.boxes.xyxy.tolist():
                x1, y1, x2, y2 = box
                deteccoes.append([
                    max(0.0, min(1.0, x1 / width)),
                    max(0.0, min(1.0, y1 / height)),
                    max(0.0, min(1.0, x2 / width)),
                    max(0.0, min(1.0, y2 / height)),
                ])
    print(json.dumps({'quantidade': len(deteccoes), 'deteccoes': deteccoes}, ensure_ascii=False))

if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'erro': str(error)}, ensure_ascii=False))
        sys.exit(1)
