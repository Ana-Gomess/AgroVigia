<?php
declare(strict_types=1);

function pythonExecutavel(): string
{
    $configurado = getenv('AGROVIGIA_PYTHON');
    return $configurado !== false && $configurado !== ''
        ? $configurado
        : dirname(__DIR__) . '/.venv/Scripts/python.exe';
}

function modeloDeteccao(): string
{
    return getenv('AGROVIGIA_LIGHT_AI') === '1'
        ? dirname(__DIR__) . '/public/assets/comparacao/yolo11n-bovino-v1.onnx'
        : dirname(__DIR__) . '/ai/models/yolo11n.pt';
}

function scriptDeteccao(): string
{
    return dirname(__DIR__) . '/ai/' . (getenv('AGROVIGIA_LIGHT_AI') === '1' ? 'detectar_onnx.py' : 'detectar.py');
}

function scriptComparacao(): string
{
    return dirname(__DIR__) . '/ai/' . (getenv('AGROVIGIA_LIGHT_AI') === '1' ? 'comparar_onnx.py' : 'comparar.py');
}
