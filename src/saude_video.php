<?php
declare(strict_types=1);
require_once __DIR__ . '/ai_runtime.php';

function analisarCenarioSaude(string $tipo, int $exemplo): array
{
    $raiz = dirname(__DIR__);
    $log = tempnam($raiz.'/storage', 'saude_');
    if ($log === false) throw new RuntimeException('Não foi possível preparar a análise.');
    try {
        $processo = proc_open(
            [pythonExecutavel(), $raiz.'/ai/saude_sintetica.py',
             'infer', '--kind', $tipo, '--index', (string)$exemplo],
            [0=>['pipe','r'], 1=>['pipe','w'], 2=>['file',$log,'w']],
            $pipes, $raiz
        );
        if (!is_resource($processo)) throw new RuntimeException('Não foi possível iniciar a análise sintética.');
        fclose($pipes[0]);
        $saida = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $codigo = proc_close($processo);
        $resultado = json_decode($saida, true);
        if ($codigo !== 0 || !is_array($resultado) || !is_bool($resultado['detectado'] ?? null)) {
            error_log((string)file_get_contents($log));
            throw new RuntimeException('Falha na análise de saúde simulada. Confira o treinamento.');
        }
        return $resultado;
    } finally {
        unlink($log);
    }
}

function registrarSaudeVideo(PDO $pdo, array $video, int $videoId, int $imagemId, ?int $animalId,
    string $tipo, int $exemplo, float $segundo, array $resultado): ?int
{
    if (!$resultado['detectado']) return null;
    $existente = $pdo->prepare("SELECT id FROM alertas_sinteticos
        WHERE video_id=? AND animal_id IS ? AND tipo=? AND exemplo=? AND status='Pendente'");
    $existente->execute([$videoId, $animalId, $tipo, $exemplo]);
    $id = $existente->fetchColumn();
    if ($id !== false) return (int)$id;
    $inserir = $pdo->prepare("INSERT INTO alertas_sinteticos
        (tipo,exemplo,setor_id,animal_id,resultado,video_id,imagem_id,segundo_video) VALUES (?,?,?,?,?,?,?,?)");
    $inserir->execute([$tipo,$exemplo,$video['setor_id'],$animalId,
        json_encode($resultado,JSON_UNESCAPED_UNICODE),$videoId,$imagemId,$segundo]);
    return (int)$pdo->lastInsertId();
}
