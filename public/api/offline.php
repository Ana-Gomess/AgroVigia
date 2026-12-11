<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__, 2) . '/src/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(array $dados, int $codigo=200): never { http_response_code($codigo); echo json_encode($dados, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function dataOfflineValida(string $valor): bool { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$valor); return $d!==false&&$d->format('Y-m-d')===$valor; }

try {
    $pdo=banco();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    if($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['acao']??'')==='bootstrap') {
        $animais=$pdo->query('SELECT identificacao,nome FROM animais ORDER BY identificacao')->fetchAll();
        responder(['csrf'=>$_SESSION['csrf'],'animais'=>$animais]);
    }
    if($_SERVER['REQUEST_METHOD']!=='POST') responder(['erro'=>'Método não permitido.'],405);
    $entrada=json_decode((string)file_get_contents('php://input'),true);
    if(!is_array($entrada)||!isset($entrada['csrf'])||!is_string($entrada['csrf'])||!hash_equals($_SESSION['csrf'],$entrada['csrf'])) responder(['erro'=>'Sessão expirada. Conecte-se e atualize a tela para sincronizar.'],403);
    $itens=$entrada['itens']??null;
    if(!is_array($itens)||count($itens)>100) responder(['erro'=>'A fila deve conter até 100 registros.'],400);
    $resultados=[];
    foreach($itens as $item) {
        if(!is_array($item)||!isset($item['id'],$item['tipo'],$item['dados'])||!is_string($item['id'])||!preg_match('/^[a-f0-9-]{36}$/i',$item['id'])||!is_string($item['tipo'])||!is_array($item['dados'])) {
            $resultados[]=['id'=>is_array($item)?($item['id']??''):'','ok'=>false,'mensagem'=>'Registro da fila inválido.'];continue;
        }
        $pdo->beginTransaction();
        try {
            $ja=$pdo->prepare('SELECT resposta FROM offline_sync WHERE id=?');$ja->execute([$item['id']]);$respostaSalva=$ja->fetchColumn();
            if($respostaSalva!==false) {$pdo->commit();$resultados[]=json_decode($respostaSalva,true)?:['id'=>$item['id'],'ok'=>true,'mensagem'=>'Registro já sincronizado.'];continue;}
            $d=$item['dados'];$tipo=$item['tipo'];$mensagem='';
            if($tipo==='animal') {
                $ident=trim((string)($d['identificacao']??''));$nome=trim((string)($d['nome']??''));$raca=trim((string)($d['raca']??''));$sexo=(string)($d['sexo']??'');$nascimento=(string)($d['nascimento']??'');$obs=trim((string)($d['observacoes']??''));
                if($ident===''||mb_strlen($ident)>80||mb_strlen($nome)>80||mb_strlen($raca)>80||!in_array($sexo,['','Macho','Fêmea'],true)||mb_strlen($obs)>1000||($nascimento!==''&&(!dataOfflineValida($nascimento)||$nascimento>date('Y-m-d')))) throw new DomainException('Dados do animal inválidos; revise os campos e tente sincronizar novamente.');
                $st=$pdo->prepare('INSERT INTO animais(identificacao,nome,raca,sexo,nascimento,observacoes) VALUES (?,?,?,?,?,?)');$st->execute([$ident,$nome?:null,$raca?:null,$sexo?:null,$nascimento?:null,$obs?:null]);$mensagem='Animal sincronizado.';
            } elseif($tipo==='ocorrencia') {
                $ident=trim((string)($d['animal_identificacao']??''));$dia=(string)($d['data_ocorrencia']??'');$tipoOc=(string)($d['tipo']??'');$descricao=trim((string)($d['descricao']??''));$local=trim((string)($d['local']??''));
                if($ident===''||!dataOfflineValida($dia)||$dia>date('Y-m-d')||!in_array($tipoOc,['Observação','Possível ferimento','Manejo','Outro'],true)||$descricao===''||mb_strlen($descricao)>1000||mb_strlen($local)>100) throw new DomainException('Dados da ocorrência inválidos; revise os campos e tente sincronizar novamente.');
                $st=$pdo->prepare('SELECT id FROM animais WHERE identificacao=?');$st->execute([$ident]);$animalId=$st->fetchColumn();if(!$animalId)throw new DomainException('Animal '.$ident.' não existe no servidor. Sincronize o cadastro do animal primeiro.');
                $st=$pdo->prepare('INSERT INTO ocorrencias(animal_id,data_ocorrencia,tipo,descricao,local) VALUES (?,?,?,?,?)');$st->execute([(int)$animalId,$dia,$tipoOc,$descricao,$local?:null]);$mensagem='Ocorrência sincronizada.';
            } elseif($tipo==='manejo') {
                $ident=trim((string)($d['animal_identificacao']??''));$dia=(string)($d['data_manejo']??'');$tipoM=(string)($d['tipo']??'');$produto=trim((string)($d['item']??''));$obs=trim((string)($d['observacoes']??''));$pesoRaw=str_replace(',','.',(string)($d['peso_kg']??''));
                if($ident===''||!dataOfflineValida($dia)||$dia>date('Y-m-d')||!in_array($tipoM,['Vacinação','Tratamento','Pesagem'],true)||mb_strlen($produto)>120||mb_strlen($obs)>1000||($tipoM!=='Pesagem'&&$produto==='')) throw new DomainException('Dados de manejo inválidos; revise os campos e tente sincronizar novamente.');
                $peso=null;if($tipoM==='Pesagem'){if($pesoRaw===''||!is_numeric($pesoRaw)||(float)$pesoRaw<=0||(float)$pesoRaw>2000)throw new DomainException('Informe um peso válido para sincronizar a pesagem.');$peso=(float)$pesoRaw;}
                $st=$pdo->prepare('SELECT id FROM animais WHERE identificacao=?');$st->execute([$ident]);$animalId=$st->fetchColumn();if(!$animalId)throw new DomainException('Animal '.$ident.' não existe no servidor. Sincronize o cadastro do animal primeiro.');
                $st=$pdo->prepare('INSERT INTO manejos(animal_id,tipo,data_manejo,item,peso_kg,observacoes) VALUES (?,?,?,?,?,?)');$st->execute([(int)$animalId,$tipoM,$dia,$produto?:null,$peso,$obs?:null]);$mensagem='Registro de manejo sincronizado.';
            } elseif($tipo==='alerta-foto') {
                $ident=trim((string)($d['animal_identificacao']??''));$dia=(string)($d['data_ocorrencia']??'');$resultado=(string)($d['resultado']??'');$obsFaz=trim((string)($d['observacao']??''));$origem=trim((string)($d['origem']??''));$local=trim((string)($d['local']??''));$fotoPreview=(string)($d['foto_preview']??'');
                if($ident===''||!dataOfflineValida($dia)||$dia>date('Y-m-d')||!in_array($resultado,['possivel','nao-confirmada'],true)||mb_strlen($obsFaz)>300||mb_strlen($origem)>160||mb_strlen($local)>100) throw new DomainException('Dados do alerta da comparação inválidos; revise e tente sincronizar novamente.');
                $st=$pdo->prepare('SELECT id FROM animais WHERE identificacao=?');$st->execute([$ident]);$animalId=$st->fetchColumn();if(!$animalId)throw new DomainException('Animal '.$ident.' não existe no servidor. Sincronize o cadastro do animal primeiro.');
                $rotulo=$resultado==='possivel'?'possível correspondência com as referências':'correspondência não confirmada pelas referências';
                $descricao='Foto enviada pelo fazendeiro no aparelho para comparar com o animal do alerta (comparação offline experimental: '.$rotulo.').'.($origem!==''?' Origem: '.$origem.'.':'').($obsFaz!==''?' Observação do fazendeiro: '.$obsFaz:'');
                if(mb_strlen($descricao)>1000) throw new DomainException('Descrição do alerta muito longa.');
                $analiseId=null;
                if($fotoPreview!=='') {
                    if(!str_starts_with($fotoPreview,'data:image/jpeg;base64,')) throw new DomainException('Foto da comparação inválida; tire outra foto e crie o alerta novamente.');
                    $bytes=base64_decode(substr($fotoPreview,strlen('data:image/jpeg;base64,')),true);
                    if($bytes===false||strlen($bytes)<100||strlen($bytes)>2000000) throw new DomainException('Foto da comparação inválida ou grande demais.');
                    $finfo=finfo_open(FILEINFO_MIME_TYPE);$mimeFoto=$finfo?finfo_buffer($finfo,$bytes):'';if($finfo)finfo_close($finfo);
                    if($mimeFoto!=='image/jpeg') throw new DomainException('Foto da comparação inválida; tire outra foto e crie o alerta novamente.');
                    $diretorio=dirname(__DIR__,2).'/storage/imagens';if(!is_dir($diretorio)&&!mkdir($diretorio,0770,true)&&!is_dir($diretorio)) throw new DomainException('Não foi possível preparar a pasta das fotos.');
                    $nomeFoto=bin2hex(random_bytes(16)).'.jpg';if(file_put_contents($diretorio.'/'.$nomeFoto,$bytes,LOCK_EX)===false) throw new DomainException('Não foi possível salvar a foto da comparação.');
                    try{$st=$pdo->prepare('INSERT INTO analises(arquivo,quantidade) VALUES (?,1)');$st->execute([$nomeFoto]);$analiseId=(int)$pdo->lastInsertId();}
                    catch(PDOException $ex){@unlink($diretorio.'/'.$nomeFoto);throw $ex;}
                }
                $st=$pdo->prepare('INSERT INTO ocorrencias(animal_id,data_ocorrencia,tipo,descricao,local) VALUES (?,?,\'Observação\',?,?)');$st->execute([(int)$animalId,$dia,$descricao,$local?:null]);$ocorrenciaId=(int)$pdo->lastInsertId();
                if($analiseId!==null){$st=$pdo->prepare('INSERT INTO ocorrencia_analises(ocorrencia_id,analise_id) VALUES (?,?)');$st->execute([$ocorrenciaId,$analiseId]);}
                $mensagem='Alerta criado a partir da comparação no aparelho.';
            } else throw new DomainException('Tipo de registro offline não reconhecido.');
            $resultado=['id'=>$item['id'],'ok'=>true,'mensagem'=>$mensagem];
            $st=$pdo->prepare('INSERT INTO offline_sync(id,resposta) VALUES (?,?)');$st->execute([$item['id'],json_encode($resultado,JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();$resultados[]=$resultado;
        } catch(DomainException $ex) {
            if($pdo->inTransaction())$pdo->rollBack();$resultados[]=['id'=>$item['id'],'ok'=>false,'mensagem'=>$ex->getMessage()];
        } catch(PDOException $ex) {
            if($pdo->inTransaction())$pdo->rollBack();error_log('VisãoPecuaria sincronização offline: '.$ex->getMessage());
            $duplicado=(int)($ex->errorInfo[1]??0)===19;
            $resultados[]=['id'=>$item['id'],'ok'=>false,'mensagem'=>$duplicado?'Conflito de identificação ou registro relacionado inválido. Confira os dados e tente novamente.':'Não foi possível salvar no banco; o registro continua no celular.'];
        }
    }
    responder(['resultados'=>$resultados]);
} catch(PDOException $ex) {
    error_log('VisãoPecuaria API offline: '.$ex->getMessage());responder(['erro'=>'Não foi possível acessar o banco de dados.'],500);
}
