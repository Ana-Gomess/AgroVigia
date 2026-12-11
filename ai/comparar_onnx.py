"""Comparação exploratória. Similaridade não confirma a identidade do animal."""
import json
import sqlite3
import sys
from pathlib import Path
from PIL import Image
from onnx_bovinos import ROOT, detect, descriptor, session


def vector(path, model):
    with Image.open(path) as image:
        image = image.convert("RGB")
        boxes = detect(image, model)
        if len(boxes) != 1:
            raise ValueError("A foto precisa conter exatamente um bovino detectado.")
        box = boxes[0][1]
        scale = 320 / max(image.size)
        left = (320 - round(image.width * scale)) // 2
        top = (320 - round(image.height * scale)) // 2
        x1, y1, x2, y2 = box
        crop = image.crop((
            max(0, int((x1-left)/scale)), max(0, int((y1-top)/scale)),
            min(image.width, int((x2-left)/scale)), min(image.height, int((y2-top)/scale)),
        ))
        if crop.width < 48 or crop.height < 48:
            raise ValueError("O bovino está distante ou cortado. Use uma foto mais próxima.")
        return descriptor(crop, model)


def main():
    mode, file = sys.argv[1:3]
    model = session()
    query = vector(file, model)
    if mode == "validar":
        return {"ok": True}
    if mode != "comparar":
        raise ValueError("Operação inválida.")
    with sqlite3.connect(str(ROOT / "storage/agrovigia.sqlite")) as db:
        rows = db.execute("SELECT a.id,a.identificacao,COALESCE(a.nome,''),f.arquivo FROM fotos_referencia f JOIN animais a ON a.id=f.animal_id ORDER BY f.id").fetchall()
    by_animal = {}
    for ident, code, name, filename in rows:
        if Path(filename).name != filename:
            continue
        try:
            score = float(query @ vector(ROOT / "storage/referencias" / filename, model))
        except (ValueError, OSError):
            continue
        if ident not in by_animal or score > by_animal[ident]["similaridade"]:
            by_animal[ident] = {"id": ident, "identificacao": code, "nome": name, "similaridade": score}
    return {"candidatos": sorted(by_animal.values(), key=lambda item: item["similaridade"], reverse=True)[:3]}


try:
    print(json.dumps(main(), ensure_ascii=False))
except Exception as error:
    print(json.dumps({"erro": str(error)}, ensure_ascii=False))
    sys.exit(1)
