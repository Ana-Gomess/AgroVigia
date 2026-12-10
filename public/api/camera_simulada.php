<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__, 2) . '/src/database.php';
require_once dirname(__DIR__, 2) . '/src/saude_video.php';
header('Content-Type: application/json; charset=utf-8');

function resposta(array $dados, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function csrfValido(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && is_string($_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function idPost(string $campo): int|false
{
    return filter_var($_POST[$campo] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

function analisarQuadro(string $arquivo): int
{
    $raiz = dirname(__DIR__, 2);
    $python = $raiz . '/.venv/Scripts/python.exe';
    $script = $raiz . '/ai/detectar.py';
    if (!is_file($python) || !is_file($script) || !is_file($raiz . '/ai/models/yolo11n.pt')) {
        throw new RuntimeException('A IA de detecção não está preparada neste computador.');
    }
    $log = tempnam($raiz.'/storage', 'quadro_');
    if ($log === false) throw new RuntimeException('Não foi possível preparar a análise.');
    try {
        $processo = proc_open([$python, $script, $arquivo], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['file',$log,'w']], $pipes, $raiz);
        if (!is_resource($processo)) throw new RuntimeException('Não foi possível iniciar a IA.');
        fclose($pipes[0]);
        $saida = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $codigo = proc_close($processo);
        $erro = (string)file_get_contents($log);
    } finally {
        unlink($log);
    }
    $resultado = json_decode(trim($saida), true);
    if ($codigo !== 0 || !is_array($resultado) || !isset($resultado['quantidade']) || !is_int($resultado['quantidade']) || $resultado['quantidade'] < 0) {
        error_log('AgroVigia quadro simulado: ' . $erro . ' ' . $saida);
        throw new RuntimeException('Não foi possível analisar este quadro.');
    }
    return $resultado['quantidade'];
}

try {
    $pdo = banco();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValido()) resposta(['erro'=>'Sessão expirada ou solicitação inválida. Atualize a página.'], 403);
    $acao = isset($_POST['acao']) && is_string($_POST['acao']) ? $_POST['acao'] : '';
    $raiz = dirname(__DIR__, 2);

    if ($acao === 'salvar_video') {
        $setorId = idPost('setor_id');
        $cameraRaw = isset($_POST['camera_id']) && is_string($_POST['camera_id']) ? $_POST['camera_id'] : '';
        $cameraId = $cameraRaw === '' ? null : filter_var($cameraRaw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $legenda = isset($_POST['legenda']) && is_string($_POST['legenda']) ? trim($_POST['legenda']) : '';
        $video = $_FILES['video'] ?? null;
        if (!$setorId || ($cameraRaw !== '' && !$cameraId)) resposta(['erro'=>'Escolha um setor e uma câmera válidos.'], 422);
        if (mb_strlen($legenda) > 200) resposta(['erro'=>'A legenda pode ter até 200 caracteres.'], 422);
        if (!is_array($video) || ($video['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($video['size'] ?? 0) < 1 || $video['size'] > 250*1024*1024) resposta(['erro'=>'Envie um vídeo de até 250 MB.'], 422);
        $st=$pdo->prepare('SELECT 1 FROM setores WHERE id=?');$st->execute([$setorId]);
        if (!$st->fetchColumn()) resposta(['erro'=>'Setor não encontrado.'], 422);
        if ($cameraId) {$st=$pdo->prepare('SELECT 1 FROM cameras WHERE id=? AND setor_id=?');$st->execute([$cameraId,$setorId]);if(!$st->fetchColumn())resposta(['erro'=>'A câmera selecionada não pertence ao setor.'],422);}

        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($video['tmp_name']);
        $handle=fopen($video['tmp_name'],'rb');$assinatura=$handle?fread($handle,16):'';if($handle)fclose($handle);
        $mp4=str_starts_with($assinatura, "\x00\x00\x00") && str_contains(substr($assinatura,4,8),'ftyp');
        $webm=str_starts_with($assinatura,"\x1A\x45\xDF\xA3");
        $ext=$mime==='video/mp4'||$mp4?'mp4':($mime==='video/webm'||$webm?'webm':null);
        if (!$ext) resposta(['erro'=>'Formato não reconhecido. Use MP4 ou WebM.'], 415);
        $diretorio=$raiz.'/storage/videos';
        if(!is_dir($diretorio)&&!mkdir($diretorio,0770,true)&&!is_dir($diretorio)) resposta(['erro'=>'Não foi possível preparar o armazenamento de vídeos.'],500);
        $nome=bin2hex(random_bytes(16)).'.'.$ext;$destino=$diretorio.'/'.$nome;
        if(!move_uploaded_file($video['tmp_name'],$destino)) resposta(['erro'=>'Não foi possível salvar o vídeo.'],500);
        try {$st=$pdo->prepare('INSERT INTO videos_camera(setor_id,camera_id,arquivo,legenda) VALUES (?,?,?,?)');$st->execute([$setorId,$cameraId,$nome,$legenda?:null]);$id=(int)$pdo->lastInsertId();}
        catch(Throwable $e){@unlink($destino);throw $e;}
        resposta(['ok'=>true,'video_id'=>$id,'url'=>'/api/camera_simulada_video.php?id='.$id,'legenda'=>$legenda]);
    }

    if ($acao === 'analisar_quadro') {
        set_time_limit(300);
        $videoId=idPost('video_id');
        $st=$pdo->prepare('SELECT setor_id,camera_id FROM videos_camera WHERE id=?');$st->execute([$videoId?:0]);$video=$st->fetch();
        if(!$video)resposta(['erro'=>'Vídeo da simulação não encontrado.'],404);
        $tipoSaude = $_POST['saude_tipo'] ?? '';
        if (!is_string($tipoSaude) || !in_array($tipoSaude, ['', 'ferida', 'termica'], true)) {
            resposta(['erro'=>'Cenário de saúde inválido.'],422);
        }
        $animalSaude = idPost('animal_id');
        $exemploSaude = filter_var($_POST['saude_exemplo'] ?? 0, FILTER_VALIDATE_INT);
        $segundoVideo = filter_var($_POST['segundo_video'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($tipoSaude !== '') {
            if (!$animalSaude || $exemploSaude === false || $exemploSaude < 0 || $exemploSaude >= 40
                || $segundoVideo === false || !is_finite($segundoVideo) || $segundoVideo < 0) {
                resposta(['erro'=>'Selecione o boi e um exemplo válido para a demonstração.'],422);
            }
            $st=$pdo->prepare('SELECT 1 FROM animais WHERE id=?');
            $st->execute([$animalSaude]);
            if (!$st->fetchColumn()) resposta(['erro'=>'Animal não encontrado.'],422);
        }
        $foto=$_FILES['quadro']??null;
        if(!is_array($foto)||($foto['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($foto['size']??0)<1||$foto['size']>2*1024*1024)resposta(['erro'=>'Quadro inválido ou maior que 2 MB.'],422);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($foto['tmp_name']);$info=@getimagesize($foto['tmp_name']);
        if($mime!=='image/jpeg'||!$info||$info[0]*$info[1]>4000000)resposta(['erro'=>'O quadro deve ser JPEG válido, com até 4 megapixels.'],415);
        $quantidade=analisarQuadro($foto['tmp_name']);
        $saude = null;
        $alertaSaude = null;
        if ($quantidade > 0 && $tipoSaude !== '') {
            $saude = analisarCenarioSaude($tipoSaude, $exemploSaude);
        }
        $imagemId=null;
        if($quantidade>0){
            $pasta=$raiz.'/storage/cameras';if(!is_dir($pasta)&&!mkdir($pasta,0770,true)&&!is_dir($pasta))resposta(['erro'=>'Não foi possível preparar o armazenamento das imagens.'],500);
            $nome=bin2hex(random_bytes(16)).'.jpg';if(!move_uploaded_file($foto['tmp_name'],$pasta.'/'.$nome))resposta(['erro'=>'Não foi possível salvar o quadro detectado.'],500);
            try{
                $pdo->beginTransaction();
                $st=$pdo->prepare("INSERT INTO imagens_cameras(setor_id,camera_id,arquivo,legenda,quantidade_bovinos,analisado_em,video_id) VALUES (?,?,?,'Simulação de vídeo: bovinos detectados',?,?,?)");
                $st->execute([$video['setor_id'],$video['camera_id'],$nome,$quantidade,gmdate('Y-m-d H:i:s'),$videoId]);$imagemId=(int)$pdo->lastInsertId();
                $st=$pdo->prepare("SELECT 1 FROM alertas_camera ac JOIN imagens_cameras i ON i.id=ac.imagem_id WHERE i.video_id=? AND ac.status='Pendente' LIMIT 1");$st->execute([$videoId]);
                if(!$st->fetchColumn()){$st=$pdo->prepare('INSERT INTO alertas_camera(imagem_id) VALUES (?)');$st->execute([$imagemId]);}
                if ($saude !== null) {
                    $alertaSaude = registrarSaudeVideo($pdo,$video,$videoId,$imagemId,$animalSaude,
                        $tipoSaude,$exemploSaude,(float)$segundoVideo,$saude);
                }
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();@unlink($pasta.'/'.$nome);throw $e;}
        }
        resposta(['ok'=>true,'quantidade'=>$quantidade,'imagem_id'=>$imagemId,'alerta'=>$quantidade>0,
            'saude'=>$saude,'alerta_saude_id'=>$alertaSaude]);
    }
    resposta(['erro'=>'Ação não reconhecida.'],400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('AgroVigia câmera simulada: '.$e->getMessage());
    resposta(['erro'=>$e instanceof RuntimeException ? $e->getMessage() : 'Falha ao processar a solicitação. Consulte o log do servidor.'],500);
}
