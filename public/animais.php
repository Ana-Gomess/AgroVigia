<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$valores = ['identificacao' => '', 'nome' => '', 'raca' => '', 'sexo' => '', 'nascimento' => '', 'observacoes' => ''];
$erros = [];
$errosFlash = $_SESSION['erro_animais'] ?? [];
unset($_SESSION['erro_animais']);
$erros = is_array($errosFlash) ? $errosFlash : [];
$sucesso = $_SESSION['sucesso'] ?? null;
unset($_SESSION['sucesso']);
$animais = [];
$edicaoId = null;
$confirmar = null;
$pdo = null;
try {
    $pdo = banco();
} catch (PDOException $ex) {
    error_log('VisãoPecuária banco: ' . $ex->getMessage());
    $erros[] = 'Não foi possível abrir o banco de dados. Verifique se a pasta storage permite gravação e se o PDO SQLite está habilitado.';
}
if ($pdo !== null && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['editar'])) {
    $id = filter_var($_GET['editar'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) { $erros[] = 'Animal inválido.'; }
    else {
        $stmt = $pdo->prepare('SELECT identificacao, nome, raca, sexo, nascimento, observacoes FROM animais WHERE id = ?');
        $stmt->execute([$id]);
        $animal = $stmt->fetch();
        if (!$animal) $erros[] = 'Animal não encontrado.';
        else { $edicaoId = $id; foreach ($valores as $campo => $_) $valores[$campo] = $animal[$campo] ?? ''; }
    }
}
if ($pdo !== null && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['excluir'])) {
    $id = filter_var($_GET['excluir'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) $erros[] = 'Animal inválido.';
    else {
        $stmt = $pdo->prepare('SELECT id, identificacao FROM animais WHERE id = ?');
        $stmt->execute([$id]);
        $confirmar = $stmt->fetch();
        if (!$confirmar) $erros[] = 'Animal não encontrado.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    $acao = isset($_POST['acao']) && is_string($_POST['acao']) ? $_POST['acao'] : 'criar';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!in_array($acao, ['criar', 'editar', 'excluir'], true)) $erros[] = 'Ação inválida.';
    if ($acao !== 'criar' && $id === false) $erros[] = 'Animal inválido.';
    if ($acao === 'editar' && $id !== false) $edicaoId = $id;
    foreach ($valores as $campo => $_) {
        $valores[$campo] = isset($_POST[$campo]) && is_string($_POST[$campo]) ? trim($_POST[$campo]) : '';
    }
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $erros[] = 'A sessão expirou. Atualize a página e tente novamente.';
    }
    if ($acao === 'excluir' && !$erros) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT arquivo FROM fotos_referencia WHERE animal_id = ?');
            $stmt->execute([$id]);
            $fotos = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare('DELETE FROM fotos_referencia WHERE animal_id = ?')->execute([$id]);
            $stmt = $pdo->prepare('DELETE FROM animais WHERE id = ?');
            $stmt->execute([$id]);
            $pdo->commit();
            foreach ($fotos as $foto) {
                $caminho = dirname(__DIR__) . '/storage/' . basename((string) $foto);
                if (is_file($caminho)) @unlink($caminho);
            }
            $_SESSION['sucesso'] = $stmt->rowCount() ? 'Animal excluído.' : 'Animal não encontrado.';
            header('Location: /animais.php', true, 303);
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ((int) ($ex->errorInfo[1] ?? 0) === 19) $erros[] = 'Este animal possui registros de manejo ou alertas associados. Remova esses registros primeiro para preservar o histórico.';
            else { error_log('VisãoPecuária exclusão: ' . $ex->getMessage()); $erros[] = 'Não foi possível excluir o animal.'; }
        }
        $_SESSION['erro_animais'] = $erros;
        header('Location: /animais.php', true, 303);
        exit;
    }
    if ($acao !== 'excluir') {
    if ($valores['identificacao'] === '' || mb_strlen($valores['identificacao']) > 80) $erros[] = 'Informe uma identificação com até 80 caracteres.';
    if (mb_strlen($valores['nome']) > 80) $erros[] = 'O nome deve ter até 80 caracteres.';
    if (mb_strlen($valores['raca']) > 80) $erros[] = 'A raça deve ter até 80 caracteres.';
    if (!in_array($valores['sexo'], ['', 'Macho', 'Fêmea'], true)) $erros[] = 'Selecione um sexo válido.';
    if (mb_strlen($valores['observacoes']) > 1000) $erros[] = 'As observações devem ter até 1.000 caracteres.';
    if ($valores['nascimento'] !== '') {
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valores['nascimento']);
        if (!$data || $data->format('Y-m-d') !== $valores['nascimento'] || $valores['nascimento'] > date('Y-m-d')) $erros[] = 'Informe uma data de nascimento válida que não seja futura.';
    }
    $fotoUpload = $_FILES['foto_referencia'] ?? null;
    if (is_array($fotoUpload) && ($fotoUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($fotoUpload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || ($fotoUpload['size'] ?? 0) < 1 || $fotoUpload['size'] > 8 * 1024 * 1024) $erros[] = 'A foto deve ter até 8 MB.';
        else {
            $mimeFoto = (new finfo(FILEINFO_MIME_TYPE))->file($fotoUpload['tmp_name']);
            if (!in_array($mimeFoto, ['image/jpeg', 'image/png'], true) || !@getimagesize($fotoUpload['tmp_name'])) $erros[] = 'Envie uma imagem JPEG ou PNG válida.';
        }
    }
    if (!$erros) {
        try {
            $sql = $acao === 'editar'
                ? 'UPDATE animais SET identificacao = :identificacao, nome = :nome, raca = :raca, sexo = :sexo, nascimento = :nascimento, observacoes = :observacoes WHERE id = :id'
                : 'INSERT INTO animais (identificacao, nome, raca, sexo, nascimento, observacoes) VALUES (:identificacao, :nome, :raca, :sexo, :nascimento, :observacoes)';
            $stmt = $pdo->prepare($sql);
            $parametros = array_map(static fn(string $valor): ?string => $valor === '' ? null : $valor, $valores);
            if ($acao === 'editar') $parametros['id'] = $id;
            $stmt->execute($parametros);
            $animalIdFoto = $acao === 'editar' ? (int)$id : (int)$pdo->lastInsertId();
            if (is_array($fotoUpload) && ($fotoUpload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $diretorioFotos = dirname(__DIR__) . '/storage/referencias';
                if (!is_dir($diretorioFotos) && !mkdir($diretorioFotos, 0770, true) && !is_dir($diretorioFotos)) throw new RuntimeException('Não foi possível preparar as fotos.');
                $ext = $mimeFoto === 'image/png' ? 'png' : 'jpg';
                $nomeFoto = bin2hex(random_bytes(16)) . '.' . $ext;
                $destinoFoto = $diretorioFotos . '/' . $nomeFoto;
                if (!move_uploaded_file($fotoUpload['tmp_name'], $destinoFoto)) throw new RuntimeException('Não foi possível salvar a foto.');
                try { $fotoStmt=$pdo->prepare('INSERT INTO fotos_referencia(animal_id,arquivo) VALUES (?,?)'); $fotoStmt->execute([$animalIdFoto,$nomeFoto]); }
                catch (Throwable $fotoErro) { @unlink($destinoFoto); throw $fotoErro; }
            }
            $_SESSION['sucesso'] = $acao === 'editar' ? ($stmt->rowCount() ? 'Animal atualizado com sucesso.' : 'Animal não encontrado ou sem alterações.') : 'Animal cadastrado com sucesso.';
            header('Location: /animais.php', true, 303);
            exit;
        } catch (PDOException $ex) {
            if ((int) ($ex->errorInfo[1] ?? 0) === 19) $erros[] = 'Não foi possível salvar. Verifique se a identificação já está cadastrada.';
            else { error_log('VisãoPecuária cadastro: ' . $ex->getMessage()); $erros[] = 'Não foi possível salvar o animal. Tente novamente.'; }
        } catch (Throwable $ex) {
            error_log('VisãoPecuária foto do animal: ' . $ex->getMessage());
            $erros[] = 'O animal foi salvo, mas não foi possível anexar a foto. Você pode tentar novamente ao editar o cadastro.';
        }
    }
    }
}
if ($pdo !== null) {
    try { $animais = $pdo->query('SELECT a.id, a.identificacao, a.nome, a.raca, a.sexo, a.nascimento, a.observacoes, (SELECT id FROM fotos_referencia f WHERE f.animal_id=a.id ORDER BY f.id DESC LIMIT 1) AS foto_id FROM animais a ORDER BY a.id DESC')->fetchAll(); }
    catch (PDOException $ex) { error_log('VisãoPecuária listagem: ' . $ex->getMessage()); $erros[] = 'Não foi possível carregar os animais cadastrados.'; }
}
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Animais | VisãoPecuária</title><link rel="stylesheet" href="/assets/css/style.css"></head>
<body><header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuária</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">REBANHO</p><h1>Cadastro de animais</h1><p class="introducao">Registre as informações básicas e acompanhe os animais cadastrados neste computador.</p>
<?php if ($sucesso): ?><div class="mensagem sucesso" role="status"><?= e($sucesso) ?></div><?php endif; ?>
<?php if ($erros): ?><div class="mensagem erro" role="alert"><strong>Revise as informações:</strong><ul><?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($confirmar): ?><section class="painel confirmacao" aria-labelledby="confirmar-titulo"><h2 id="confirmar-titulo">Confirmar exclusão</h2><p>Deseja excluir o animal <strong><?= e($confirmar['identificacao']) ?></strong>? Esta ação não pode ser desfeita.</p><form method="post" action="/animais.php"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $confirmar['id'] ?>"><button type="submit" class="botao-excluir">Sim, excluir animal</button> <a class="nav-link" href="/animais.php">Cancelar</a></form></section><?php endif; ?>
<div class="cadastro-grade"><section class="painel"><h2><?= $edicaoId ? 'Editar animal' : 'Novo animal' ?></h2><p class="ajuda">A identificação é obrigatória. Os demais campos são opcionais.</p>
<form method="post" enctype="multipart/form-data" action="/animais.php"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<input type="hidden" name="acao" value="<?= $edicaoId ? 'editar' : 'criar' ?>"><?php if ($edicaoId): ?><input type="hidden" name="id" value="<?= (int) $edicaoId ?>"><?php endif; ?>
<label for="identificacao">Identificação <span aria-hidden="true">*</span></label><input id="identificacao" name="identificacao" required maxlength="80" value="<?= e($valores['identificacao']) ?>" placeholder="Ex.: BOI-001">
<label for="nome">Nome do animal</label><input id="nome" name="nome" maxlength="80" value="<?= e($valores['nome']) ?>" placeholder="Ex.: Estrela">
<label for="raca">Raça</label><input id="raca" name="raca" maxlength="80" value="<?= e($valores['raca']) ?>" placeholder="Ex.: Nelore">
<label for="sexo">Sexo</label><select id="sexo" name="sexo"><option value="">Não informado</option><?php foreach (['Macho', 'Fêmea'] as $sexo): ?><option value="<?= e($sexo) ?>" <?= $valores['sexo'] === $sexo ? 'selected' : '' ?>><?= e($sexo) ?></option><?php endforeach; ?></select>
<label for="nascimento">Data de nascimento</label><input type="date" id="nascimento" name="nascimento" max="<?= e(date('Y-m-d')) ?>" value="<?= e($valores['nascimento']) ?>">
<label for="foto_referencia">Foto do animal (opcional)</label><input type="file" id="foto_referencia" name="foto_referencia" accept="image/jpeg,image/png" capture="environment"><p class="ajuda">JPEG ou PNG, até 8 MB. A foto aparecerá na lista e na ficha do animal.</p>
<label for="observacoes">Observações</label><textarea id="observacoes" name="observacoes" maxlength="1000" rows="4"><?= e($valores['observacoes']) ?></textarea>
<button type="submit" <?= $pdo === null ? 'disabled' : '' ?>><?= $edicaoId ? 'Salvar alterações' : 'Cadastrar animal' ?></button><?php if ($edicaoId): ?> <a class="nav-link" href="/animais.php">Cancelar edição</a><?php endif; ?></form></section>
<section class="painel"><div class="lista-cabecalho"><div><h2>Animais cadastrados</h2><p class="ajuda"><?= count($animais) ?> registro(s)</p></div></div>
<?php if (!$animais): ?><p class="vazio">Ainda não há animais cadastrados. Preencha o formulário para começar.</p><?php else: ?>
<div class="lista-animais"><?php foreach ($animais as $animal): ?><article class="animal animal-com-foto"><?php if($animal['foto_id']):?><img class="animal-miniatura" src="/identificacao.php?foto=<?=(int)$animal['foto_id']?>" alt="Foto de <?=e($animal['nome'] ?: $animal['identificacao'])?>"><?php else:?><div class="animal-sem-foto" aria-hidden="true">🐄</div><?php endif;?><div><h3><?= e($animal['nome'] ? $animal['nome'] . ' · ' . $animal['identificacao'] : $animal['identificacao']) ?></h3><p>Raça: <?= e($animal['raca'] ?: 'Não informada') ?> · Sexo: <?= e($animal['sexo'] ?: 'Não informado') ?></p><?php if ($animal['nascimento']): ?><p>Nascimento: <?= e(date('d/m/Y', strtotime($animal['nascimento']))) ?></p><?php endif; ?><?php if ($animal['observacoes']): ?><p class="observacao"><?= nl2br(e($animal['observacoes'])) ?></p><?php endif; ?><div class="acoes-animal"><a class="nav-link" href="/animal.php?id=<?= (int) $animal['id'] ?>">Ver ficha<span class="sr-only"> <?= e($animal['identificacao']) ?></span></a><a class="nav-link" href="/identificacao.php?animal=<?=(int)$animal['id']?>">Adicionar/ver fotos</a><a class="nav-link" href="/animais.php?editar=<?= (int) $animal['id'] ?>">Editar<span class="sr-only"> <?= e($animal['identificacao']) ?></span></a><a class="link-excluir" href="/animais.php?excluir=<?= (int) $animal['id'] ?>">Excluir<span class="sr-only"> <?= e($animal['identificacao']) ?></span></a></div></div></article><?php endforeach; ?></div><?php endif; ?></section></div></main>
<script defer src="/assets/js/app-shell.js"></script></body></html>
