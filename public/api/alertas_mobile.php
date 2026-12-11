<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);echo json_encode(['erro'=>'Método não permitido.']);exit;}
try {
    $pdo=banco();$lista=[];
    $linhas=$pdo->query("SELECT a.id,a.tipo,a.arquivo_demo,n.identificacao,n.nome FROM alertas_sinteticos a LEFT JOIN animais n ON n.id=a.animal_id WHERE a.status='Pendente' AND a.arquivo_demo IS NOT NULL ORDER BY a.id DESC")->fetchAll();
    foreach($linhas as $a){
        $animal=trim(($a['nome']?$a['nome'].' · ':'').($a['identificacao']?:'Animal'));
        $lista[]=['id'=>'saude-demo:'.$a['id'],'titulo'=>'Alerta de saúde · '.$animal,'texto'=>($a['tipo']==='ferida'?'Possível ferimento externo (simulação)':'Possível alteração térmica (simulação)').' · imagem '.(string)$a['arquivo_demo']];
    }
    echo json_encode(['alertas'=>$lista],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(PDOException $ex){error_log('VisãoPecuaria notificações móveis: '.$ex->getMessage());http_response_code(500);echo json_encode(['erro'=>'Não foi possível consultar alertas.']);}
