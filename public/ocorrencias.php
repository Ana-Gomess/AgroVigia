<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function entrada(array $origem, string $chave): string { return isset($origem[$chave]) && is_string($origem[$chave]) ? trim($origem[$chave]) : ''; }
function idValido(mixed $valor): int|false { return filter_var($valor, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]); }
function dataValida(string $valor): bool {
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $data !== false && $data->format('Y-m-d') === $valor;
}
function dataBr(string $valor): string { return dataValida($valor) ? DateTimeImmutable::createFromFormat('!Y-m-d', $valor)->format('d/m/Y') : $valor; }

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$tipos = ['Observação', 'Possível ferimento', 'Manejo', 'Outro'];
$situacoes = ['Pendente', 'Verificada'];
$campos = ['animal_id'=>'', 'data_ocorrencia'=>date('Y-m-d'), 'tipo'=>'', 'descricao'=>'', 'local'=>'', 'imagem_camera_id'=>''];
$filtros = ['f_animal'=>entrada($_GET, 'f_animal'), 'f_inicio'=>entrada($_GET, 'f_inicio'), 'f_fim'=>entrada($_GET, 'f_fim'), 'f_status'=>entrada($_GET, 'f_status')];
$erros = []; $errosFiltros = []; $ocorrencias = []; $animais = $imagensCamera = []; $pdo = null; $edicaoId = null; $confirmar = null;
$sucesso = $_SESSION['ocorrencia_sucesso'] ?? null; unset($_SESSION['ocorrencia_sucesso']);
if ($filtros['f_animal'] !== '' && !idValido($filtros['f_animal'])) $errosFiltros[] = 'Selecione um animal válido no filtro.';
foreach (['f_inicio'=>'início', 'f_fim'=>'fim'] as $chave=>$rotulo) if ($filtros[$chave] !== '' && !dataValida($filtros[$chave])) $errosFiltros[] = 'Informe uma data de ' . $rotulo . ' válida no filtro.';
if (!$errosFiltros && $filtros['f_inicio'] !== '' && $filtros['f_fim'] !== '' && $filtros['f_inicio'] > $filtros['f_fim']) $errosFiltros[] = 'A data inicial não pode ser posterior à data final.';
if ($filtros['f_status'] !== '' && !in_array($filtros['f_status'], $situacoes, true)) $errosFiltros[] = 'Selecione uma situação válida no filtro.';
$queryFiltros = http_build_query(array_filter($filtros, static fn(string $valor): bool => $valor !== ''));
$retorno = '/ocorrencias.php' . ($queryFiltros !== '' ? '?' . $queryFiltros : '');
$separador = $queryFiltros !== '' ? '&' : '?';

