<?php
declare(strict_types=1);

// Executado somente no contêiner de demonstração, antes de iniciar o Apache.
require_once dirname(__DIR__) . '/src/database.php';
require_once dirname(__DIR__) . '/src/demo_saude.php';

$raiz = dirname(__DIR__);
$fonte = __DIR__ . '/demo-seed';
$pdo = banco();
$referencias = $raiz . '/storage/referencias';
$videos = $raiz . '/storage/videos';
foreach ([$referencias, $videos] as $pasta) {
    if (!is_dir($pasta) && !mkdir($pasta, 0770, true) && !is_dir($pasta)) {
        throw new RuntimeException('Não foi possível preparar ' . $pasta);
    }
}

$pdo->beginTransaction();
try {
    $pdo->exec("INSERT OR IGNORE INTO configuracoes(chave, valor) VALUES ('total_rebanho', '10')");
    $pdo->exec("INSERT INTO propriedade(id, nome, municipio, estado, observacoes)
        VALUES (1, 'Fazenda Teste', 'Parauapebas', 'Pará', 'Dados de demonstração para apresentação acadêmica.')
        ON CONFLICT(id) DO UPDATE SET nome=excluded.nome, municipio=excluded.municipio,
        estado=excluded.estado, observacoes=excluded.observacoes");
    $pdo->exec("UPDATE setores SET nome='bebedouro norte', descricao='' WHERE nome='Bebedouro'");
    $pdo->exec("INSERT OR IGNORE INTO setores(nome, descricao) VALUES ('bebedouro norte', ''), ('cocho sul', '')");
    $setorBebedouro = (int) $pdo->query("SELECT id FROM setores WHERE nome='bebedouro norte'")->fetchColumn();
    $setorCocho = (int) $pdo->query("SELECT id FROM setores WHERE nome='cocho sul'")->fetchColumn();
    $pdo->exec("UPDATE cameras SET nome='camera bebedouro', localizacao='no bebedouro', observacoes=''
        WHERE setor_id={$setorBebedouro} AND nome='Câmera de demonstração'");
    $camerasDemo = $pdo->prepare('INSERT OR IGNORE INTO cameras(setor_id, nome, localizacao, observacoes) VALUES (?, ?, ?, ?)');
    $camerasDemo->execute([$setorBebedouro, 'camera bebedouro', 'no bebedouro', '']);
    $camerasDemo->execute([$setorCocho, 'camera cocho', 'no cocho', '']);
    $st = $pdo->prepare("SELECT id FROM cameras WHERE setor_id = ? AND nome = 'camera bebedouro'");
    $st->execute([$setorBebedouro]);
    $cameraId = (int) $st->fetchColumn();

    $animaisDemo = [
        1 => ['nelore', 'Fêmea'], 2 => ['nelore', 'Macho'], 3 => ['frizona', 'Macho'],
        4 => ['frizona', 'Macho'], 5 => ['frizona', 'Fêmea'], 6 => ['leiteira', 'Fêmea'],
        7 => ['Brahman Vermelho', 'Macho'], 8 => ['Hereford', 'Fêmea'],
        9 => ['nelore', 'Macho'], 10 => ['nelore', 'Macho'],
    ];
    $inserirAnimal = $pdo->prepare("INSERT INTO animais(identificacao, nome, raca, sexo, observacoes)
        VALUES (?, NULL, ?, ?, 'Cadastro ilustrativo com foto fornecida para a apresentação.')
        ON CONFLICT(identificacao) DO UPDATE SET nome=NULL, raca=excluded.raca,
        sexo=excluded.sexo, observacoes=excluded.observacoes");
    $buscarAnimal = $pdo->prepare('SELECT id FROM animais WHERE identificacao = ?');
    $inserirFoto = $pdo->prepare('INSERT OR IGNORE INTO fotos_referencia(animal_id, arquivo) VALUES (?, ?)');
    for ($numero = 1; $numero <= 10; $numero++) {
        $codigo = sprintf('vaca_%03d', $numero);
        $imagem = array_values(array_filter([
            $fonte . '/animais/' . $codigo . '.jpg',
            $fonte . '/animais/' . $codigo . '.jpeg',
        ], 'is_file'));
        if (count($imagem) !== 1 || !is_file($imagem[0])) {
            throw new RuntimeException('Foto de demonstração ausente: ' . $codigo);
        }
        [$raca, $sexo] = $animaisDemo[$numero];
        $inserirAnimal->execute([$codigo, $raca, $sexo]);
        $buscarAnimal->execute([$codigo]);
        $animalId = (int) $buscarAnimal->fetchColumn();
        $nomeFoto = md5('agrovigia-demo:' . $codigo) . '.jpg';
        if (!copy($imagem[0], $referencias . '/' . $nomeFoto)) {
            throw new RuntimeException('Falha ao copiar a foto ' . $codigo);
        }
        $inserirFoto->execute([$animalId, $nomeFoto]);
    }

    $nomeVideo = md5('agrovigia-demo:video-bebedouro') . '.mp4';
    if (!is_file($fonte . '/pasto.mp4') || !copy($fonte . '/pasto.mp4', $videos . '/' . $nomeVideo)) {
        throw new RuntimeException('Falha ao preparar o vídeo de demonstração.');
    }
    $st = $pdo->prepare('INSERT OR IGNORE INTO videos_camera(setor_id, camera_id, arquivo, legenda) VALUES (?, ?, ?, ?)');
    $st->execute([$setorBebedouro, $cameraId, $nomeVideo, 'Bovinos no bebedouro · vídeo gravado para demonstração']);
    $pdo->commit();
    $alertas = gerarAlertasDemoSaude($pdo);
    echo "Dados de demonstração preparados: 10 animais, 2 setores, 1 vídeo e {$alertas} alerta(s) de saúde novo(s).\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
