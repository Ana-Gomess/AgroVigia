"""Exporta o detector e os descritores visuais usados pelo navegador."""

import os
from pathlib import Path

import torch
from torch import nn
from torch.nn import functional as F

ROOT = Path(__file__).resolve().parents[1]
SIZE = 320


class Comparador(nn.Module):
    def __init__(self, model):
        super().__init__()
        self.layers = model.model
        self.saved_layers = set(model.save)
        head = self.layers[-1]
        head.export = True
        head.format = "onnx"
        head.dynamic = False

    def forward(self, image):
        saved, features = [], []
        current = image
        for layer in self.layers:
            if isinstance(layer.f, int) and layer.f != -1:
                current = saved[layer.f]
            elif isinstance(layer.f, list):
                current = [current if source == -1 else saved[source] for source in layer.f]
            current = layer(current)
            saved.append(current if layer.i in self.saved_layers else None)
            if layer.i in (6, 10):
                pooled = F.adaptive_avg_pool2d(current, (2, 2)).flatten(1)
                features.append(F.normalize(pooled, dim=1))
        # xywh e probabilidade da classe COCO 19 (cow).
        return torch.cat((current[:, :4], current[:, 23:24]), dim=1), torch.cat(features, dim=1)


if __name__ == "__main__":
    os.environ.setdefault("YOLO_CONFIG_DIR", str(ROOT / "storage" / "yolo_config"))
    from ultralytics import YOLO

    torch.set_num_threads(2)
    model = YOLO(str(ROOT / "ai" / "models" / "yolo11n.pt")).model.float().eval().fuse()
    export = Comparador(model).eval()
    destination = ROOT / "public" / "assets" / "comparacao" / "yolo11n-bovino-v1.onnx"
    destination.parent.mkdir(parents=True, exist_ok=True)
    torch.onnx.export(
        export, torch.zeros((1, 3, SIZE, SIZE)), str(destination),
        input_names=["imagem"], output_names=["bovinos", "descritor"],
        opset_version=17, dynamo=False,
    )
    print(destination)
