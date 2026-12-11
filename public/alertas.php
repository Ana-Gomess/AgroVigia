<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$mensagem = $_SESSION['alertas_sucesso'] ?? null;
unset($_SESSION['alertas_sucesso']);
$erro = null;
try { $pdo = banco(); }
catch (Throwable $ex) { error_log('VisãoPecuária alertas: ' . $ex->getMessage()); http_response_code(500); $erro = 'Não foi possível carregar os alertas. Tente novamente.'; }
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#173d2e"><link rel="manifest" href="/manifest.webmanifest"><title>Alertas de saúde | VisãoPecuária</title><link rel="stylesheet" href="/assets/css/style.css"><script defer src="/assets/js/notificacoes.js"></script><script defer src="/assets/js/comparar_alerta.js"></script><script defer src="/assets/js/alertas_offline.js"></script></head><body>
<header class="topo"><div class="container topo-interno"><a class="marca" href="/">VisãoPecuária</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">ACOMPANHAMENTO DO REBANHO</p><h1>Alertas de saúde</h1><p class="introducao">Veja o animal associado ao sinal de saúde e a imagem correspondente.</p>
<div class="aviso">A aba reúne os cenários de ferimento e imagem térmica da demonstração. A contagem de bovinos aparece na simulação da câmera, mas não cria alertas. As associações de imagem e animal desta apresentação são pré-configuradas; não são confirmação de identidade nem diagnóstico real.</div>
<?php if ($mensagem): ?><div class="mensagem sucesso" role="status"><?=e($mensagem)?></div><?php endif; ?>
<?php if ($erro): ?><div class="mensagem erro" role="alert"><?=e($erro)?></div><?php else: ?>
<section class="painel" id="alertas-offline"><h2>Alertas neste aparelho — funciona offline</h2><p class="ajuda">Com conexão, os alertas de saúde demonstrativos, a imagem associada e a ficha do animal são baixados para este aparelho. Depois, você pode abrir o alerta offline e consultar o arquivo.</p><div id="offline-sync-status" class="mensagem" role="status" aria-live="polite">Sincronizando alertas de saúde…</div><p id="offline-cache-status" class="mensagem" role="status">Lendo os alertas salvos neste aparelho…</p><section id="lista-alertas-offline" class="offline-dados"></section></section>
<section class="painel notificacoes-painel"><h2>Avisos neste celular</h2><p class="ajuda">Ative os avisos de alertas de saúde enquanto o VisãoPecuária estiver aberto neste dispositivo.</p><button type="button" id="ativar-notificacoes">Ativar avisos neste dispositivo</button><div id="estado-notificacoes" class="mensagem" role="status" aria-live="polite">Os avisos estão desativados.</div></section>
<?php require dirname(__DIR__) . '/src/alertas_sinteticos_view.php'; ?>
<?php endif; ?>
<p class="ficha-link"><a class="nav-link" href="/saude_simulada.php">Abrir demonstração de saúde</a> · <a class="nav-link" href="/ocorrencias.php">Ver registros de manejo</a></p></main>
<script>if('serviceWorker' in navigator)navigator.serviceWorker.register('/sw.js').catch(()=>{});</script><script defer src="/assets/js/app-shell.js"></script></body></html>
