<?php
declare(strict_types=1);

/** Cenários fixos para a demonstração acadêmica; estes vínculos não vêm de reidentificação por IA. */
function cenariosDemoSaude(PDO $pdo): array
{
    $definicoes = [
        ['tipo'=>'ferida','exemplo'=>1,'arquivo'=>'ferida_1.png','animal'=>'vaca_008','rotulo'=>'Possível ferimento externo (simulação)'],
        ['tipo'=>'ferida','exemplo'=>2,'arquivo'=>'ferida_2.png','animal'=>'vaca_001','rotulo'=>'Possível ferimento externo (simulação)'],
        ['tipo'=>'termica','exemplo'=>1,'arquivo'=>'termica_1.png','animal'=>'vaca_008','rotulo'=>'Possível alteração térmica (simulação)'],
        ['tipo'=>'termica','exemplo'=>2,'arquivo'=>'termica_2.png','animal'=>'vaca_004','rotulo'=>'Possível alteração térmica (simulação)'],
    ];
    $buscar = $pdo->prepare('SELECT id, nome, identificacao FROM animais WHERE identificacao = ?');
    $setor = $pdo->query("SELECT id FROM setores WHERE LOWER(nome) LIKE '%bebedouro%' LIMIT 1")->fetchColumn();
    foreach ($definicoes as &$cenario) {
        $buscar->execute([$cenario['animal']]);
        $animal = $buscar->fetch();
        $cenario['animal_id'] = $animal ? (int)$animal['id'] : null;
        $cenario['animal_nome'] = $animal ? (string)($animal['nome'] ?: $animal['identificacao']) : $cenario['animal'];
        $cenario['setor_id'] = $setor === false ? null : (int)$setor;
    }
    unset($cenario);
    return $definicoes;
}

function gerarAlertasDemoSaude(PDO $pdo): int
{
    $root = dirname(__DIR__);
    $cenarios = cenariosDemoSaude($pdo);
    foreach ($cenarios as $c) {
        if (!$c['animal_id']) throw new RuntimeException('Não foi encontrada a ficha ' . $c['animal'] . ' para associar a imagem de demonstração.');
        if (!is_file($root . '/public/assets/demo/' . $c['arquivo'])) throw new RuntimeException('Imagem de demonstração ausente: ' . $c['arquivo']);
    }
    $existe = $pdo->prepare("SELECT id FROM alertas_sinteticos WHERE arquivo_demo=? AND animal_id=? AND status='Pendente' LIMIT 1");
    $inserir = $pdo->prepare('INSERT INTO alertas_sinteticos(tipo,exemplo,setor_id,animal_id,resultado,arquivo_demo) VALUES (?,?,?,?,?,?)');
    $criados = 0;
    $pdo->beginTransaction();
    try {
        foreach ($cenarios as $c) {
            $existe->execute([$c['arquivo'],$c['animal_id']]);
            if ($existe->fetchColumn()) continue;
            $resultado = [
                'demonstracao' => true,
                'arquivo' => $c['arquivo'],
                'sinal' => $c['rotulo'],
                'associacao' => 'preconfigurada para apresentação; não validada por reidentificação visual',
                'aviso' => $c['tipo'] === 'termica' ? 'Ilustração térmica; não contém temperatura medida.' : 'Imagem de demonstração; não é diagnóstico clínico.',
            ];
            $inserir->execute([$c['tipo'],$c['exemplo'],$c['setor_id'],$c['animal_id'],json_encode($resultado,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$c['arquivo']]);
            $criados++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $criados;
}
