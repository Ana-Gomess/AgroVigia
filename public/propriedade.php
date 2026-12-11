<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';
require_once dirname(__DIR__) . '/src/ai_runtime.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function campo(string $nome): string { return isset($_POST[$nome]) && is_string($_POST[$nome]) ? trim($_POST[$nome]) : ''; }
function idValido(mixed $valor): int|false { return filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]); }
function analisarImagemCamera(string $arquivo): int {
    $raiz=dirname(__DIR__);$python=pythonExecutavel();$script=scriptDeteccao();$modelo=modeloDeteccao();
    if(!is_file($python)||!is_file($script)||!is_file($modelo)) throw new RuntimeException('IA não preparada neste computador.');
    $processo=proc_open([$python,$script,$arquivo],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$raiz);
    if(!is_resource($processo)) throw new RuntimeException('Não foi possível iniciar a IA.');
    fclose($pipes[0]);$saida=stream_get_contents($pipes[1]);fclose($pipes[1]);$erroSaida=stream_get_contents($pipes[2]);fclose($pipes[2]);$codigo=proc_close($processo);
    $resultado=json_decode(trim($saida),true);
    if($codigo!==0||!is_array($resultado)||!isset($resultado['quantidade'])||!is_int($resultado['quantidade'])||$resultado['quantidade']<0) {
        error_log('VisãoPecuaria análise de imagem de câmera: '.$erroSaida.' '.$saida);
        throw new RuntimeException(is_array($resultado)&&isset($resultado['erro'])?(string)$resultado['erro']:'Falha ao analisar imagem.');
    }
    return $resultado['quantidade'];
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$erros = [];
$mensagem = $_SESSION['propriedade_sucesso'] ?? null;
unset($_SESSION['propriedade_sucesso']);
$fazenda = ['nome'=>'', 'municipio'=>'', 'estado'=>'', 'observacoes'=>''];
$setor = ['nome'=>'', 'descricao'=>''];
$camera = ['nome'=>'', 'setor_id'=>'', 'localizacao'=>'', 'latitude'=>'', 'longitude'=>'', 'observacoes'=>''];
$setorId = $cameraId = null;
$detalheImagem = null;
$setores = $cameras = $imagens = [];
$pdo = null;
try {
    $pdo = banco();
    if (isset($_GET['imagem'])) {
        $imagemId=idValido($_GET['imagem']);
        $st=$pdo->prepare('SELECT arquivo FROM imagens_cameras WHERE id=?');$st->execute([$imagemId?:0]);$nomeArquivo=$st->fetchColumn();
        if(!$nomeArquivo||!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$nomeArquivo)){http_response_code(404);exit;}
        $caminho=dirname(__DIR__).'/storage/cameras/'.$nomeArquivo;
        if(!is_file($caminho)){http_response_code(404);exit;}
        header('Content-Type: '.(str_ends_with($nomeArquivo,'.png')?'image/png':'image/jpeg'));header('X-Content-Type-Options: nosniff');readfile($caminho);exit;
    }
    $registro = $pdo->query('SELECT nome, municipio, estado, observacoes FROM propriedade WHERE id = 1')->fetch();
    if ($registro) foreach ($fazenda as $chave => $_) $fazenda[$chave] = (string) ($registro[$chave] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = campo('acao');
        $id = idValido($_POST['id'] ?? null);
        if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) $erros[] = 'A sessão expirou. Atualize a página e tente novamente.';
        if (!in_array($acao, ['fazenda', 'setor', 'camera', 'imagem_setor', 'analisar_imagem', 'excluir_imagem', 'excluir_setor', 'excluir_camera'], true)) $erros[] = 'Ação inválida.';
        if (in_array($acao, ['excluir_setor', 'excluir_camera', 'excluir_imagem'], true) && $id === false) $erros[] = 'Registro inválido.';
        if ($acao === 'fazenda') {
            foreach ($fazenda as $chave => $_) $fazenda[$chave] = campo($chave);
            if ($fazenda['nome'] === '' || mb_strlen($fazenda['nome']) > 100) $erros[] = 'Informe o nome da fazenda com até 100 caracteres.';
            if (mb_strlen($fazenda['municipio']) > 100 || mb_strlen($fazenda['estado']) > 50 || mb_strlen($fazenda['observacoes']) > 1000) $erros[] = 'Revise os limites dos campos da fazenda.';
            if (!$erros) {
                $st = $pdo->prepare('INSERT INTO propriedade (id,nome,municipio,estado,observacoes) VALUES (1,?,?,?,?) ON CONFLICT(id) DO UPDATE SET nome=excluded.nome,municipio=excluded.municipio,estado=excluded.estado,observacoes=excluded.observacoes');
                $st->execute(array_values($fazenda));
            }
        } elseif ($acao === 'setor') {
            foreach ($setor as $chave => $_) $setor[$chave] = campo($chave);
            $setorId = $id ?: null;
            if (campo('id') !== '' && !$id) $erros[] = 'Setor inválido.';
            if ($setor['nome'] === '' || mb_strlen($setor['nome']) > 100) $erros[] = 'Informe o nome do setor com até 100 caracteres.';
            if (mb_strlen($setor['descricao']) > 500) $erros[] = 'A descrição do setor deve ter até 500 caracteres.';
            if (!$erros) {
                $st = $pdo->prepare($setorId ? 'UPDATE setores SET nome=?, descricao=? WHERE id=?' : 'INSERT INTO setores (nome,descricao) VALUES (?,?)');
                $parametros = array_values($setor); if ($setorId) $parametros[] = $setorId;
                $st->execute($parametros);
                if ($setorId && !$st->rowCount()) $erros[] = 'Setor não encontrado.';
            }
        } elseif ($acao === 'camera') {
            foreach ($camera as $chave => $_) $camera[$chave] = campo($chave);
            $cameraId = $id ?: null;
            if (campo('id') !== '' && !$id) $erros[] = 'Câmera inválida.';
            $setorSelecionado = idValido($camera['setor_id']);
            if (!$setorSelecionado) $erros[] = 'Selecione um setor válido para a câmera.';
            if ($camera['nome'] === '' || mb_strlen($camera['nome']) > 100) $erros[] = 'Informe o nome da câmera com até 100 caracteres.';
            if ($camera['localizacao'] === '' || mb_strlen($camera['localizacao']) > 200) $erros[] = 'Informe a localização da câmera com até 200 caracteres.';
            if (mb_strlen($camera['observacoes']) > 500) $erros[] = 'As observações da câmera devem ter até 500 caracteres.';
            if (!$erros) {
                $st = $pdo->prepare($cameraId ? 'UPDATE cameras SET nome=?, setor_id=?, localizacao=?, observacoes=? WHERE id=?' : 'INSERT INTO cameras (nome,setor_id,localizacao,observacoes) VALUES (?,?,?,?)');
                $parametros = [$camera['nome'], $setorSelecionado, $camera['localizacao'], $camera['observacoes']];
                if ($cameraId) $parametros[] = $cameraId;
                $st->execute($parametros);
                if ($cameraId && !$st->rowCount()) $erros[] = 'Câmera não encontrada.';
            }
        } elseif ($acao === 'imagem_setor') {
            $setorImagem=idValido($_POST['setor_id']??null);$cameraImagem=campo('camera_id');$legenda=campo('legenda');
            $cameraImagemId=$cameraImagem===''?null:idValido($cameraImagem);
            if(!$setorImagem) $erros[]='Selecione um setor válido para a imagem.';
            if($cameraImagem!==''&&!$cameraImagemId) $erros[]='Selecione uma câmera válida ou deixe o campo sem seleção.';
            if(mb_strlen($legenda)>200) $erros[]='A legenda deve ter até 200 caracteres.';
            $foto=$_FILES['imagem']??null;
            if(!$foto||!is_array($foto)||($foto['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($foto['size']??0)<=0||$foto['size']>8*1024*1024) $erros[]='Envie uma imagem JPEG ou PNG de até 8 MB.';
            if(!$erros&&$cameraImagemId) {$st=$pdo->prepare('SELECT 1 FROM cameras WHERE id=? AND setor_id=?');$st->execute([$cameraImagemId,$setorImagem]);if(!$st->fetchColumn())$erros[]='A câmera selecionada não pertence ao setor escolhido.';}
            if(!$erros) {
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($foto['tmp_name']);$info=@getimagesize($foto['tmp_name']);
                if(!in_array($mime,['image/jpeg','image/png'],true)||!$info||$info[0]*$info[1]>24000000) $erros[]='A imagem deve ser JPEG ou PNG válida com até 24 megapixels.';
                else {
                    $pasta=dirname(__DIR__).'/storage/cameras';
                    if(!is_dir($pasta)&&!mkdir($pasta,0770,true)&&!is_dir($pasta)) $erros[]='Não foi possível preparar o armazenamento de imagens.';
                    else {
                        $nomeArquivo=bin2hex(random_bytes(16)).($mime==='image/png'?'.png':'.jpg');$destino=$pasta.'/'.$nomeArquivo;
                        if(!move_uploaded_file($foto['tmp_name'],$destino)) $erros[]='Não foi possível armazenar a imagem.';
                        else try {
                            $quantidadeBovinos=null;$erroAnalise=null;
                            try {$quantidadeBovinos=analisarImagemCamera($destino);} catch(Throwable $falhaIa) {$erroAnalise=mb_substr($falhaIa->getMessage(),0,500);}
                            $pdo->beginTransaction();
                            $st=$pdo->prepare('INSERT INTO imagens_cameras(setor_id,camera_id,arquivo,legenda,quantidade_bovinos,erro_analise,analisado_em) VALUES (?,?,?,?,?,?,?)');
                            $st->execute([$setorImagem,$cameraImagemId,$nomeArquivo,$legenda?:null,$quantidadeBovinos,$erroAnalise,$quantidadeBovinos===null?null:gmdate('Y-m-d H:i:s')]);$imagemId=(int)$pdo->lastInsertId();
                            if($quantidadeBovinos>0) {$st=$pdo->prepare('INSERT INTO alertas_camera(imagem_id) VALUES (?)');$st->execute([$imagemId]);}
                            $pdo->commit();
                            $detalheImagem=$erroAnalise?'Imagem importada, mas a análise automática falhou. Você pode tentar novamente.':($quantidadeBovinos>0?'Imagem analisada; foi criado um alerta de presença para conferência.':'Imagem analisada; nenhum bovino foi detectado e não foi criado alerta.');
                        } catch(PDOException $ex) {if($pdo->inTransaction())$pdo->rollBack();@unlink($destino);throw $ex;}
                    }
                }
            }
        } elseif ($acao === 'analisar_imagem' && !$erros) {
            $st=$pdo->prepare('SELECT arquivo FROM imagens_cameras WHERE id=?');$st->execute([$id]);$nomeArquivo=$st->fetchColumn();
            if(!$nomeArquivo||!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$nomeArquivo)) $erros[]='Imagem não encontrada.';
            else {
                $destino=dirname(__DIR__).'/storage/cameras/'.$nomeArquivo;
                try {
                    $quantidadeBovinos=analisarImagemCamera($destino);$pdo->beginTransaction();
                    $st=$pdo->prepare('UPDATE imagens_cameras SET quantidade_bovinos=?,erro_analise=NULL,analisado_em=? WHERE id=?');$st->execute([$quantidadeBovinos,gmdate('Y-m-d H:i:s'),$id]);
                    if($quantidadeBovinos>0) {$st=$pdo->prepare('INSERT OR IGNORE INTO alertas_camera(imagem_id) VALUES (?)');$st->execute([$id]);}
                    else {$st=$pdo->prepare('DELETE FROM alertas_camera WHERE imagem_id=?');$st->execute([$id]);}
                    $pdo->commit();$detalheImagem=$quantidadeBovinos>0?'Análise concluída e alerta de presença criado para conferência.':'Análise concluída: nenhum bovino detectado; alerta removido se existia.';
                } catch(Throwable $falhaIa) {
                    if($pdo->inTransaction())$pdo->rollBack();
                    $st=$pdo->prepare('UPDATE imagens_cameras SET erro_analise=? WHERE id=?');$st->execute([mb_substr($falhaIa->getMessage(),0,500),$id]);
                    $detalheImagem='A análise automática falhou. Verifique a instalação da IA e tente novamente.';
                }
            }
        } elseif ($acao === 'excluir_imagem' && !$erros) {
            $st=$pdo->prepare('SELECT arquivo FROM imagens_cameras WHERE id=?');$st->execute([$id]);$nomeArquivo=$st->fetchColumn();
            if(!$nomeArquivo||!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$nomeArquivo)) $erros[]='Imagem não encontrada.';
            else {$st=$pdo->prepare('DELETE FROM imagens_cameras WHERE id=?');$st->execute([$id]);if($st->rowCount()!==1)$erros[]='Não foi possível remover a imagem.';else {$destino=dirname(__DIR__).'/storage/cameras/'.$nomeArquivo;if(is_file($destino)&&!unlink($destino))error_log('VisãoPecuaria: não foi possível apagar a imagem de câmera '.$nomeArquivo);}}
        } elseif (!$erros && in_array($acao, ['excluir_setor','excluir_camera'], true)) {
            $tabela = $acao === 'excluir_setor' ? 'setores' : 'cameras';
            $st = $pdo->prepare("DELETE FROM $tabela WHERE id = ?"); $st->execute([$id]);
            if (!$st->rowCount()) $erros[] = 'Registro não encontrado.';
        }
        if (!$erros) {
            $_SESSION['propriedade_sucesso'] = match ($acao) {
                'fazenda' => 'Dados da fazenda salvos.', 'setor' => 'Setor salvo.', 'camera' => 'Câmera salva.',
                'imagem_setor' => 'Imagem associada ao setor salva.', 'excluir_imagem' => 'Imagem removida.',
                'analisar_imagem' => 'Análise da imagem concluída.',
                'excluir_setor' => 'Setor excluído.', 'excluir_camera' => 'Câmera excluída.',
            };
            if($detalheImagem!==null) $_SESSION['propriedade_sucesso']=$detalheImagem;
            header('Location: /propriedade.php', true, 303); exit;
        }
    }
    $setores = $pdo->query('SELECT * FROM setores ORDER BY nome')->fetchAll();
    $cameras = $pdo->query('SELECT cameras.*, setores.nome AS setor_nome FROM cameras JOIN setores ON setores.id=cameras.setor_id ORDER BY setores.nome, cameras.nome')->fetchAll();
    $imagens = $pdo->query('SELECT i.id,i.setor_id,i.camera_id,i.legenda,i.criado_em,i.quantidade_bovinos,i.erro_analise,i.analisado_em,s.nome AS setor_nome,c.nome AS camera_nome FROM imagens_cameras i JOIN setores s ON s.id=i.setor_id LEFT JOIN cameras c ON c.id=i.camera_id ORDER BY i.id DESC LIMIT 40')->fetchAll();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        foreach (['editar_setor' => 'setores', 'editar_camera' => 'cameras'] as $param => $tabela) {
            if (!isset($_GET[$param])) continue;
            $id = idValido($_GET[$param]);
            $st = $pdo->prepare("SELECT * FROM $tabela WHERE id = ?"); $st->execute([$id ?: 0]); $item = $st->fetch();
            if (!$item) { $erros[] = 'Registro para edição não encontrado.'; continue; }
            if ($tabela === 'setores') { $setorId = $id; foreach ($setor as $chave => $_) $setor[$chave] = (string) ($item[$chave] ?? ''); }
            else { $cameraId = $id; foreach ($camera as $chave => $_) $camera[$chave] = (string) ($item[$chave] ?? ''); }
        }
    }
} catch (PDOException $ex) {
    error_log('VisãoPecuaria propriedade: ' . $ex->getMessage());
    if ((int)($ex->errorInfo[1] ?? 0) === 19) $erros[] = 'Não foi possível salvar ou excluir. Verifique nomes duplicados e se o setor possui câmeras ou imagens vinculadas.';
    else $erros[] = 'Não foi possível acessar os dados. Tente novamente.';
    if ($pdo) {
        try { $setores = $pdo->query('SELECT * FROM setores ORDER BY nome')->fetchAll(); $cameras = $pdo->query('SELECT cameras.*, setores.nome AS setor_nome FROM cameras JOIN setores ON setores.id=cameras.setor_id ORDER BY setores.nome, cameras.nome')->fetchAll(); } catch (PDOException $ignorado) { error_log($ignorado->getMessage()); }
    }
}
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propriedade e câmeras | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"></head>
<body><header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuaria</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro">
<p class="sobretitulo">PROPRIEDADE</p><h1>Propriedade e câmeras</h1>
<p class="introducao">Cadastre a fazenda, seus setores e onde cada câmera está instalada.</p>

