import json
import sys
from PIL import Image, ImageOps
from onnx_bovinos import detect, session
from onnx_bovinos import SIZE

try:
    with Image.open(sys.argv[1]) as image:
        image = ImageOps.exif_transpose(image).convert("RGB")
        width, height = image.size
        scale = SIZE / max(width, height)
        resized_width = round(width * scale)
        resized_height = round(height * scale)
        pad_x = (SIZE - resized_width) // 2
        pad_y = (SIZE - resized_height) // 2
        deteccoes = []
        for _, box in detect(image, session()):
            x1, y1, x2, y2 = box.tolist()
            deteccoes.append([
                max(0.0, min(1.0, (x1 - pad_x) / resized_width)),
                max(0.0, min(1.0, (y1 - pad_y) / resized_height)),
                max(0.0, min(1.0, (x2 - pad_x) / resized_width)),
                max(0.0, min(1.0, (y2 - pad_y) / resized_height)),
            ])
    print(json.dumps({"quantidade": len(deteccoes), "deteccoes": deteccoes}))
except Exception as error:
    print(json.dumps({"erro": str(error)}, ensure_ascii=False))
    sys.exit(1)
