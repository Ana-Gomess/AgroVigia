<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#173d2e">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="stylesheet" href="/assets/css/style.css">
    <title>Alertas baixados | AgroVigia</title>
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
    <div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">A</span> AgroVigia</a></div>
</header>
<main class="container cadastro">
    <h1>Alertas baixados</h1>
    <p class="introducao">Abra um alerta para consultar a ficha e comparar uma foto com as referências salvas no aparelho.</p>
    <p id="offline-cache-status" class="mensagem" role="status">Lendo os alertas armazenados…</p>
    <section id="lista-alertas-offline" class="offline-dados"></section>
    <p class="ficha-link"><a class="nav-link" href="/alertas.php">Voltar aos alertas online</a></p>
</main>
<script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});</script>
<script defer src="/assets/js/app-shell.js"></script></body>
</html>
