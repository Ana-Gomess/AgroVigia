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
        from PIL import Image
        import torch
        torch.set_num_threads(2)
    root = Path(__file__).resolve().parent
    model = root / 'models' / 'yolo11n.pt'
    if not model.is_file():
        raise RuntimeError('Modelo não encontrado. Consulte o README para instalá-lo.')
    with contextlib.redirect_stdout(sys.stderr):
        # Uploads PHP usam extensão .tmp; decodifique o conteúdo da imagem.
        with Image.open(sys.argv[1]) as image:
            result = YOLO(str(model)).predict(source=image.convert('RGB'), conf=0.35, classes=[19], verbose=False)[0]
    print(json.dumps({'quantidade': len(result.boxes)}, ensure_ascii=False))

if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'erro': str(error)}, ensure_ascii=False))
        sys.exit(1)
