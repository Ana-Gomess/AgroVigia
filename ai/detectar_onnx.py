import json
import sys
from PIL import Image
from onnx_bovinos import detect, session

try:
    with Image.open(sys.argv[1]) as image:
        count = len(detect(image, session()))
    print(json.dumps({"quantidade": count}))
except Exception as error:
    print(json.dumps({"erro": str(error)}, ensure_ascii=False))
    sys.exit(1)
