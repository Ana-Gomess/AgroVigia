<?php
declare(strict_types=1); session_start(); require_once dirname(__DIR__).'/src/database.php';
function e(string $v): string {return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32)); $erro=null; $msg=$_SESSION['analise_msg']??null; unset($_SESSION['analise_msg']); $animais=[]; $analises=[]; $pdo=null;
try {$pdo=banco();} catch(PDOException $ex){error_log($ex->getMessage());$erro='Não foi possível abrir o banco.';}
if ($pdo && isset($_GET['imagem'])) {
 $id=filter_var($_GET['imagem'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $st=$pdo->prepare('SELECT arquivo FROM analises WHERE id=?');$st->execute([$id?:0]);$nome=$st->fetchColumn();
 if (!$nome || !preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $nome)) {http_response_code(404);exit;}
 $file=dirname(__DIR__).'/storage/imagens/'.$nome;
 if(!is_file($file)){http_response_code(404);exit;}
 header('Content-Type: '.(str_ends_with($nome,'.png')?'image/png':'image/jpeg'));header('X-Content-Type-Options: nosniff');readfile($file);exit;
}
if($pdo && $_SERVER['REQUEST_METHOD']==='POST') {
 $acao=isset($_POST['acao'])&&is_string($_POST['acao'])?$_POST['acao']:'';
 if(!isset($_POST['csrf'])||!is_string($_POST['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])) $erro='A sessão expirou. Atualize a página.';
 elseif($acao==='analisar') {
  $foto=$_FILES['foto']??null; $dir=dirname(__DIR__).'/storage/imagens';
  if(!$foto||!is_array($foto)||($foto['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) $erro='Escolha uma foto JPEG ou PNG de até 8 MB.';
  elseif(($foto['size']??0)<=0||$foto['size']>8*1024*1024) $erro='A foto deve ter até 8 MB.';
  else {
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($foto['tmp_name']);$img=@getimagesize($foto['tmp_name']);
   if(!in_array($mime,['image/jpeg','image/png'],true)||!$img||$img[0]*$img[1]>24000000) $erro='Envie uma imagem JPEG ou PNG válida, com até 24 megapixels.';
   elseif(!is_file(dirname(__DIR__).'/.venv/Scripts/python.exe')||!is_file(dirname(__DIR__).'/ai/models/yolo11n.pt')) $erro='A IA ainda não está preparada: instale a biblioteca e o modelo conforme o README.';
   elseif(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir)) $erro='Não foi possível preparar a pasta de imagens.';
   else {
    $nome=bin2hex(random_bytes(16)).($mime==='image/png'?'.png':'.jpg');$dest=$dir.'/'.$nome;
    if(!move_uploaded_file($foto['tmp_name'],$dest)) $erro='Não foi possível salvar a foto.';
    else {
     $process=proc_open([dirname(__DIR__).'/.venv/Scripts/python.exe',dirname(__DIR__).'/ai/detectar.py',$dest],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
     if(!is_resource($process)) $erro='Não foi possível iniciar a IA.';
     else {fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($process);$resultado=json_decode(trim($output),true);if($code!==0||!is_array($resultado)||!isset($resultado['quantidade'])||!is_int($resultado['quantidade'])||$resultado['quantidade']<0){error_log('VisãoPecuaria IA: '.$stderr.' '.$output);$erro='Não foi possível analisar a foto. Confira a instalação da IA no README.';} else {try{$st=$pdo->prepare('INSERT INTO analises(arquivo,quantidade) VALUES (?,?)');$st->execute([$nome,$resultado['quantidade']]);$_SESSION['analise_msg']='Análise concluída. Confira o resultado antes de criar uma ocorrência.';header('Location: /analise.php',true,303);exit;}catch(PDOException $ex){error_log($ex->getMessage());$erro='Não foi possível guardar a análise.';}}}
     if($erro && is_file($dest)) unlink($dest);
    }
   }
  }
 } elseif($acao==='registrar') {
  $analise=filter_var($_POST['analise_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$animal=filter_var($_POST['animal_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$descricao=isset($_POST['descricao'])&&is_string($_POST['descricao'])?trim($_POST['descricao']):'';
  if(!$analise||!$animal||$descricao===''||mb_strlen($descricao)>1000) $erro='Selecione o animal e informe uma descrição de até 1.000 caracteres.';
  else {try{$pdo->beginTransaction();$st=$pdo->prepare('INSERT INTO ocorrencias(animal_id,data_ocorrencia,tipo,descricao) VALUES (?, ?, ?, ?)');$st->execute([$animal,date('Y-m-d'),'Observação',$descricao]);$oid=$pdo->lastInsertId();$st=$pdo->prepare('INSERT INTO ocorrencia_analises(ocorrencia_id,analise_id) VALUES (?,?)');$st->execute([$oid,$analise]);$pdo->commit();$_SESSION['analise_msg']='Ocorrência criada com a foto analisada.';header('Location: /analise.php',true,303);exit;}catch(PDOException $ex){if($pdo->inTransaction())$pdo->rollBack();error_log($ex->getMessage());$erro='Não foi possível registrar. Verifique se o animal existe e se a análise já foi usada.';}}
 } else $erro='Ação inválida.';
}
if($pdo){try{$animais=$pdo->query('SELECT id,identificacao FROM animais ORDER BY identificacao')->fetchAll();$analises=$pdo->query('SELECT a.*,oa.ocorrencia_id FROM analises a LEFT JOIN ocorrencia_analises oa ON oa.analise_id=a.id ORDER BY a.id DESC LIMIT 30')->fetchAll();}catch(PDOException $ex){error_log($ex->getMessage());$erro='Não foi possível carregar as análises.';}}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Análise por IA | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"></head><body><header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuaria</a><a class="nav-link" href="/">Início</a></div></header><main class="container cadastro"><p class="sobretitulo">ANÁLISE DE IMAGENS</p><h1>Analisar foto com IA</h1><p class="introducao">Detecte possíveis bovinos em uma foto e registre uma observação após conferir o resultado.</p><div class="aviso">A contagem é experimental e se refere somente à foto. A IA não identifica qual animal aparece nem detecta ferimentos ou diagnostica doenças.</div><?php if($msg):?><div class="mensagem sucesso" role="status"><?=e($msg)?></div><?php endif;?><?php if($erro):?><div class="mensagem erro" role="alert"><?=e($erro)?></div><?php endif;?>
<div class="cadastro-grade"><section class="painel"><h2>Enviar foto</h2><p class="ajuda">Imagem JPEG ou PNG de até 8 MB. A análise é realizada neste computador.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="analisar"><label for="foto">Foto *</label><input type="file" id="foto" name="foto" accept="image/jpeg,image/png" capture="environment" required><button>Analisar foto</button></form></section><section class="painel"><h2>Análises recentes</h2><p class="ajuda">Revise a imagem e selecione o animal manualmente.</p><?php if(!$analises):?><p class="vazio">Nenhuma foto analisada ainda.</p><?php endif;?><?php foreach($analises as $a):?><article class="animal"><img class="foto-analise" src="/analise.php?imagem=<?=(int)$a['id']?>" alt="Foto enviada para análise"><h3>Possíveis bovinos detectados: <?=(int)$a['quantidade']?></h3><p>Registro: <?=e($a['criado_em'])?> (UTC)</p><?php if($a['ocorrencia_id']):?><p>Ocorrência registrada. <a class="nav-link" href="/ocorrencias.php">Ver histórico</a></p><?php elseif(!$animais):?><p>Cadastre um animal para associar a ocorrência.</p><?php else:?><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="registrar"><input type="hidden" name="analise_id" value="<?=(int)$a['id']?>"><label for="animal-<?=(int)$a['id']?>">Animal confirmado pelo usuário *</label><select id="animal-<?=(int)$a['id']?>" name="animal_id" required><option value="">Selecione</option><?php foreach($animais as $a2):?><option value="<?=(int)$a2['id']?>"><?=e($a2['identificacao'])?></option><?php endforeach;?></select><label for="desc-<?=(int)$a['id']?>">Observação *</label><textarea id="desc-<?=(int)$a['id']?>" name="descricao" maxlength="1000" rows="2" required></textarea><button type="submit">Criar ocorrência</button></form><?php endif;?></article><?php endforeach;?></section></div></main><script defer src="/assets/js/app-shell.js"></script></body></html>
