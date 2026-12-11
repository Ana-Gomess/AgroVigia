<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';
require_once dirname(__DIR__) . '/src/demo_saude.php';

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$erro = null;
$mensagem = $_SESSION['saude_demo_msg'] ?? null;
unset($_SESSION['saude_demo_msg']);
try {
    $pdo = banco();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) throw new RuntimeException('A sessão expirou. Atualize a página.');
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'processar') {
            $novos = gerarAlertasDemoSaude($pdo);
            $_SESSION['alertas_sucesso'] = $novos > 0
                ? $novos . ' alerta(s) de demonstração criado(s) para as imagens associadas aos animais.'
                : 'Os quatro alertas já estavam pendentes. Abra Alertas para conferi-los.';
            header('Location: /alertas.php', true, 303);
            exit;
        }
        if ($acao === 'verificar') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $st = $pdo->prepare("UPDATE alertas_sinteticos SET status='Verificada' WHERE id=? AND arquivo_demo IS NOT NULL");
            $st->execute([$id ?: 0]);
            $_SESSION['alertas_sucesso'] = 'Alerta de demonstração marcado como verificado.';
            header('Location: /alertas.php', true, 303);
            exit;
        }
        throw new RuntimeException('Ação inválida.');
    }
    $cenarios = cenariosDemoSaude($pdo);
} catch (Throwable $ex) {
    error_log('VisãoPecuária saúde demonstrativa: ' . $ex->getMessage());
    $erro = $ex instanceof RuntimeException ? $ex->getMessage() : 'Não foi possível carregar os cenários de demonstração.';
    $cenarios ??= [];
}
?>
<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#173d2e"><title>Saúde demonstrativa | VisãoPecuária</title><link rel="stylesheet" href="/assets/css/style.css"></head>
<body><header class="topo"><div class="container topo-interno"><a class="marca" href="/">VisãoPecuária</a><a class="nav-link" href="/alertas.php">Alertas</a></div></header>
<main class="container cadastro"><p class="sobretitulo">DEMONSTRAÇÃO DE SAÚDE</p><h1>Imagens associadas ao rebanho</h1>
<p class="introducao">Estas quatro imagens ilustram como um alerta pode relacionar o sinal observado a uma ficha de animal.</p>
<div class="aviso"><strong>Associação pré-configurada para apresentação:</strong> ferida_1 e termica_1 ficam ligadas a vaca_008; ferida_2 fica ligada a vaca_001; termica_2 fica ligada a vaca_004. Esta demonstração não faz reidentificação visual nem diagnóstico real. As imagens térmicas são ilustrações sem leitura de temperatura.</div>
<?php if ($erro): ?><div class="mensagem erro" role="alert"><?=e($erro)?></div><?php endif; ?>
<?php if ($mensagem): ?><div class="mensagem sucesso" role="status"><?=e($mensagem)?></div><?php endif; ?>
<section class="painel"><h2>Cenários de câmera</h2><div class="demo-midia-grade">
<?php foreach ($cenarios as $c): ?>
<figure><img src="/assets/demo/<?=e($c['arquivo'])?>" alt="<?=e($c['rotulo'])?> associada a <?=e($c['animal'])?>" loading="lazy"><figcaption><strong><?=e($c['arquivo'])?></strong><br><?=e($c['rotulo'])?><br>Animal associado: <?=e($c['animal_nome'])?> (<?=e($c['animal'])?>)</figcaption></figure>
<?php endforeach; ?>
</div>
<form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="processar"><button type="submit" <?=$erro || count($cenarios) !== 4 ? 'disabled' : ''?>>Simular análise das quatro imagens e criar alertas</button></form>
<p class="ajuda">O botão cria alertas demonstrativos usando as associações acima. A contagem de bovinos do vídeo continua separada e nunca cria alerta por si só.</p></section>
<p><a class="nav-link" href="/alertas.php">Abrir alertas de saúde</a></p></main><script defer src="/assets/js/app-shell.js"></script></body></html>
