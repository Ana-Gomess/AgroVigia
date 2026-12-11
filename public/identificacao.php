<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__).'/src/database.php';
function e(string $v): string {return htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$erro=null; $mensagem=$_SESSION['ident_msg']??null; unset($_SESSION['ident_msg']);
$resultado=$_SESSION['ident_resultado']??null; unset($_SESSION['ident_resultado']);
$animalInicial = $_SERVER['REQUEST_METHOD'] === 'GET' ? filter_var($_GET['animal'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
$pdo=null; $animais=[]; $refs=[];
try {$pdo=banco();} catch(PDOException $ex) {error_log($ex->getMessage());$erro='Não foi possível abrir o banco.';}
if ($pdo && isset($_GET['foto'])) {
    $id=filter_var($_GET['foto'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $st=$pdo->prepare('SELECT arquivo FROM fotos_referencia WHERE id=?');$st->execute([$id?:0]);$nome=$st->fetchColumn();
    if(!$nome||!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$nome)){http_response_code(404);exit;}
    $path=dirname(__DIR__).'/storage/referencias/'.$nome;
    if(!is_file($path)){http_response_code(404);exit;}
    header('Content-Type: '.(str_ends_with($nome,'.png')?'image/png':'image/jpeg'));header('X-Content-Type-Options: nosniff');readfile($path);exit;
}
if ($pdo && $_SERVER['REQUEST_METHOD']==='POST') {
    $acao=isset($_POST['acao'])&&is_string($_POST['acao'])?$_POST['acao']:'';
    if (!isset($_POST['csrf'])||!is_string($_POST['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])) $erro='Sessão expirada. Atualize a página.';
    elseif ($acao==='atualizar_referencia') {
        $refRaw=isset($_POST['referencia_id'])&&is_string($_POST['referencia_id'])?$_POST['referencia_id']:'';
        $animalRaw=isset($_POST['animal_id'])&&is_string($_POST['animal_id'])?$_POST['animal_id']:'';
        $refId=filter_var($refRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $animalId=filter_var($animalRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$refId||!$animalId) $erro='Selecione uma foto e um animal válidos.';
        else try {
            $st=$pdo->prepare('UPDATE fotos_referencia SET animal_id=? WHERE id=?');$st->execute([$animalId,$refId]);
            if($st->rowCount()===0) {
                $check=$pdo->prepare('SELECT 1 FROM fotos_referencia WHERE id=? AND animal_id=?');$check->execute([$refId,$animalId]);
                if(!$check->fetchColumn()) $erro='Foto de referência ou animal não encontrado.';
            }
            if(!$erro) {$_SESSION['ident_msg']='Animal associado à foto atualizado.';header('Location: /identificacao.php',true,303);exit;}
        } catch(PDOException $ex) {error_log($ex->getMessage());$erro='Não foi possível atualizar o animal associado à foto.';}
    }
    elseif ($acao==='excluir_referencia') {
        $refRaw=isset($_POST['referencia_id'])&&is_string($_POST['referencia_id'])?$_POST['referencia_id']:'';
        $refId=filter_var($refRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$refId) $erro='Foto de referência inválida.';
        else try {
            $st=$pdo->prepare('SELECT arquivo FROM fotos_referencia WHERE id=?');$st->execute([$refId]);$nome=$st->fetchColumn();
            if(!$nome||!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$nome)) $erro='Foto de referência não encontrada.';
            else {
                $st=$pdo->prepare('DELETE FROM fotos_referencia WHERE id=?');$st->execute([$refId]);
                if($st->rowCount()!==1) $erro='Não foi possível excluir a foto de referência.';
                else {
                    $path=dirname(__DIR__).'/storage/referencias/'.$nome;
                    if(is_file($path)&&!unlink($path)) error_log('VisãoPecuaria: não foi possível remover arquivo de referência '.$nome);
                    $_SESSION['ident_msg']='Foto de referência removida.';header('Location: /identificacao.php',true,303);exit;
                }
            }
        } catch(PDOException $ex) {error_log($ex->getMessage());$erro='Não foi possível excluir a foto de referência.';}
    }
    elseif (!in_array($acao,['referencia','comparar'],true)) $erro='Ação inválida.';
    else {
        $foto=$_FILES['foto']??null;
        if (!$foto||!is_array($foto)||($foto['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($foto['size']??0)<=0||$foto['size']>8*1024*1024) $erro='Envie uma imagem JPEG ou PNG de até 8 MB.';
        else {
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($foto['tmp_name']);$info=@getimagesize($foto['tmp_name']);
            if(!in_array($mime,['image/jpeg','image/png'],true)||!$info||$info[0]*$info[1]>24000000) $erro='Envie uma imagem JPEG ou PNG válida com até 24 megapixels.';
            elseif(!is_file(dirname(__DIR__).'/.venv/Scripts/python.exe')||!is_file(dirname(__DIR__).'/ai/models/yolo11n.pt')) $erro='Configure a IA conforme o README.';
            else {
                $dir=dirname(__DIR__).'/storage/referencias';
                if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir)) $erro='Não foi possível preparar o armazenamento.';
                else {
                    $nome=bin2hex(random_bytes(16)).($mime==='image/png'?'.png':'.jpg');$arquivo=$dir.'/'.$nome;
                    if(!move_uploaded_file($foto['tmp_name'],$arquivo)) $erro='Não foi possível carregar a foto.';
                    else {
                        $log=tempnam(dirname(__DIR__).'/storage','ia_');
                        $processo=proc_open([dirname(__DIR__).'/.venv/Scripts/python.exe',dirname(__DIR__).'/ai/comparar.py',$acao==='referencia'?'validar':'comparar',$arquivo],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',$log,'w']],$pipes,dirname(__DIR__));
                        if(!is_resource($processo)) $erro='Não foi possível iniciar a IA.';
                        else {
                            fclose($pipes[0]);$saida=stream_get_contents($pipes[1]);fclose($pipes[1]);$codigo=proc_close($processo);$dados=json_decode(trim($saida),true);
                            if($codigo!==0||!is_array($dados)) {error_log('VisãoPecuaria comparação: '.@file_get_contents($log));$erro=is_array($dados)&&isset($dados['erro'])?(string)$dados['erro']:'Não foi possível analisar a foto.';}
                            elseif($acao==='comparar') {$_SESSION['ident_resultado']=$dados['candidatos']??[];unlink($arquivo);@unlink($log);header('Location: /identificacao.php',true,303);exit;}
                            else {
                                $animalRaw=isset($_POST['animal'])&&is_string($_POST['animal'])?$_POST['animal']:'';
                                $id=filter_var($animalRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                                if($animalRaw!=='novo'&&!$id) $erro='Selecione um animal ou crie uma ficha provisória.';
                                else try {
                                    $pdo->beginTransaction();
                                    if($animalRaw==='novo') {
                                        $codigoAnimal='PROV-'.strtoupper(bin2hex(random_bytes(4)));
                                        $st=$pdo->prepare('INSERT INTO animais(identificacao,nome) VALUES (?,?)');$st->execute([$codigoAnimal,'Animal provisório']);$id=(int)$pdo->lastInsertId();
                                    }
                                    $st=$pdo->prepare('INSERT INTO fotos_referencia(animal_id,arquivo) VALUES (?,?)');$st->execute([$id,$nome]);$pdo->commit();
                                    $_SESSION['ident_msg']=$animalRaw==='novo'?'Ficha provisória criada. Você pode alterar o nome em Editar animal.':'Foto de referência adicionada.';
                                    @unlink($log);header('Location: /identificacao.php',true,303);exit;
                                } catch(PDOException $ex) {if($pdo->inTransaction())$pdo->rollBack();error_log($ex->getMessage());$erro='Não foi possível salvar. Verifique se o animal está cadastrado.';}
                            }
                        }
                        @unlink($log);if(is_file($arquivo))unlink($arquivo);
                    }
                }
            }
        }
    }
}
if($pdo) {try {$animais=$pdo->query('SELECT id,identificacao,nome FROM animais ORDER BY identificacao')->fetchAll();$refs=$pdo->query('SELECT f.id,f.animal_id,a.identificacao,a.nome FROM fotos_referencia f JOIN animais a ON a.id=f.animal_id ORDER BY f.id DESC LIMIT 30')->fetchAll();} catch(PDOException $ex){error_log($ex->getMessage());$erro='Não foi possível carregar as referências.';}}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Identificação experimental | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"></head><body>
<header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuaria</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">IDENTIFICAÇÃO</p><h1>Comparação de animais</h1><p class="introducao">Adicione fotos identificadas e compare uma nova imagem com as referências.</p>
<div class="aviso"><strong>Experimento:</strong> a IA usada é genérica e não foi validada para reconhecer indivíduos. Os candidatos são apenas sugestões visuais: nenhum deles pode ser o animal procurado. Use fotos com um bovino por imagem e confira manualmente.</div>
<?php if($mensagem):?><div class="mensagem sucesso" role="status"><?=e($mensagem)?></div><?php endif;?><?php if($erro):?><div class="mensagem erro" role="alert"><?=e($erro)?></div><?php endif;?>
<div class="cadastro-grade"><section class="painel"><h2>Adicionar referência</h2><p class="ajuda">A pessoa responsável deve associar a foto ao animal conhecido ou criar uma ficha provisória.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="referencia"><label for="animal">Animal *</label><select id="animal" name="animal" required><option value="">Selecione</option><option value="novo">Criar ficha provisória</option><?php foreach($animais as $animal):?><option value="<?=(int)$animal['id']?>" <?=$animalInicial === (int)$animal['id'] ? 'selected' : ''?>><?=e(($animal['nome']?$animal['nome'].' · ':'').$animal['identificacao'])?></option><?php endforeach;?></select><label for="ref">Foto de referência *</label><input id="ref" type="file" name="foto" accept="image/jpeg,image/png" capture="environment" required><button>Adicionar referência</button></form><p class="ajuda">Para trocar o nome provisório, acesse <a class="nav-link" href="/animais.php">Cadastro de animais</a> e escolha Editar.</p></section>
<section class="painel"><h2>Comparar nova foto</h2><p class="ajuda">Selecione uma foto que mostre apenas um bovino. A análise acontece neste computador e pode demorar.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="comparar"><label for="consulta">Foto para comparação *</label><input id="consulta" type="file" name="foto" accept="image/jpeg,image/png" capture="environment" required><button>Comparar imagens</button></form>
<?php if($resultado!==null):?><h3>Possíveis correspondências</h3><?php if(!$resultado):?><p class="ajuda">Nenhuma referência válida encontrada. Adicione fotos identificadas primeiro.</p><?php else:?><ol><?php foreach($resultado as $c):?><li><?=e(($c['nome']?$c['nome'].' · ':'').$c['identificacao'])?> <small>— candidato visual; conferir manualmente</small></li><?php endforeach;?></ol><?php endif;?><?php endif;?></section></div>
<section class="painel referencias"><h2>Fotos de referência</h2><p class="ajuda">As fotos ficam armazenadas neste computador. Adicione mais de uma foto por animal para contemplar ângulos diferentes. Você pode corrigir o animal associado ou remover uma foto.</p><?php if(!$refs):?><p class="vazio">Nenhuma foto de referência cadastrada.</p><?php else:?><div class="refs-grid"><?php foreach($refs as $ref):?><article><img class="foto-analise" src="/identificacao.php?foto=<?=(int)$ref['id']?>" alt="Foto de referência"><strong><?=e(($ref['nome']?$ref['nome'].' · ':'').$ref['identificacao'])?></strong><form method="post" class="ref-editar"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="atualizar_referencia"><input type="hidden" name="referencia_id" value="<?=(int)$ref['id']?>"><label class="sr-only" for="animal-ref-<?=(int)$ref['id']?>">Animal associado</label><select id="animal-ref-<?=(int)$ref['id']?>" name="animal_id" required><?php foreach($animais as $animal):?><option value="<?=(int)$animal['id']?>" <?=(int)$animal['id']===(int)$ref['animal_id']?'selected':''?>><?=e(($animal['nome']?$animal['nome'].' · ':'').$animal['identificacao'])?></option><?php endforeach;?></select><button type="submit" class="botao-secundario">Atualizar vínculo</button></form><form method="post" onsubmit="return confirm('Remover esta foto de referência? Esta ação não pode ser desfeita.');"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="excluir_referencia"><input type="hidden" name="referencia_id" value="<?=(int)$ref['id']?>"><button type="submit" class="botao-perigo">Remover foto</button></form></article><?php endforeach;?></div><?php endif;?></section></main><script defer src="/assets/js/app-shell.js"></script></body></html>
