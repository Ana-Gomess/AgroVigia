<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function dataBr(string $valor): string {
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $data && $data->format('Y-m-d') === $valor ? $data->format('d/m/Y') : $valor;
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$mensagem = $_SESSION['alertas_sucesso'] ?? null;
unset($_SESSION['alertas_sucesso']);
$erro = null; $alertas = $alertasCamera = [];
try {
    $pdo = banco();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = isset($_POST['acao']) && is_string($_POST['acao']) ? $_POST['acao'] : '';
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) $erro = 'A sessão expirou. Atualize a página e tente novamente.';
        elseif (!in_array($acao,['verificar','verificar_camera'],true) || !$id) $erro = 'Alerta inválido.';
        else {
            $tabela=$acao==='verificar_camera'?'alertas_camera':'ocorrencias';
            $stmt = $pdo->prepare("UPDATE $tabela SET status='Verificada' WHERE id=? AND status='Pendente'");
            $stmt->execute([$id]);
            $_SESSION['alertas_sucesso'] = $stmt->rowCount() ? 'Alerta marcado como verificado.' : 'Alerta não encontrado ou já verificado.';
            header('Location: /alertas.php', true, 303); exit;
        }
    }
    $stmt = $pdo->query("SELECT o.id, o.animal_id, o.data_ocorrencia, o.tipo, o.descricao, o.local, o.status, a.nome, a.identificacao, oa.analise_id, an.arquivo, oic.imagem_id AS imagem_camera_id, ic.arquivo AS camera_arquivo, ic.video_id AS camera_video_id, v.legenda AS camera_video_legenda, s.nome AS setor_camera_nome, c.nome AS camera_nome FROM ocorrencias o JOIN animais a ON a.id=o.animal_id LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id=o.id LEFT JOIN analises an ON an.id=oa.analise_id LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id=o.id LEFT JOIN imagens_cameras ic ON ic.id=oic.imagem_id LEFT JOIN videos_camera v ON v.id=ic.video_id LEFT JOIN setores s ON s.id=ic.setor_id LEFT JOIN cameras c ON c.id=ic.camera_id ORDER BY CASE o.status WHEN 'Pendente' THEN 0 ELSE 1 END, o.data_ocorrencia DESC, o.id DESC LIMIT 200");
    $historicoOcorrencias = $stmt->fetchAll();
    $alertas = array_values(array_filter($historicoOcorrencias, static fn($a) => $a['status'] === 'Pendente'));
    $stmt=$pdo->query("SELECT ac.id,ac.imagem_id,ac.criado_em,i.arquivo,i.quantidade_bovinos,i.setor_id,i.video_id,v.legenda AS video_legenda,s.nome AS setor_nome,i.camera_id,c.nome AS camera_nome,i.legenda FROM alertas_camera ac JOIN imagens_cameras i ON i.id=ac.imagem_id JOIN setores s ON s.id=i.setor_id LEFT JOIN cameras c ON c.id=i.camera_id LEFT JOIN videos_camera v ON v.id=i.video_id WHERE ac.status='Pendente' ORDER BY ac.id DESC");
    $alertasCamera=$stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('VisãoPecuaria alertas: ' . $ex->getMessage());
    http_response_code(500);
    $erro = 'Não foi possível carregar ou atualizar os alertas. Tente novamente.';
}
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#173d2e"><link rel="manifest" href="/manifest.webmanifest"><title>Alertas | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"><script defer src="/assets/js/notificacoes.js"></script><script defer src="/assets/js/comparar_alerta.js"></script><script defer src="/assets/js/alertas_offline.js"></script></head><body>
<header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuaria</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">ACOMPANHAMENTO</p><h1>Alertas e histórico</h1><p class="introducao">Confira os alertas atuais e consulte as ocorrências anteriores nesta mesma área.</p>
<div class="aviso">Na simulação, detectar ou contar bovinos não gera alerta. Um alerta só é criado quando o cenário de saúde artificial indica uma anormalidade. Esse modelo é demonstrativo e não detecta ferimentos, manqueira, temperatura ou doenças reais; as câmeras ainda não transmitem imagens ao vivo.</div>
<section class="painel" id="alertas-offline"><h2>Alertas neste aparelho — funciona offline</h2><p class="ajuda">Sincronização automática: com conexão, a ficha do boi, a foto, o vídeo e as fotos de referência de cada alerta são baixados para este aparelho. Depois disso, esta mesma aba funciona sem internet: abra o alerta, envie a foto do boi para comparar com as referências e crie o alerta — ele é enviado sozinho quando a conexão voltar.</p><div id="offline-sync-status" class="mensagem" role="status" aria-live="polite">Sincronizando automaticamente…</div><p id="offline-cache-status" class="mensagem" role="status">Lendo os alertas salvos neste aparelho…</p><section id="lista-alertas-offline" class="offline-dados"></section></section>
<section class="painel notificacoes-painel"><h2>Avisos neste celular</h2><p class="ajuda">Ative os avisos enquanto o VisãoPecuaria estiver aberto neste dispositivo. É uma demonstração local; não envia SMS nem notificações se o navegador estiver fechado.</p><button type="button" id="ativar-notificacoes">Ativar avisos neste dispositivo</button><div id="estado-notificacoes" class="mensagem" role="status" aria-live="polite">Os avisos estão desativados.</div></section>
<?php if ($mensagem): ?><div class="mensagem sucesso" role="status"><?=e($mensagem)?></div><?php endif; ?>
<?php if ($erro): ?><div class="mensagem erro" role="alert"><?=e($erro)?></div><?php endif; ?>
<?php if(!$erro) require dirname(__DIR__).'/src/alertas_sinteticos_view.php'; ?>
<?php if (!$erro && !$alertas && !$alertasCamera): ?><section class="painel"><p class="vazio">Nenhum alerta atual. Consulte o histórico abaixo.</p></section>
<?php elseif ($alertas || $alertasCamera): ?><p class="ajuda alertas-contagem"><?=count($alertas)+count($alertasCamera)?> alerta(s) pendente(s)</p><div class="alertas-lista">
<?php foreach ($alertas as $alerta):
    $arquivo = $alerta['arquivo'];
    $fotoDisponivel = is_string($arquivo) && preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $arquivo) && is_file(dirname(__DIR__).'/storage/imagens/'.$arquivo);
    $fotoCameraDisponivel=is_string($alerta['camera_arquivo'])&&preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$alerta['camera_arquivo'])&&is_file(dirname(__DIR__).'/storage/cameras/'.$alerta['camera_arquivo']);
