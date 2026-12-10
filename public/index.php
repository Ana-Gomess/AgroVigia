<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/database.php';

$totalRebanho = null;
$animaisCadastrados = null;
$ocorrenciasPendentes = null;
$erroBanco = false;
try {
    $pdo = banco();
    $total = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'total_rebanho'")->fetchColumn();
    $totalRebanho = $total === false ? null : (int) $total;
    $animaisCadastrados = (int) $pdo->query('SELECT COUNT(*) FROM animais')->fetchColumn();
    $ocorrenciasPendentes = (int) $pdo->query("SELECT
        (SELECT COUNT(*) FROM ocorrencias WHERE status = 'Pendente') +
        (SELECT COUNT(*) FROM alertas_camera WHERE status = 'Pendente') +
        (SELECT COUNT(*) FROM alertas_sinteticos WHERE status = 'Pendente')")->fetchColumn();
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $erroBanco = true;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173d2e">
    <title>AgroVigia | Início</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topo">
    <div class="container topo-interno">
        <a class="marca" href="/" aria-label="AgroVigia, página inicial"><span class="marca-icone">A</span> AgroVigia</a>
    </div>
</header>
<main class="container">
    <section class="painel-inicio" aria-labelledby="titulo-painel">
        <p class="sobretitulo">VISÃO GERAL</p>
        <h1 id="titulo-painel">Painel do rebanho</h1>
        <p class="introducao">Acompanhe os registros da propriedade e acesse as ferramentas do AgroVigia.</p>
        <?php if ($erroBanco): ?>
            <div class="mensagem erro" role="alert">Não foi possível carregar os dados do painel. Verifique o acesso ao banco de dados e tente novamente.</div>
        <?php else: ?>
        <div class="resumo-grade">
            <article class="resumo-cartao">
                <h2>Total do rebanho</h2>
                <p class="resumo-valor"><?= $totalRebanho === null ? 'Não informado' : number_format($totalRebanho, 0, ',', '.') ?></p>
                <p class="resumo-descricao">Quantidade informada pelo produtor.</p>
                <a class="nav-link" href="/rebanho.php"><?= $totalRebanho === null ? 'Informar total' : 'Atualizar total' ?></a>
            </article>
            <article class="resumo-cartao">
                <h2>Animais cadastrados</h2>
                <p class="resumo-valor"><?= number_format($animaisCadastrados, 0, ',', '.') ?></p>
                <p class="resumo-descricao">Fichas individuais registradas.</p>
                <a class="nav-link" href="/animais.php">Ver animais</a>
            </article>
            <article class="resumo-cartao">
                <h2>Alertas pendentes</h2>
                <p class="resumo-valor"><?= number_format($ocorrenciasPendentes, 0, ',', '.') ?></p>
                <p class="resumo-descricao">Ocorrências e imagens aguardando conferência.</p>
                <a class="nav-link" href="/alertas.php">Ver alertas</a>
            </article>
        </div>
        <?php endif; ?>
    </section>
</main>
<script defer src="/assets/js/app-shell.js"></script></body>
</html>
