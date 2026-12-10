"""Comparação exploratória: o detector genérico não foi treinado para identidade."""
import contextlib
import json
import os
import sqlite3
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
os.environ.setdefault('YOLO_CONFIG_DIR', str(ROOT / 'storage' / 'yolo_config'))

def main():
    with contextlib.redirect_stdout(sys.stderr):
        import cv2
        import torch
        from ultralytics import YOLO
        modelo = YOLO(str(ROOT / 'ai' / 'models' / 'yolo11n.pt'))

        def vetor(caminho):
            img = cv2.imread(str(caminho))
            if img is None:
                raise ValueError('Não foi possível abrir a imagem.')
            resultado = modelo.predict(img, conf=0.35, classes=[19], verbose=False)[0]
            if len(resultado.boxes) != 1:
                raise ValueError('A foto precisa conter exatamente um bovino detectado.')
            x1, y1, x2, y2 = (int(v) for v in resultado.boxes.xyxy[0].tolist())
            recorte = img[max(0,y1):max(0,y2), max(0,x1):max(0,x2)]
            if recorte.size == 0:
                raise ValueError('Não foi possível recortar o animal.')
            saida = modelo.embed(recorte, verbose=False)
            return torch.nn.functional.normalize(saida[0].flatten(), dim=0)

        modo, entrada = sys.argv[1:3]
        alvo = vetor(entrada)
        if modo == 'validar':
            resposta = {'ok': True}
        elif modo == 'comparar':
            with sqlite3.connect(str(ROOT / 'storage' / 'agrovigia.sqlite')) as db:
                linhas = db.execute('SELECT a.id,a.identificacao,COALESCE(a.nome,\'\'),f.arquivo FROM fotos_referencia f JOIN animais a ON a.id=f.animal_id ORDER BY f.id').fetchall()
            por_animal = {}
            for ident, codigo, nome, arquivo in linhas:
                if Path(arquivo).name != arquivo:
                    continue
                try:
                    score = float(torch.dot(alvo, vetor(ROOT / 'storage' / 'referencias' / arquivo)))
                except (ValueError, OSError):
                    continue
                if ident not in por_animal or score > por_animal[ident]['similaridade']:
                    por_animal[ident] = {'id': ident, 'identificacao': codigo, 'nome': nome, 'similaridade': score}
            resposta = {'candidatos': sorted(por_animal.values(), key=lambda x: x['similaridade'], reverse=True)[:3]}
        else:
            raise ValueError('Operação inválida.')
    print(json.dumps(resposta, ensure_ascii=False))

if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'erro': str(error)}, ensure_ascii=False))
        sys.exit(1)