try {
    $pdo = banco();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $animalInicial = idValido($_GET['animal'] ?? null);
        if ($animalInicial) $campos['animal_id'] = (string)$animalInicial;
        $imagemInicial = idValido($_GET['imagem_camera'] ?? null);
        if ($imagemInicial) $campos['imagem_camera_id'] = (string)$imagemInicial;
        foreach (['editar', 'excluir'] as $acaoGet) {
            if (!isset($_GET[$acaoGet])) continue;
            $id = idValido($_GET[$acaoGet]);
            $stmt = $pdo->prepare('SELECT o.*, a.identificacao, a.nome, oa.analise_id, oic.imagem_id AS imagem_camera_id FROM ocorrencias o JOIN animais a ON a.id=o.animal_id LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id=o.id LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id=o.id WHERE o.id=?');
            $stmt->execute([$id ?: 0]); $registro = $stmt->fetch();
            if (!$registro) { $erros[] = 'Ocorrência não encontrada.'; continue; }
            if ($acaoGet === 'editar') { $edicaoId = $id; foreach ($campos as $campo=>$_) $campos[$campo] = (string)($registro[$campo] ?? ''); }
            else $confirmar = $registro;
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = entrada($_POST, 'acao');
        $id = idValido($_POST['id'] ?? null);
        if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) $erros[] = 'A sessão expirou. Atualize a página e tente novamente.';
        if (!in_array($acao, ['criar','editar','excluir','verificar'], true)) $erros[] = 'Ação inválida.';
        if (in_array($acao, ['editar','excluir','verificar'], true) && !$id) $erros[] = 'Ocorrência inválida.';
        if (in_array($acao, ['criar','editar'], true)) {
            foreach ($campos as $campo=>$_) $campos[$campo] = entrada($_POST, $campo);
            if ($acao === 'editar' && $id) $edicaoId = $id;
            $animalId = idValido($campos['animal_id']);
            if (!$animalId) $erros[] = 'Selecione um animal cadastrado.';
            if (!dataValida($campos['data_ocorrencia']) || $campos['data_ocorrencia'] > date('Y-m-d')) $erros[] = 'Informe uma data válida que não seja futura.';
            if (!in_array($campos['tipo'], $tipos, true)) $erros[] = 'Selecione um tipo válido.';
            if ($campos['descricao'] === '' || mb_strlen($campos['descricao']) > 1000) $erros[] = 'Informe uma descrição com até 1.000 caracteres.';
            if (mb_strlen($campos['local']) > 100) $erros[] = 'O local deve ter até 100 caracteres.';
            $imagemCameraId=$campos['imagem_camera_id']===''?null:idValido($campos['imagem_camera_id']);
            if($campos['imagem_camera_id']!==''&&!$imagemCameraId) $erros[]='Selecione uma imagem de câmera válida.';
            if($imagemCameraId) {$checkImagem=$pdo->prepare('SELECT 1 FROM imagens_cameras WHERE id=?');$checkImagem->execute([$imagemCameraId]);if(!$checkImagem->fetchColumn())$erros[]='A imagem de câmera selecionada não foi encontrada.';}
            if (!$erros) {
                $parametros = [$animalId, $campos['data_ocorrencia'], $campos['tipo'], $campos['descricao'], $campos['local'] !== '' ? $campos['local'] : null];
                $pdo->beginTransaction();
                if ($acao === 'editar') {
                    $stmt = $pdo->prepare('UPDATE ocorrencias SET animal_id=?, data_ocorrencia=?, tipo=?, descricao=?, local=? WHERE id=?');
                    $parametros[] = $id;
                } else $stmt = $pdo->prepare('INSERT INTO ocorrencias (animal_id,data_ocorrencia,tipo,descricao,local) VALUES (?,?,?,?,?)');
                $stmt->execute($parametros);
                $ocorrenciaId=$acao==='editar'?(int)$id:(int)$pdo->lastInsertId();
                if($imagemCameraId) {$linkImagem=$pdo->prepare('INSERT INTO ocorrencia_imagens_cameras(ocorrencia_id,imagem_id) VALUES (?,?) ON CONFLICT(ocorrencia_id) DO UPDATE SET imagem_id=excluded.imagem_id');$linkImagem->execute([$ocorrenciaId,$imagemCameraId]);}
                else {$unlinkImagem=$pdo->prepare('DELETE FROM ocorrencia_imagens_cameras WHERE ocorrencia_id=?');$unlinkImagem->execute([$ocorrenciaId]);}
                $pdo->commit();
                $_SESSION['ocorrencia_sucesso'] = $acao === 'criar' ? 'Ocorrência registrada.' : ($stmt->rowCount() ? 'Ocorrência atualizada.' : 'Ocorrência não encontrada.');
                header('Location: ' . $retorno, true, 303); exit;
            }
        } elseif ($acao === 'verificar' && !$erros) {
            $stmt = $pdo->prepare("UPDATE ocorrencias SET status='Verificada' WHERE id=? AND status='Pendente'"); $stmt->execute([$id]);
            $_SESSION['ocorrencia_sucesso'] = $stmt->rowCount() ? 'Ocorrência marcada como verificada.' : 'Ocorrência não encontrada ou já verificada.';
            header('Location: ' . $retorno, true, 303); exit;
        } elseif ($acao === 'excluir' && !$erros) {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('DELETE FROM ocorrencia_analises WHERE ocorrencia_id=?'); $stmt->execute([$id]);
            $stmt = $pdo->prepare('DELETE FROM ocorrencias WHERE id=?'); $stmt->execute([$id]);
            $excluida = $stmt->rowCount() > 0;
            $pdo->commit();
            $_SESSION['ocorrencia_sucesso'] = $excluida ? 'Ocorrência excluída. Fotos analisadas permanecem em Analisar foto com IA.' : 'Ocorrência não encontrada.';
            header('Location: ' . $retorno, true, 303); exit;
        }
    }
    $animais = $pdo->query('SELECT id, identificacao, nome FROM animais ORDER BY identificacao')->fetchAll();
    $imagensCamera=$pdo->query('SELECT i.id,i.criado_em,i.legenda,s.nome AS setor_nome,c.nome AS camera_nome,i.quantidade_bovinos FROM imagens_cameras i JOIN setores s ON s.id=i.setor_id LEFT JOIN cameras c ON c.id=i.camera_id ORDER BY i.id DESC LIMIT 100')->fetchAll();
    if (!$errosFiltros) {
        $condicoes = []; $parametros = [];
        if ($filtros['f_animal'] !== '') { $condicoes[] = 'o.animal_id = ?'; $parametros[] = (int)$filtros['f_animal']; }
        if ($filtros['f_inicio'] !== '') { $condicoes[] = 'o.data_ocorrencia >= ?'; $parametros[] = $filtros['f_inicio']; }
        if ($filtros['f_fim'] !== '') { $condicoes[] = 'o.data_ocorrencia <= ?'; $parametros[] = $filtros['f_fim']; }
        if ($filtros['f_status'] !== '') { $condicoes[] = 'o.status = ?'; $parametros[] = $filtros['f_status']; }
        $sql = 'SELECT o.*, a.identificacao, a.nome, oa.analise_id, oic.imagem_id AS imagem_camera_id, s.nome AS setor_camera_nome, c.nome AS camera_nome FROM ocorrencias o JOIN animais a ON a.id=o.animal_id LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id=o.id LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id=o.id LEFT JOIN imagens_cameras ic ON ic.id=oic.imagem_id LEFT JOIN setores s ON s.id=ic.setor_id LEFT JOIN cameras c ON c.id=ic.camera_id';
        if ($condicoes) $sql .= ' WHERE ' . implode(' AND ', $condicoes);
        $stmt = $pdo->prepare($sql . ' ORDER BY o.data_ocorrencia DESC, o.id DESC'); $stmt->execute($parametros); $ocorrencias = $stmt->fetchAll();
    }
} catch (PDOException $ex) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    error_log('AgroVigia ocorrências: ' . $ex->getMessage());
    $erros[] = (int)($ex->errorInfo[1] ?? 0) === 19 ? 'Não foi possível salvar. Confira se o animal ainda está cadastrado.' : 'Não foi possível acessar ou salvar as ocorrências.';
    if ($pdo && !$animais) { try { $animais = $pdo->query('SELECT id, identificacao, nome FROM animais ORDER BY identificacao')->fetchAll(); } catch (PDOException $ignorado) { error_log($ignorado->getMessage()); } }
}
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manejo | AgroVigia</title><link rel="stylesheet" href="/assets/css/style.css"></head><body>
<header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">A</span> AgroVigia</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">ACOMPANHAMENTO</p><h1>Manejo</h1><p class="introducao">Registre vacinações, tratamentos, pesagens e outras atividades do rebanho.</p>
<?php if ($sucesso): ?><div class="mensagem sucesso" role="status"><?=e($sucesso)?></div><?php endif; ?>
<?php if ($erros || $errosFiltros): ?><div class="mensagem erro" role="alert"><strong>Revise as informações:</strong><ul><?php foreach (array_merge($erros, $errosFiltros) as $erro): ?><li><?=e($erro)?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($confirmar): ?><section class="painel confirmacao"><h2>Confirmar exclusão</h2><p>Deseja excluir a ocorrência de <strong><?=e(($confirmar['nome'] ? $confirmar['nome'].' · ' : '').$confirmar['identificacao'])?></strong>, registrada em <?=e(dataBr($confirmar['data_ocorrencia']))?>? Esta ação não pode ser desfeita.</p><?php if ($confirmar['analise_id']): ?><p>A foto analisada continuará disponível em <strong>Analisar foto com IA</strong>, sem vínculo com esta ocorrência.</p><?php endif; ?><form method="post" action="<?=e($retorno)?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?=(int)$confirmar['id']?>"><button class="botao-excluir">Sim, excluir ocorrência</button> <a class="nav-link" href="<?=e($retorno)?>">Cancelar</a></form></section><?php endif; ?>
<div class="cadastro-grade"><section class="painel" id="form-ocorrencia"><h2><?=$edicaoId?'Editar ocorrência':'Nova ocorrência'?></h2><p class="ajuda">Preencha os dados da observação. O registro é feito manualmente.</p>
<?php if (!$animais): ?><p class="vazio">Cadastre um animal antes de registrar uma ocorrência. <a class="nav-link" href="/animais.php">Cadastrar animal</a></p><?php else: ?>
<form method="post" action="<?=e($retorno)?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="<?=$edicaoId?'editar':'criar'?>"><?php if ($edicaoId): ?><input type="hidden" name="id" value="<?=(int)$edicaoId?>"><?php endif; ?>
<label for="animal_id">Animal *</label><select id="animal_id" name="animal_id" required><option value="">Selecione</option><?php foreach ($animais as $animal): ?><option value="<?=(int)$animal['id']?>" <?=$campos['animal_id']===(string)$animal['id']?'selected':''?>><?=e(($animal['nome']?$animal['nome'].' · ':'').$animal['identificacao'])?></option><?php endforeach; ?></select>
<label for="data_ocorrencia">Data da observação *</label><input type="date" id="data_ocorrencia" name="data_ocorrencia" max="<?=e(date('Y-m-d'))?>" required value="<?=e($campos['data_ocorrencia'])?>"><label for="tipo">Tipo *</label><select id="tipo" name="tipo" required><option value="">Selecione</option><?php foreach ($tipos as $tipo): ?><option value="<?=e($tipo)?>" <?=$campos['tipo']===$tipo?'selected':''?>><?=e($tipo)?></option><?php endforeach; ?></select>
<label for="local">Local ou setor informado</label><input id="local" name="local" maxlength="100" value="<?=e($campos['local'])?>" placeholder="Ex.: bebedouro norte"><label for="imagem_camera_id">Imagem de câmera de origem (opcional)</label><select id="imagem_camera_id" name="imagem_camera_id"><option value="">Sem imagem de câmera associada</option><?php foreach($imagensCamera as $imagemCam):?><option value="<?=(int)$imagemCam['id']?>" <?=$campos['imagem_camera_id']===(string)$imagemCam['id']?'selected':''?>><?=e($imagemCam['setor_nome'].($imagemCam['camera_nome']?' · '.$imagemCam['camera_nome']:'').' · '.$imagemCam['criado_em'].($imagemCam['quantidade_bovinos']!==null?' · '.$imagemCam['quantidade_bovinos'].' possível(is) bovino(s)':''))?></option><?php endforeach;?></select><p class="ajuda">Quando selecionada, a ficha e os alertas também mostram o setor e a câmera de origem da imagem.</p><label for="descricao">Descrição *</label><textarea id="descricao" name="descricao" maxlength="1000" rows="4" required><?=e($campos['descricao'])?></textarea><button type="submit"><?=$edicaoId?'Salvar alterações':'Registrar ocorrência'?></button><?php if ($edicaoId): ?> <a class="nav-link" href="<?=e($retorno)?>">Cancelar edição</a><?php endif; ?></form><?php endif; ?></section>
<section class="painel" id="historico"><h2>Histórico</h2><form class="filtros-ocorrencias" method="get" action="/ocorrencias.php"><h3>Filtrar ocorrências</h3><div class="campos-grade"><div><label for="f_animal">Animal</label><select id="f_animal" name="f_animal"><option value="">Todos</option><?php foreach ($animais as $animal): ?><option value="<?=(int)$animal['id']?>" <?=$filtros['f_animal']===(string)$animal['id']?'selected':''?>><?=e(($animal['nome']?$animal['nome'].' · ':'').$animal['identificacao'])?></option><?php endforeach; ?></select></div><div><label for="f_status">Situação</label><select id="f_status" name="f_status"><option value="">Todas</option><?php foreach ($situacoes as $situacao): ?><option value="<?=e($situacao)?>" <?=$filtros['f_status']===$situacao?'selected':''?>><?=e($situacao)?></option><?php endforeach; ?></select></div><div><label for="f_inicio">Data inicial</label><input type="date" id="f_inicio" name="f_inicio" value="<?=e($filtros['f_inicio'])?>"></div><div><label for="f_fim">Data final</label><input type="date" id="f_fim" name="f_fim" value="<?=e($filtros['f_fim'])?>"></div></div><div class="filtro-acoes"><button type="submit">Aplicar filtros</button><a class="nav-link" href="/ocorrencias.php#historico">Limpar filtros</a></div></form>
<?php if ($errosFiltros): ?><p class="vazio">Corrija os filtros para visualizar os registros.</p><?php else: ?><p class="ajuda"><?=count($ocorrencias)?> ocorrência(s) encontrada(s)</p><?php if (!$ocorrencias): ?><p class="vazio">Nenhuma ocorrência encontrada para os filtros selecionados.</p><?php else: ?><?php foreach ($ocorrencias as $oc): ?><article class="animal"><h3><?=e(($oc['nome']?$oc['nome'].' · ':'').$oc['identificacao'])?> <span class="estado"><?=e($oc['status'])?></span></h3><p><?=e(dataBr($oc['data_ocorrencia']))?> · <?=e($oc['tipo'])?><?php if ($oc['local']): ?> · Local informado: <?=e($oc['local'])?><?php endif; ?></p><?php if($oc['imagem_camera_id']):?><p><strong>Origem da imagem:</strong> Setor <?=e($oc['setor_camera_nome']??'não informado')?><?php if($oc['camera_nome']):?> · Câmera <?=e($oc['camera_nome'])?><?php endif;?> · <a class="nav-link" href="/propriedade.php?imagem=<?=(int)$oc['imagem_camera_id']?>" target="_blank" rel="noopener">Ver imagem de câmera</a></p><?php endif;?><p class="observacao"><?=nl2br(e($oc['descricao']))?></p><?php if ($oc['analise_id']): ?><p><a class="nav-link" href="/analise.php?imagem=<?=(int)$oc['analise_id']?>" target="_blank" rel="noopener">Ver foto analisada</a> · criada após análise por IA, com identificação confirmada pelo usuário</p><?php endif; ?><div class="acoes-animal"><a class="nav-link" href="<?=e($retorno.$separador.'editar='.(int)$oc['id'].'#form-ocorrencia')?>">Editar<span class="sr-only"> ocorrência de <?=e($oc['identificacao'])?></span></a><a class="link-excluir" href="<?=e($retorno.$separador.'excluir='.(int)$oc['id'])?>">Excluir<span class="sr-only"> ocorrência de <?=e($oc['identificacao'])?></span></a></div><?php if ($oc['status']==='Pendente'): ?><form method="post" action="<?=e($retorno)?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="verificar"><input type="hidden" name="id" value="<?=(int)$oc['id']?>"><button class="botao-verificar" type="submit">Marcar como verificada</button></form><?php endif; ?></article><?php endforeach; ?><?php endif; ?><?php endif; ?></section></div></main>
<script defer src="/assets/js/app-shell.js"></script></body></html>
