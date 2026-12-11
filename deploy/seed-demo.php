<?php
declare(strict_types=1);

// Executado somente no contêiner de demonstração, antes de iniciar o Apache.
require_once dirname(__DIR__) . '/src/database.php';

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
    $pdo->exec("INSERT OR IGNORE INTO propriedade(id, nome, observacoes) VALUES (1, 'Fazenda de demonstração', 'Dados ilustrativos para apresentação acadêmica.')");
    $pdo->exec("INSERT OR IGNORE INTO setores(nome, descricao) VALUES ('Bebedouro', 'Setor ilustrativo usado no vídeo gravado.')");
    $st = $pdo->query("SELECT id FROM setores WHERE nome = 'Bebedouro'");
    $setorId = (int) $st->fetchColumn();
    $camera = $pdo->prepare("INSERT OR IGNORE INTO cameras(setor_id, nome, localizacao, observacoes) VALUES (?, 'Câmera de demonstração', 'Área do bebedouro', 'Vídeo gravado; não há câmera conectada ao servidor.')");
    $camera->execute([$setorId]);
    $st = $pdo->prepare("SELECT id FROM cameras WHERE setor_id = ? AND nome = 'Câmera de demonstração'");
    $st->execute([$setorId]);
    $cameraId = (int) $st->fetchColumn();

    $inserirAnimal = $pdo->prepare('INSERT OR IGNORE INTO animais(identificacao, nome, sexo, observacoes) VALUES (?, ?, ?, ?)');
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
        $inserirAnimal->execute([$codigo, sprintf('Vaca %03d', $numero), 'Fêmea', 'Cadastro ilustrativo com foto fornecida para a apresentação.']);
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
    $st->execute([$setorId, $cameraId, $nomeVideo, 'Bovinos no bebedouro · vídeo gravado para demonstração']);
    $pdo->commit();
    echo "Dados de demonstração preparados: 10 animais, 1 vídeo.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
