<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);echo json_encode(['erro'=>'Método não permitido.']);exit;}
try {
    $pdo=banco();$lista=[];
    $linhas=$pdo->query("SELECT o.id,o.tipo,o.data_ocorrencia,o.local,a.identificacao,a.nome FROM ocorrencias o JOIN animais a ON a.id=o.animal_id WHERE o.status='Pendente' ORDER BY o.id DESC")->fetchAll();
    foreach($linhas as $a)$lista[]=['id'=>'ocorrencia:'.$a['id'],'titulo'=>'Ocorrência pendente','texto'=>trim(($a['nome']?:$a['identificacao']).' · '.$a['tipo'].($a['local']?' · '.$a['local']:''))];
    $linhas=$pdo->query("SELECT ac.id,i.quantidade_bovinos,s.nome AS setor,c.nome AS camera FROM alertas_camera ac JOIN imagens_cameras i ON i.id=ac.imagem_id JOIN setores s ON s.id=i.setor_id LEFT JOIN cameras c ON c.id=i.camera_id WHERE ac.status='Pendente' ORDER BY ac.id DESC")->fetchAll();
    foreach($linhas as $a)$lista[]=['id'=>'camera:'.$a['id'],'titulo'=>'Alerta de câmera','texto'=>(int)$a['quantidade_bovinos'].' possível(is) bovino(s) · '.$a['setor'].($a['camera']?' · '.$a['camera']:'')];
    foreach($pdo->query("SELECT id,tipo FROM alertas_sinteticos WHERE status='Pendente'")->fetchAll() as $s)$lista[]=['id'=>'simulacao:'.$s['id'],'titulo'=>'SIMULAÇÃO · Saúde','texto'=>$s['tipo']==='ferida'?'Lesão visual sintética detectada.':'Aquecimento fictício detectado.'];
    echo json_encode(['alertas'=>$lista],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(PDOException $ex){error_log('VisãoPecuaria notificações móveis: '.$ex->getMessage());http_response_code(500);echo json_encode(['erro'=>'Não foi possível consultar alertas.']);}
