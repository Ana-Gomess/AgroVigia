<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__,2).'/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $pdo=banco();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    $refs=$pdo->prepare('SELECT id FROM fotos_referencia WHERE animal_id=? ORDER BY id DESC LIMIT 4');
    $manejos=$pdo->prepare('SELECT tipo,data_manejo,item,peso_kg FROM manejos WHERE animal_id=? ORDER BY data_manejo DESC,id DESC LIMIT 5');
    $totalOc=$pdo->prepare('SELECT COUNT(*) FROM ocorrencias WHERE animal_id=?');
    $saida=[];
    $q=$pdo->query("SELECT a.id,a.tipo,a.exemplo,a.arquivo_demo,a.resultado,a.criado_em,s.nome AS setor,
            n.id AS animal_id,n.nome AS animal_nome,n.identificacao,n.raca,n.sexo,n.nascimento,n.observacoes
        FROM alertas_sinteticos a LEFT JOIN setores s ON s.id=a.setor_id LEFT JOIN animais n ON n.id=a.animal_id
        WHERE a.status='Pendente' AND a.arquivo_demo IS NOT NULL ORDER BY a.id DESC");
    foreach($q as $a){
        if(!is_string($a['arquivo_demo'])||!preg_match('/^(ferida|termica)_[12]\.png$/',$a['arquivo_demo']))continue;
        $animal=null;$referencias=[];
        if($a['animal_id']!==null){
            $id=(int)$a['animal_id'];$refs->execute([$id]);
            $referencias=array_map(static fn($foto)=>'/identificacao.php?foto='.(int)$foto,$refs->fetchAll(PDO::FETCH_COLUMN));
            $manejos->execute([$id]);$totalOc->execute([$id]);
            $animal=['id'=>$id,'nome'=>$a['animal_nome'],'identificacao'=>$a['identificacao'],'raca'=>$a['raca'],'sexo'=>$a['sexo'],'nascimento'=>$a['nascimento'],'observacoes'=>$a['observacoes'],'total_ocorrencias'=>(int)$totalOc->fetchColumn(),'ultimos_manejos'=>$manejos->fetchAll()];
        }
        $resultado=json_decode((string)$a['resultado'],true)?:[];
        $sinal=$resultado['sinal']??($a['tipo']==='ferida'?'Possível ferimento externo (simulação)':'Possível alteração térmica (simulação)');
        $saida[]=[
            'id'=>'saude-demo:'.(int)$a['id'],'tipo'=>'saude-demo',
            'titulo'=>($animal['nome']??'Animal').' · '.($animal['identificacao']??'sem identificação'),
            'estado'=>'Pendente','data'=>$a['criado_em'],'descricao'=>$sinal.' · Demonstração com associação pré-configurada; não é diagnóstico real.',
            'local'=>$a['setor']?:'Câmera de demonstração','foto'=>'/assets/demo/'.$a['arquivo_demo'],'animal'=>$animal,'referencias'=>$referencias,
        ];
    }
    echo json_encode(['alertas'=>$saida,'prazo_dias'=>7,'csrf'=>$_SESSION['csrf']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){
    error_log('VisãoPecuária pacotes offline: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['erro'=>'Não foi possível preparar os alertas para uso offline.'],JSON_UNESCAPED_UNICODE);
}
