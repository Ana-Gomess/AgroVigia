<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__, 2) . '/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $pdo = banco();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $saida = [];

    $consultaRefs = $pdo->prepare('SELECT id FROM fotos_referencia WHERE animal_id = ? ORDER BY id DESC LIMIT 4');
    $referencias = static function (int $animalId) use ($consultaRefs): array {
        $consultaRefs->execute([$animalId]);
        return array_map(static fn($id) => '/identificacao.php?foto=' . (int) $id, $consultaRefs->fetchAll(PDO::FETCH_COLUMN));
    };
    $consultaManejos = $pdo->prepare('SELECT tipo, data_manejo, item, peso_kg FROM manejos WHERE animal_id = ? ORDER BY data_manejo DESC, id DESC LIMIT 5');
    $consultaTotalOc = $pdo->prepare('SELECT COUNT(*) FROM ocorrencias WHERE animal_id = ?');
    $fichaAnimal = static function (array $r, string $prefixo) use ($consultaManejos, $consultaTotalOc): ?array {
        if (($r[$prefixo . 'id'] ?? null) === null) return null;
        $id = (int) $r[$prefixo . 'id'];
        $consultaManejos->execute([$id]);
        $consultaTotalOc->execute([$id]);
        return [
            'id' => $id,
            'nome' => $r[$prefixo . 'nome'],
            'identificacao' => $r[$prefixo . 'identificacao'],
            'raca' => $r[$prefixo . 'raca'],
            'sexo' => $r[$prefixo . 'sexo'],
            'nascimento' => $r[$prefixo . 'nascimento'],
            'observacoes' => $r[$prefixo . 'observacoes'] ?? null,
            'total_ocorrencias' => (int) $consultaTotalOc->fetchColumn(),
            'ultimos_manejos' => $consultaManejos->fetchAll(),
        ];
    };
    $videoPacote = static function ($videoId, $legenda, $segundo = null): ?array {
        if (!$videoId) return null;
        return [
            'url' => '/api/camera_simulada_video.php?id=' . (int) $videoId,
            'nome' => $legenda ?: ('Vídeo #' . (int) $videoId),
            'segundo' => $segundo === null ? null : round((float) $segundo, 1),
        ];
    };

    $oc = $pdo->query("SELECT o.id, o.animal_id, o.data_ocorrencia, o.tipo, o.descricao, o.local, o.criado_em,
            a.nome AS a_nome, a.identificacao AS a_identificacao, a.raca AS a_raca, a.sexo AS a_sexo,
            a.nascimento AS a_nascimento, a.observacoes AS a_observacoes,
            oa.analise_id, an.id AS analise_media_id,
            ic.id AS camera_imagem_id, ic.video_id AS video_id, v.legenda AS video_legenda
        FROM ocorrencias o JOIN animais a ON a.id = o.animal_id
        LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id = o.id
        LEFT JOIN analises an ON an.id = oa.analise_id
        LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id = o.id
        LEFT JOIN imagens_cameras ic ON ic.id = oic.imagem_id
        LEFT JOIN videos_camera v ON v.id = ic.video_id
        WHERE o.status = 'Pendente' ORDER BY o.id DESC")->fetchAll();
    foreach ($oc as $r) {
        $foto = null;
        if ($r['camera_imagem_id']) $foto = '/propriedade.php?imagem=' . (int) $r['camera_imagem_id'];
        elseif ($r['analise_media_id']) $foto = '/analise.php?imagem=' . (int) $r['analise_media_id'];
        $ficha = $fichaAnimal([
            'a_id' => $r['animal_id'], 'a_nome' => $r['a_nome'], 'a_identificacao' => $r['a_identificacao'],
            'a_raca' => $r['a_raca'], 'a_sexo' => $r['a_sexo'], 'a_nascimento' => $r['a_nascimento'],
            'a_observacoes' => $r['a_observacoes'],
        ], 'a_');
        $saida[] = [
            'id' => 'ocorrencia:' . (int) $r['id'], 'tipo' => 'ocorrencia',
            'titulo' => ($ficha['nome'] ? $ficha['nome'] . ' · ' : '') . $ficha['identificacao'],
            'estado' => 'Pendente', 'data' => $r['data_ocorrencia'],
            'descricao' => $r['tipo'] . ': ' . $r['descricao'],
            'local' => $r['local'] ?: 'Não informado',
            'foto' => $foto,
            'video' => $videoPacote($r['video_id'], $r['video_legenda']),
            'animal' => $ficha,
            'referencias' => $referencias((int) $r['animal_id']),
        ];
    }

    $cam = $pdo->query("SELECT ac.id, ac.criado_em, i.id AS imagem_id, i.quantidade_bovinos, i.legenda,
            i.video_id AS video_id, v.legenda AS video_legenda,
            s.nome AS setor_nome, c.nome AS camera_nome
        FROM alertas_camera ac
        JOIN imagens_cameras i ON i.id = ac.imagem_id
        JOIN setores s ON s.id = i.setor_id
        LEFT JOIN cameras c ON c.id = i.camera_id
        LEFT JOIN videos_camera v ON v.id = i.video_id
        WHERE ac.status = 'Pendente' ORDER BY ac.id DESC")->fetchAll();
    foreach ($cam as $r) {
        $saida[] = [
            'id' => 'camera:' . (int) $r['id'], 'tipo' => 'camera',
            'titulo' => 'Possível presença de bovinos', 'estado' => 'Pendente',
            'data' => $r['criado_em'],
            'descricao' => 'A IA detectou ' . (int) $r['quantidade_bovinos'] . ' possível(is) bovino(s). Confira a imagem; isso não é uma avaliação de saúde.',
            'local' => $r['setor_nome'] . ($r['camera_nome'] ? ' · ' . $r['camera_nome'] : ''),
            'foto' => '/propriedade.php?imagem=' . (int) $r['imagem_id'],
            'video' => $videoPacote($r['video_id'], $r['video_legenda']),
            'animal' => null, 'referencias' => [], 'legenda' => $r['legenda'],
        ];
    }

    foreach ($pdo->query("SELECT a.*, s.nome AS setor,
            n.id AS ficha_id, n.nome AS ficha_nome, n.identificacao AS ficha_identificacao,
            n.raca AS ficha_raca, n.sexo AS ficha_sexo, n.nascimento AS ficha_nascimento,
            n.observacoes AS ficha_observacoes,
            c.nome AS camera_nome, c.localizacao, c.latitude, c.longitude,
            v.legenda AS video_legenda
        FROM alertas_sinteticos a
        LEFT JOIN setores s ON s.id = a.setor_id
        LEFT JOIN animais n ON n.id = a.animal_id
        LEFT JOIN videos_camera v ON v.id = a.video_id
        LEFT JOIN cameras c ON c.id = v.camera_id
        WHERE a.status = 'Pendente'")->fetchAll() as $a) {
        $ficha = $fichaAnimal([
            'ficha_id' => $a['ficha_id'], 'ficha_nome' => $a['ficha_nome'],
            'ficha_identificacao' => $a['ficha_identificacao'], 'ficha_raca' => $a['ficha_raca'],
            'ficha_sexo' => $a['ficha_sexo'], 'ficha_nascimento' => $a['ficha_nascimento'],
            'ficha_observacoes' => $a['ficha_observacoes'],
        ], 'ficha_');
        $imagemSintetica = '/saude_simulada.php?imagem=1&tipo=' . $a['tipo'] . '&exemplo=' . (int) $a['exemplo'];
        $local = ($a['setor'] ?? 'Não informado') . ($a['camera_nome'] ? ' · ' . $a['camera_nome'] : '') . ($a['localizacao'] ? ' · ' . $a['localizacao'] : '');
        $descricao = 'Padrão artificial detectado. Sem validade clínica ou medição de temperatura.';
        if ($a['video_id']) $descricao .= ' Vídeo #' . (int) $a['video_id'] . ' aos ' . round((float) $a['segundo_video'], 1) . ' segundos. Animal associado manualmente à demonstração.';
        $saida[] = [
            'id' => 'simulacao:' . (int) $a['id'], 'tipo' => 'simulacao',
            'titulo' => 'SIMULAÇÃO · ' . ($a['tipo'] === 'ferida' ? 'Lesão visual sintética' : 'Aquecimento fictício'),
            'estado' => 'Pendente', 'data' => $a['criado_em'], 'descricao' => $descricao, 'local' => $local,
            'foto' => $a['imagem_id'] ? '/propriedade.php?imagem=' . (int) $a['imagem_id'] : $imagemSintetica,
            'evidencias' => $a['imagem_id'] ? [$imagemSintetica] : [],
            'video' => $videoPacote($a['video_id'], $a['video_legenda'], $a['segundo_video']),
            'animal' => $ficha,
            'referencias' => $ficha ? $referencias($ficha['id']) : [],
            'latitude' => $a['latitude'], 'longitude' => $a['longitude'],
        ];
    }

    echo json_encode(['alertas' => $saida, 'prazo_dias' => 7, 'csrf' => $_SESSION['csrf']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('VisãoPecuaria pacotes offline: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível preparar os alertas para uso offline.'], JSON_UNESCAPED_UNICODE);
}