<?php if ($mensagem): ?><div class="mensagem sucesso" role="status"><?=e($mensagem)?></div><?php endif; ?>
<?php if ($erros): ?><div class="mensagem erro" role="alert"><strong>Revise as informações:</strong><ul><?php foreach ($erros as $erro): ?><li><?=e($erro)?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="painel propriedade-secao" id="fazenda"><h2>Dados da fazenda</h2><p class="ajuda">Cadastre uma propriedade. Você pode atualizar os dados quando precisar.</p>
<form method="post" action="/propriedade.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="fazenda">
<div class="campos-grade"><div><label for="fazenda-nome">Nome da fazenda *</label><input id="fazenda-nome" name="nome" maxlength="100" required value="<?=e($fazenda['nome'])?>"></div><div><label for="municipio">Município</label><input id="municipio" name="municipio" maxlength="100" value="<?=e($fazenda['municipio'])?>"></div><div><label for="estado">Estado</label><input id="estado" name="estado" maxlength="50" value="<?=e($fazenda['estado'])?>" placeholder="Ex.: Pará"></div></div>
<label for="fazenda-obs">Observações</label><textarea id="fazenda-obs" name="observacoes" maxlength="1000" rows="2"><?=e($fazenda['observacoes'])?></textarea><button <?=!$pdo?'disabled':''?>>Salvar fazenda</button></form></section>
<div class="cadastro-grade propriedade-secao"><section class="painel" id="setores"><h2><?=$setorId?'Editar setor':'Novo setor'?></h2><p class="ajuda">Exemplos: pasto norte, curral ou área do bebedouro.</p>
<form method="post" action="/propriedade.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="setor"><?php if ($setorId): ?><input type="hidden" name="id" value="<?=$setorId?>"><?php endif; ?>
<label for="setor-nome">Nome do setor *</label><input id="setor-nome" name="nome" maxlength="100" required value="<?=e($setor['nome'])?>"><label for="setor-descricao">Descrição</label><textarea id="setor-descricao" name="descricao" maxlength="500" rows="2"><?=e($setor['descricao'])?></textarea><button <?=!$pdo?'disabled':''?>><?=$setorId?'Salvar alterações':'Cadastrar setor'?></button><?php if ($setorId): ?> <a class="nav-link" href="/propriedade.php#setores">Cancelar</a><?php endif; ?></form>
<h3 class="lista-titulo">Setores cadastrados</h3><?php if (!$setores): ?><p class="vazio">Nenhum setor cadastrado.</p><?php endif; ?>
<?php foreach ($setores as $s): ?><article class="animal"><h3><?=e($s['nome'])?></h3><?php if ($s['descricao']): ?><p><?=nl2br(e($s['descricao']))?></p><?php endif; ?><div class="acoes-animal"><a class="nav-link" href="/propriedade.php?editar_setor=<?=(int)$s['id']?>#setores">Editar</a><form method="post" action="/propriedade.php" onsubmit="return confirm('Excluir este setor?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="excluir_setor"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><button class="link-excluir botao-texto">Excluir</button></form></div></article><?php endforeach; ?></section>
<section class="painel" id="cameras"><h2><?=$cameraId?'Editar câmera':'Nova câmera'?></h2><p class="ajuda">Cadastre a identificação e o local da câmera para organizar a demonstração.</p>
<?php if (!$setores): ?><p class="vazio">Cadastre um setor antes de adicionar uma câmera.</p><?php else: ?>
<form method="post" action="/propriedade.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="camera"><?php if ($cameraId): ?><input type="hidden" name="id" value="<?=$cameraId?>"><?php endif; ?>
<label for="camera-nome">Nome da câmera *</label><input id="camera-nome" name="nome" maxlength="100" required value="<?=e($camera['nome'])?>" placeholder="Ex.: Câmera do bebedouro"><label for="camera-setor">Setor *</label><select id="camera-setor" name="setor_id" required><option value="">Selecione um setor</option><?php foreach ($setores as $s): ?><option value="<?=(int)$s['id']?>" <?=$camera['setor_id']===(string)$s['id']?'selected':''?>><?=e($s['nome'])?></option><?php endforeach; ?></select>
<label for="camera-local">Localização *</label><input id="camera-local" name="localizacao" maxlength="200" required value="<?=e($camera['localizacao'])?>" placeholder="Ex.: ao lado do bebedouro principal"><label for="camera-obs">Observações</label><textarea id="camera-obs" name="observacoes" maxlength="500" rows="2"><?=e($camera['observacoes'])?></textarea><button <?=!$pdo?'disabled':''?>><?=$cameraId?'Salvar alterações':'Cadastrar câmera'?></button><?php if ($cameraId): ?> <a class="nav-link" href="/propriedade.php#cameras">Cancelar</a><?php endif; ?></form><?php endif; ?>
<h3 class="lista-titulo">Câmeras cadastradas</h3><?php if (!$cameras): ?><p class="vazio">Nenhuma câmera cadastrada.</p><?php endif; ?>
<?php foreach ($cameras as $c): ?><article class="animal"><h3><?=e($c['nome'])?></h3><p><strong>Setor:</strong> <?=e($c['setor_nome'])?> · <strong>Local:</strong> <?=e($c['localizacao'])?></p><?php if ($c['observacoes']): ?><p><?=nl2br(e($c['observacoes']))?></p><?php endif; ?><div class="acoes-animal"><a class="nav-link" href="/propriedade.php?editar_camera=<?=(int)$c['id']?>#cameras">Editar</a><form method="post" action="/propriedade.php" onsubmit="return confirm('Excluir esta câmera?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="excluir_camera"><input type="hidden" name="id" value="<?=(int)$c['id']?>"><button class="link-excluir botao-texto">Excluir</button></form></div></article><?php endforeach; ?></section></div>
<section class="painel propriedade-secao" id="webcam" aria-labelledby="webcam-titulo">
<h2 id="webcam-titulo">Prévia da câmera</h2>
<p class="ajuda">Escolha uma webcam para mostrar a imagem ao vivo na apresentação. Esta prévia não grava nem envia imagens para a IA.</p>
<div class="webcam-layout">
<div class="webcam-preview"><video id="webcam-video" autoplay muted playsinline aria-label="Imagem ao vivo da câmera selecionada"></video><p id="webcam-placeholder">Câmera desligada</p></div>
<div class="webcam-controls"><label for="webcam-select">Câmera</label><select id="webcam-select" disabled><option value="">Clique em Ativar câmera</option></select><div class="webcam-actions"><button type="button" id="webcam-start">Ativar câmera</button><button type="button" id="webcam-stop" class="botao-secundario" disabled>Desligar</button></div><p id="webcam-status" class="ajuda" role="status" aria-live="polite">A câmera só será acessada após sua permissão.</p></div>
</div></section>
<section class="painel propriedade-secao" id="video-camera"><h2>Testar com vídeo gravado</h2><p class="ajuda">Importe um vídeo curto do pasto para a demonstração. O protótipo analisa quadros e conta possíveis bovinos; a saúde térmica pode ser mostrada apenas com exemplos sintéticos.</p><a class="botao-link" href="/camera_simulada.php">Importar e analisar vídeo</a></section>
<section class="painel propriedade-secao" id="imagens-setor"><h2>Importar imagem de câmera</h2><p class="ajuda">Envie uma foto JPEG ou PNG de até 8 MB. A imagem será guardada neste computador e vinculada ao setor escolhido. A associação a uma câmera específica é opcional.</p>
<?php if(!$setores):?><p class="vazio">Cadastre um setor antes de importar imagens.</p><?php else:?><form method="post" action="/propriedade.php" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="imagem_setor"><div class="campos-grade"><div><label for="imagem-setor">Setor *</label><select id="imagem-setor" name="setor_id" required><option value="">Selecione um setor</option><?php foreach($setores as $s):?><option value="<?=(int)$s['id']?>"><?=e($s['nome'])?></option><?php endforeach;?></select></div><div><label for="imagem-camera">Câmera (opcional)</label><select id="imagem-camera" name="camera_id"><option value="">Sem câmera específica</option><?php foreach($cameras as $c):?><option value="<?=(int)$c['id']?>"><?=e($c['setor_nome'].' · '.$c['nome'])?></option><?php endforeach;?></select></div></div><label for="imagem-arquivo">Imagem *</label><input type="file" id="imagem-arquivo" name="imagem" accept="image/jpeg,image/png" capture="environment" required><label for="imagem-legenda">Legenda ou observação</label><input id="imagem-legenda" name="legenda" maxlength="200" placeholder="Ex.: bebedouro às 8h, lote do pasto norte"><button type="submit" <?=!$pdo?'disabled':''?>>Importar imagem</button></form><?php endif;?></section>
<section class="painel propriedade-secao" aria-labelledby="imagens-titulo"><h2 id="imagens-titulo">Imagens importadas</h2><p class="ajuda">Cada foto é analisada automaticamente ao importar. As imagens mais recentes aparecem com o resultado e seus alertas de conferência; isso não é transmissão ao vivo.</p><?php if(!$imagens):?><p class="vazio">Nenhuma imagem de câmera foi importada.</p><?php else:?><div class="refs-grid imagens-setor-grid"><?php foreach($imagens as $imagem):?><article><a href="/propriedade.php?imagem=<?=(int)$imagem['id']?>" target="_blank" rel="noopener"><img class="foto-analise" src="/propriedade.php?imagem=<?=(int)$imagem['id']?>" alt="Imagem do setor <?=e($imagem['setor_nome'])?>"></a><strong><?=e($imagem['setor_nome'])?></strong><p class="ajuda"><?=$imagem['camera_nome']?'Câmera: '.e($imagem['camera_nome']):'Sem câmera específica'?></p><?php if($imagem['legenda']):?><p><?=e($imagem['legenda'])?></p><?php endif;?><?php if($imagem['quantidade_bovinos']!==null):?><p><strong>Resultado:</strong> <?= (int)$imagem['quantidade_bovinos']?> possível(is) bovino(s)</p><?php else:?><p class="ajuda">Análise automática pendente ou indisponível.</p><?php endif;?><p class="ajuda">Importada em <?=e($imagem['criado_em'])?> (UTC)</p><?php if($imagem['quantidade_bovinos']===null):?><form method="post" action="/propriedade.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="analisar_imagem"><input type="hidden" name="id" value="<?=(int)$imagem['id']?>"><button type="submit" class="botao-secundario">Tentar análise novamente</button></form><?php endif;?><form method="post" action="/propriedade.php" onsubmit="return confirm('Remover esta imagem importada? Os alertas dela também serão removidos.');"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="excluir_imagem"><input type="hidden" name="id" value="<?=(int)$imagem['id']?>"><button type="submit" class="botao-perigo">Remover imagem</button></form></article><?php endforeach;?></div><?php endif;?></section>
</main><script defer src="/assets/js/webcam-preview.js"></script><script defer src="/assets/js/app-shell.js"></script></body></html>
