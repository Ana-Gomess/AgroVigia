"""Salva um recorte por caixa detectada, usando coordenadas normalizadas."""
import json
import sys
from pathlib import Path

from PIL import Image, ImageOps


def main():
    origem = Path(sys.argv[1])
    deteccoes = json.loads(Path(sys.argv[2]).read_text(encoding="utf-8"))
    destino = Path(sys.argv[3])
    destino.mkdir(parents=True, exist_ok=True)
    with Image.open(origem) as arquivo:
        imagem = ImageOps.exif_transpose(arquivo).convert("RGB")
    width, height = imagem.size
    arquivos = []
    for indice, caixa in enumerate(deteccoes, start=1):
        if not isinstance(caixa, list) or len(caixa) != 4:
            raise ValueError("Caixa de detecção inválida.")
        x1, y1, x2, y2 = (float(valor) for valor in caixa)
        esquerda = max(0, min(width - 1, round(x1 * width)))
        topo = max(0, min(height - 1, round(y1 * height)))
        direita = max(esquerda + 1, min(width, round(x2 * width)))
        base = max(topo + 1, min(height, round(y2 * height)))
        margem_x = max(2, round((direita - esquerda) * 0.08))
        margem_y = max(2, round((base - topo) * 0.08))
        recorte = imagem.crop((max(0, esquerda - margem_x), max(0, topo - margem_y),
                               min(width, direita + margem_x), min(height, base + margem_y)))
        nome = f"animal_{indice:03d}.jpg"
        recorte.save(destino / nome, format="JPEG", quality=88, optimize=True)
        arquivos.append(nome)
    print(json.dumps({"arquivos": arquivos}, ensure_ascii=False))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(json.dumps({"erro": str(error)}, ensure_ascii=False))
        sys.exit(1)
