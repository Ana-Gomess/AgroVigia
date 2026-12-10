<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__,2).'/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try{
 $pdo=banco();$saida=[];
 $consultaRefs=$pdo->prepare('SELECT id FROM fotos_referencia WHERE animal_id=? ORDER BY id DESC LIMIT 4');
 $referencias=function (int $animalId) use ($consultaRefs): array {
  $consultaRefs->execute([$animalId]);
  return array_map(static fn($id)=>'/identificacao.php?foto='.(int)$id,$consultaRefs->fetchAll(PDO::FETCH_COLUMN));
 };
 $oc=$pdo->query("SELECT o.id,o.animal_id,o.data_ocorrencia,o.tipo,o.descricao,o.local,o.criado_em,a.nome,a.identificacao,a.raca,a.sexo,a.nascimento,oa.analise_id,an.id AS analise_media_id,ic.id AS camera_imagem_id FROM ocorrencias o JOIN animais a ON a.id=o.animal_id LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id=o.id LEFT JOIN analises an ON an.id=oa.analise_id LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id=o.id LEFT JOIN imagens_cameras ic ON ic.id=oic.imagem_id WHERE o.status='Pendente' ORDER BY o.id DESC")->fetchAll();
 foreach($oc as $r){
  $foto=null;
  if($r['camera_imagem_id'])$foto='/propriedade.php?imagem='.(int)$r['camera_imagem_id'];
  elseif($r['analise_media_id'])$foto='/analise.php?imagem='.(int)$r['analise_media_id'];
  $refs=$referencias((int)$r['animal_id']);
  $saida[]=['id'=>'ocorrencia:'.(int)$r['id'],'tipo'=>'ocorrencia','titulo'=>($r['nome']?$r['nome'].' · ':'').$r['identificacao'],'estado'=>'Pendente','data'=>$r['data_ocorrencia'],'descricao'=>$r['tipo'].': '.$r['descricao'],'local'=>$r['local']?:'Não informado','foto'=>$foto,'animal'=>['id'=>(int)$r['animal_id'],'nome'=>$r['nome'],'identificacao'=>$r['identificacao'],'raca'=>$r['raca'],'sexo'=>$r['sexo'],'nascimento'=>$r['nascimento']],'referencias'=>$refs];
 }
 $cam=$pdo->query("SELECT ac.id,ac.criado_em,i.id AS imagem_id,i.quantidade_bovinos,i.legenda,s.nome AS setor_nome,c.nome AS camera_nome FROM alertas_camera ac JOIN imagens_cameras i ON i.id=ac.imagem_id JOIN setores s ON s.id=i.setor_id LEFT JOIN cameras c ON c.id=i.camera_id WHERE ac.status='Pendente' ORDER BY ac.id DESC")->fetchAll();
 foreach($cam as $r){$saida[]=['id'=>'camera:'.(int)$r['id'],'tipo'=>'camera','titulo'=>'Possível presença de bovinos','estado'=>'Pendente','data'=>$r['criado_em'],'descricao'=>'A IA detectou '.(int)$r['quantidade_bovinos'].' possível(is) bovino(s). Confira a imagem; isso não é uma avaliação de saúde.','local'=>$r['setor_nome'].($r['camera_nome']?' · '.$r['camera_nome']:''),'foto'=>'/propriedade.php?imagem='.(int)$r['imagem_id'],'animal'=>null,'referencias'=>[],'legenda'=>$r['legenda']];}
 foreach($pdo->query("SELECT a.*,s.nome AS setor,n.id AS ficha_id,n.nome,n.identificacao,n.raca,n.sexo,n.nascimento,c.nome AS camera_nome,c.localizacao,c.latitude,c.longitude FROM alertas_sinteticos a LEFT JOIN setores s ON s.id=a.setor_id LEFT JOIN animais n ON n.id=a.animal_id LEFT JOIN videos_camera v ON v.id=a.video_id LEFT JOIN cameras c ON c.id=v.camera_id WHERE a.status='Pendente'")->fetchAll() as $a){
  $ficha=$a['ficha_id']===null?null:['id'=>(int)$a['ficha_id'],'nome'=>$a['nome'],'identificacao'=>$a['identificacao'],'raca'=>$a['raca'],'sexo'=>$a['sexo'],'nascimento'=>$a['nascimento']];
  $imagemSintetica='/saude_simulada.php?imagem=1&tipo='.$a['tipo'].'&exemplo='.(int)$a['exemplo'];
  $local=($a['setor']??'Não informado').($a['camera_nome']?' · '.$a['camera_nome']:'').($a['localizacao']?' · '.$a['localizacao']:'');
  $descricao='Padrão artificial detectado. Sem validade clínica ou medição de temperatura.';
  if($a['video_id'])$descricao.=' Vídeo #'.(int)$a['video_id'].' aos '.round((float)$a['segundo_video'],1).' segundos. Animal associado manualmente à demonstração.';
  $saida[]=['id'=>'simulacao:'.$a['id'],'tipo'=>'simulacao','titulo'=>'SIMULAÇÃO · '.($a['tipo']==='ferida'?'Lesão visual sintética':'Aquecimento fictício'),'estado'=>'Pendente','data'=>$a['criado_em'],'descricao'=>$descricao,'local'=>$local,'foto'=>$a['imagem_id']?'/propriedade.php?imagem='.(int)$a['imagem_id']:$imagemSintetica,'evidencias'=>$a['imagem_id']?[$imagemSintetica]:[],'animal'=>$ficha,'referencias'=>$ficha?$referencias($ficha['id']):[],'latitude'=>$a['latitude'],'longitude'=>$a['longitude']];

 }
 echo json_encode(['alertas'=>$saida,'prazo_dias'=>7],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){error_log('AgroVigia pacotes offline: '.$e->getMessage());http_response_code(500);echo json_encode(['erro'=>'Não foi possível preparar os alertas para uso offline.'],JSON_UNESCAPED_UNICODE);}
