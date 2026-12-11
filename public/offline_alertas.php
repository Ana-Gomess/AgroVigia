<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#173d2e">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="stylesheet" href="/assets/css/style.css">
    <title>Alertas | VisãoPecuária</title>
    <style>
        .offline-dados { display: grid; gap: 1rem; }
        .comparar-alerta { margin-top: 1.25rem; }
        .comparar-foto { width: min(100%, 320px); }
        .comparar-foto[hidden] { display: none; }
    </style>
    <script defer src="/assets/js/comparar_alerta.js"></script>
    <script defer src="/assets/js/alertas_offline.js"></script>
</head>
<body>
<header class="topo">
    <div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuária</a></div>
</header>
<main class="container cadastro">
    <p class="sobretitulo">ALERTAS · SEM INTERNET</p>
    <h1>Alertas</h1>
    <p class="introducao">Mesmo sem internet: ficha do boi do alerta, foto e vídeo do que a IA achou de estranho, e comparação com a foto que você tirar no pasto. A sincronização é automática quando a conexão volta.</p>
    <p id="offline-cache-status" class="mensagem" role="status">Lendo os alertas armazenados…</p>
    <section id="lista-alertas-offline" class="offline-dados"></section>
    <p class="ficha-link"><a class="nav-link" href="/alertas.php">Abrir Alertas</a> · <a class="nav-link" href="/">Início</a></p>
</main>
<script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});</script>
<script defer src="/assets/js/app-shell.js"></script></body>
</html>
