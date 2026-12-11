<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/database.php';
try {
    $pdo=banco();
    $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $st=$pdo->prepare('SELECT arquivo FROM videos_camera WHERE id=?');$st->execute([$id?:0]);$nome=$st->fetchColumn();
    if(!$nome||!preg_match('/^[a-f0-9]{32}\.(mp4|webm)$/',$nome)){http_response_code(404);exit;}
    $arquivo=dirname(__DIR__,2).'/storage/videos/'.$nome;
    if(!is_file($arquivo)){http_response_code(404);exit;}
    $tamanho=filesize($arquivo);$tipo=str_ends_with($nome,'.webm')?'video/webm':'video/mp4';
    header('Content-Type: '.$tipo);header('Accept-Ranges: bytes');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=3600');
    $inicio=0;$fim=$tamanho-1;
    if(isset($_SERVER['HTTP_RANGE'])&&preg_match('/bytes=(\d*)-(\d*)/',$_SERVER['HTTP_RANGE'],$m)){
        if($m[1]===''&&$m[2]===''){http_response_code(416);header('Content-Range: bytes */'.$tamanho);exit;}
        if($m[1]===''){$sufixo=(int)$m[2];$inicio=max(0,$tamanho-$sufixo);}else{$inicio=(int)$m[1];}
        if($m[2]!==''&&$m[1]!=='')$fim=min($fim,(int)$m[2]);
        if($inicio>$fim||$inicio>=$tamanho){http_response_code(416);header('Content-Range: bytes */'.$tamanho);exit;}
        http_response_code(206);header("Content-Range: bytes $inicio-$fim/$tamanho");
    }
    header('Content-Length: '.($fim-$inicio+1));
    $fp=fopen($arquivo,'rb');if(!$fp){http_response_code(404);exit;}fseek($fp,$inicio);$restante=$fim-$inicio+1;
    while($restante>0&&!feof($fp)){ $bloco=fread($fp,min(1024*1024,$restante));if($bloco===false||$bloco==='')break;echo $bloco;$restante-=strlen($bloco); }
    fclose($fp);
}catch(Throwable $e){error_log('VisãoPecuária vídeo simulado: '.$e->getMessage());http_response_code(500);}
