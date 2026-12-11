<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__).'/src/database.php';
require_once dirname(__DIR__).'/src/ai_runtime.php';
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$root=dirname(__DIR__);
$tipo=is_string($_REQUEST['tipo']??null)?$_REQUEST['tipo']:'ferida';
$indice=filter_var($_REQUEST['exemplo']??0,FILTER_VALIDATE_INT);
if(!in_array($tipo,['ferida','termica'],true)||$indice===false||$indice<0||$indice>=40){http_response_code(400);exit('Exemplo inválido.');}
if(isset($_GET['imagem'])){
 $file=$root.'/storage/saude_sintetica/'.$tipo.'/teste/'.sprintf('%03d',$indice).'.png';
 if(!is_file($file)){http_response_code(404);exit;}
 header('Content-Type: image/png');header('X-Content-Type-Options: nosniff');readfile($file);exit;
}
$_SESSION['csrf']??=bin2hex(random_bytes(32));$erro=null;$resultado=null;$mensagem=null;$setores=$animais=[];
try{
 $pdo=banco();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new RuntimeException('Sessão expirada. Atualize a página.');
  if(($_POST['acao']??'')==='verificar'){
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);
   $st=$pdo->prepare("UPDATE alertas_sinteticos SET status='Verificada' WHERE id=?");$st->execute([$id?:0]);header('Location: /alertas.php',true,303);exit;
  }
  $setor=filter_var($_POST['setor']??null,FILTER_VALIDATE_INT)?:null;$animal=filter_var($_POST['animal']??null,FILTER_VALIDATE_INT)?:null;
  foreach([['setores',$setor],['animais',$animal]] as [$t,$id])if($id){$st=$pdo->prepare("SELECT 1 FROM $t WHERE id=?");$st->execute([$id]);if(!$st->fetchColumn())throw new RuntimeException('Vínculo não encontrado.');}
  $python=pythonExecutavel();
  if(!is_file($python)||!is_file($root.'/ai/models/saude_sintetica/'.$tipo.'.npz'))throw new RuntimeException('Treinamento ainda não disponível.');
  $log=tempnam($root.'/storage','synthetic_');
  try{
   $proc=proc_open([$python,$root.'/ai/saude_sintetica.py','infer','--kind',$tipo,'--index',(string)$indice],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',$log,'w']],$pipes,$root);
   if(!is_resource($proc))throw new RuntimeException('Não foi possível iniciar o modelo.');
   fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$code=proc_close($proc);$resultado=json_decode($out,true);
   if($code!==0||!is_array($resultado)||!is_bool($resultado['detectado']??null)){error_log((string)file_get_contents($log));throw new RuntimeException('Falha na análise sintética.');}
  }finally{if(is_file($log))unlink($log);}
  if($resultado['detectado']){
   $st=$pdo->prepare("SELECT id FROM alertas_sinteticos WHERE tipo=? AND exemplo=? AND setor_id IS ? AND animal_id IS ? AND status='Pendente'");$st->execute([$tipo,$indice,$setor,$animal]);
   if(!$st->fetchColumn()){$st=$pdo->prepare('INSERT INTO alertas_sinteticos(tipo,exemplo,setor_id,animal_id,resultado) VALUES (?,?,?,?,?)');$st->execute([$tipo,$indice,$setor,$animal,json_encode($resultado,JSON_UNESCAPED_UNICODE)]);}
   $mensagem='Padrão simulado detectado. Alerta de demonstração disponível em Alertas.';
  }else $mensagem='Nenhum padrão alvo detectado neste exemplo. Nenhum alerta criado.';
 }
 $setores=$pdo->query('SELECT id,nome FROM setores ORDER BY nome')->fetchAll();$animais=$pdo->query('SELECT id,identificacao FROM animais ORDER BY identificacao')->fetchAll();
}catch(Throwable $ex){error_log($ex->getMessage());$erro=$ex instanceof RuntimeException?$ex->getMessage():'Não foi possível processar a demonstração.';}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Saúde simulada | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"></head><body><main class="container cadastro"><a href="/">Início</a> · <a href="/alertas.php">Alertas</a><h1>Laboratório de saúde simulada</h1><p class="introducao">Dois modelos treinados para segmentar padrões em recortes sintéticos.</p><div class="aviso">SIMULAÇÃO: estes recortes são texturas artificiais e mapas de intensidade. Não são fotos de bois ou medições térmicas. O modelo não está validado para detectar feridas reais, febre ou manqueira.</div>
<?php if($erro):?><p class="mensagem erro" role="alert"><?=e($erro)?></p><?php endif;?><?php if($mensagem):?><p class="mensagem sucesso" role="status"><?=e($mensagem)?></p><?php endif;?>
<section class="painel"><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><label>Modelo<select name="tipo" id="tipo"><option value="ferida" <?=$tipo==='ferida'?'selected':''?>>Lesão visual sintética</option><option value="termica" <?=$tipo==='termica'?'selected':''?>>Aquecimento térmico simulado</option></select></label><label>Exemplo reservado para avaliação<select name="exemplo" id="exemplo"><?php for($i=0;$i<40;$i++):?><option value="<?=$i?>" <?=$indice===$i?'selected':''?>>Exemplo <?=$i+1?></option><?php endfor;?></select></label><p class="ajuda">Os exemplos desta tela não participaram do treinamento. A interpretação vale somente para esta família de padrões artificiais.</p><div style="position:relative;width:288px;max-width:100%"><img id="preview" style="width:100%;image-rendering:pixelated" alt="Recorte sintético selecionado" src="/saude_simulada.php?imagem=1&amp;tipo=<?=e($tipo)?>&amp;exemplo=<?=$indice?>"><?php if($resultado&&$resultado['caixa']):$b=$resultado['caixa'];?><div id="box" style="position:absolute;border:2px solid lime;left:<?=$b[0]/96*100?>%;top:<?=$b[1]/96*100?>%;width:<?=($b[2]-$b[0])/96*100?>%;height:<?=($b[3]-$b[1])/96*100?>%"></div><?php endif;?></div><label>Setor de demonstração (opcional)<select name="setor"><option value="">Não vincular</option><?php foreach($setores as $s):?><option value="<?=(int)$s['id']?>"><?=e($s['nome'])?></option><?php endforeach;?></select></label><label>Animal de demonstração (opcional)<select name="animal"><option value="">Não vincular</option><?php foreach($animais as $a):?><option value="<?=(int)$a['id']?>"><?=e($a['identificacao'])?></option><?php endforeach;?></select></label><button>Analisar com o modelo treinado</button></form></section></main><script>for(const id of ['tipo','exemplo'])document.getElementById(id).addEventListener('change',()=>{document.getElementById('preview').src='/saude_simulada.php?imagem=1&tipo='+document.getElementById('tipo').value+'&exemplo='+document.getElementById('exemplo').value;document.getElementById('box')?.remove();});</script><script defer src="/assets/js/app-shell.js"></script></body></html>