?>
<article class="painel alerta-cartao" data-pacote-offline="ocorrencia:<?=(int)$alerta['id']?>"><div class="alerta-conteudo"><div class="alerta-cabecalho"><h2><?=e(($alerta['nome'] ? $alerta['nome'].' · ' : '').$alerta['identificacao'])?></h2><span class="estado">Pendente</span></div>
<p class="alerta-meta"><strong><?=e($alerta['tipo'])?></strong> · <?=e(dataBr($alerta['data_ocorrencia']))?></p>
<p class="alerta-local"><strong>Local informado:</strong> <?=e($alerta['local'] ?: 'Não informado')?></p><?php if($alerta['imagem_camera_id']):?><p class="alerta-local"><strong>Origem da imagem:</strong> Setor <?=e($alerta['setor_camera_nome']??'não informado')?><?php if($alerta['camera_nome']):?> · Câmera <?=e($alerta['camera_nome'])?><?php endif;?></p><?php endif;?><p class="alerta-descricao"><?=nl2br(e($alerta['descricao']))?></p>
<div class="acoes-animal"><a class="nav-link" href="/animal.php?id=<?=(int)$alerta['animal_id']?>">Ver ficha do animal</a><a class="nav-link" href="/ocorrencias.php?editar=<?=(int)$alerta['id']?>#form-ocorrencia">Editar ocorrência</a></div>
<form method="post" action="/alertas.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="verificar"><input type="hidden" name="id" value="<?=(int)$alerta['id']?>"><button class="botao-verificar" type="submit">Marcar como verificada</button></form></div>
<div class="alerta-foto"><?php if ($fotoCameraDisponivel): ?><a href="/propriedade.php?imagem=<?=(int)$alerta['imagem_camera_id']?>" target="_blank" rel="noopener"><img class="foto-analise" src="/propriedade.php?imagem=<?=(int)$alerta['imagem_camera_id']?>" alt="Imagem da câmera <?=e($alerta['camera_nome']??'')?> no setor <?=e($alerta['setor_camera_nome']??'')?>"></a><p class="ajuda">Imagem de origem da câmera</p><?php elseif ($fotoDisponivel): ?><a href="/analise.php?imagem=<?=(int)$alerta['analise_id']?>" target="_blank" rel="noopener"><img class="foto-analise" src="/analise.php?imagem=<?=(int)$alerta['analise_id']?>" alt="Foto vinculada à ocorrência de <?=e($alerta['nome'] ?: $alerta['identificacao'])?>"></a><p class="ajuda">Foto vinculada à ocorrência</p><?php else: ?><p class="vazio"><?=$alerta['analise_id']||$alerta['imagem_camera_id'] ? 'Foto vinculada indisponível.' : 'Nenhuma foto vinculada.'?></p><?php endif; ?><?php if (!empty($alerta['camera_video_id'])): ?><p class="alerta-midia-titulo">Vídeo do momento do alerta<?= $alerta['camera_video_legenda'] ? ' · ' . e($alerta['camera_video_legenda']) : '' ?></p><video class="alerta-video" controls playsinline preload="metadata" src="/api/camera_simulada_video.php?id=<?= (int) $alerta['camera_video_id'] ?>"></video><?php endif; ?></div></article>
<?php endforeach; ?>
<?php foreach($alertasCamera as $alertaCamera):$fotoCamera=is_string($alertaCamera['arquivo'])&&preg_match('/^[a-f0-9]{32}\.(jpg|png)$/',$alertaCamera['arquivo'])&&is_file(dirname(__DIR__).'/storage/cameras/'.$alertaCamera['arquivo']);?>
<article class="painel alerta-cartao" data-pacote-offline="camera:<?=(int)$alertaCamera['id']?>"><div class="alerta-conteudo"><div class="alerta-cabecalho"><h2>Possível presença de bovinos</h2><span class="estado">Pendente</span></div><p class="alerta-meta"><strong>Alerta automático de imagem</strong> · <?=e($alertaCamera['criado_em'])?> (UTC)</p><p class="alerta-local"><strong>Setor:</strong> <?=e($alertaCamera['setor_nome'])?><?php if($alertaCamera['camera_nome']):?> · <strong>Câmera:</strong> <?=e($alertaCamera['camera_nome'])?><?php endif;?></p><p class="alerta-descricao">A IA detectou <?= (int)$alertaCamera['quantidade_bovinos']?> possível(is) bovino(s) na imagem. A contagem pode estar incorreta; confira a foto. Isso não é diagnóstico de saúde.</p><?php if($alertaCamera['legenda']):?><p class="alerta-local"><strong>Observação:</strong> <?=e($alertaCamera['legenda'])?></p><?php endif;?><div class="acoes-animal"><a class="nav-link" href="/ocorrencias.php?imagem_camera=<?=(int)$alertaCamera['imagem_id']?>#form-ocorrencia">Registrar ocorrência com esta imagem</a></div><form method="post" action="/alertas.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="verificar_camera"><input type="hidden" name="id" value="<?=(int)$alertaCamera['id']?>"><button class="botao-verificar" type="submit">Marcar como verificado</button></form></div><div class="alerta-foto"><?php if($fotoCamera):?><a href="/propriedade.php?imagem=<?=(int)$alertaCamera['imagem_id']?>" target="_blank" rel="noopener"><img class="foto-analise" src="/propriedade.php?imagem=<?=(int)$alertaCamera['imagem_id']?>" alt="Imagem de câmera do setor <?=e($alertaCamera['setor_nome'])?>"></a><p class="ajuda">Foto analisada pela IA</p><?php else:?><p class="vazio">Imagem indisponível.</p><?php endif;?><?php if (!empty($alertaCamera['video_id'])): ?><p class="alerta-midia-titulo">Vídeo do momento do alerta<?= $alertaCamera['video_legenda'] ? ' · ' . e($alertaCamera['video_legenda']) : '' ?></p><video class="alerta-video" controls playsinline preload="metadata" src="/api/camera_simulada_video.php?id=<?= (int) $alertaCamera['video_id'] ?>"></video><?php endif; ?></div></article>
<?php endforeach; ?></div><?php endif; ?>
<section class="painel historico-alertas"><h2>Histórico de ocorrências</h2><?php if(empty($historicoOcorrencias)):?><p class="vazio">Ainda não há ocorrências registradas.</p><?php else:?><div class="lista-animais"><?php foreach($historicoOcorrencias as $item):?><article class="animal"><h3><?=e(($item['nome']?$item['nome'].' · ':'').$item['identificacao'])?></h3><p><strong><?=e($item['tipo'])?></strong> · <?=e(dataBr($item['data_ocorrencia']))?> · <?=e($item['status'])?></p><p><?=nl2br(e($item['descricao']))?></p><div class="acoes-animal"><a class="nav-link" href="/animal.php?id=<?=(int)$item['animal_id']?>">Ver ficha do animal</a><a class="nav-link" href="/ocorrencias.php?editar=<?=(int)$item['id']?>#form-ocorrencia">Editar</a></div></article><?php endforeach;?></div><?php endif;?></section>
<p class="ficha-link"><a class="nav-link" href="/">Voltar ao início</a></p></main><script>if('serviceWorker' in navigator)navigator.serviceWorker.register('/sw.js').catch(()=>{});</script><script defer src="/assets/js/app-shell.js"></script></body></html>
