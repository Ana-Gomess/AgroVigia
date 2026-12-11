<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/database.php';

function fmt(int $n): string { return number_format($n, 0, ',', '.'); }

$totalRebanho = null;
$animaisCadastrados = 0;
$animaisComFoto = 0;
$ocorrenciasPendentes = 0;
$totalManejos = 0;
$totalSetores = 0;
$localPropriedade = '';
$erroBanco = false;

try {
    $pdo = banco();
    $total = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'total_rebanho'")->fetchColumn();
    $totalRebanho = $total === false ? null : (int) $total;
    $animaisCadastrados = (int) $pdo->query('SELECT COUNT(*) FROM animais')->fetchColumn();
    $animaisComFoto = (int) $pdo->query('SELECT COUNT(DISTINCT animal_id) FROM fotos_referencia')->fetchColumn();
    $totalManejos = (int) $pdo->query('SELECT COUNT(*) FROM manejos')->fetchColumn();
    $totalSetores = (int) $pdo->query('SELECT COUNT(*) FROM setores')->fetchColumn();
    $ocorrenciasPendentes = (int) $pdo->query("SELECT COUNT(*) FROM alertas_sinteticos WHERE status = 'Pendente' AND arquivo_demo IS NOT NULL")->fetchColumn();
    $propriedade = $pdo->query('SELECT nome, municipio, estado FROM propriedade WHERE id = 1')->fetch();
    if ($propriedade) {
        $localPropriedade = trim(
            $propriedade['nome'] .
            ($propriedade['municipio'] ? ' · ' . $propriedade['municipio'] : '') .
            ($propriedade['estado'] ? '/' . $propriedade['estado'] : '')
        );
    }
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
    <meta name="theme-color" content="#f8faf6">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/icon-192.png">
    <link rel="apple-touch-icon" href="/assets/icon-180.png">
    <title>VisãoPecuária | Visão geral</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="home-reference">
<header class="topo"><div class="container topo-interno"><a class="marca" href="/">VisãoPecuária</a></div></header>
<main class="container ref-dashboard">
  <div class="ref-main">
    <div class="ref-heading">
      <div><p class="ref-eyebrow">VISÃO GERAL</p><h1>Visão da propriedade</h1></div>
      <a href="/propriedade.php" class="ref-heading-link"><?= $localPropriedade !== '' ? htmlspecialchars($localPropriedade, ENT_QUOTES, 'UTF-8') : 'Cadastrar propriedade' ?> <span aria-hidden="true">↗</span></a>
    </div>
    <?php if ($erroBanco): ?>
      <div class="mensagem erro" role="alert">Não foi possível carregar os dados do painel. Verifique o banco de dados.</div>
    <?php else: ?>
    <div class="ref-photo-grid">
      <a class="ref-photo-card" href="/animais.php" style="--card-img:url('/assets/cards/card1.jpg')">
        <span class="ref-photo-badge"><?= fmt($animaisCadastrados) ?> cadastrado<?= $animaisCadastrados === 1 ? '' : 's' ?></span>
        <span class="ref-photo-arrow" aria-hidden="true">↗</span>
        <span class="ref-photo-copy"><strong>Animais</strong><small>Fichas, fotos e histórico de manejo</small></span>
      </a>
      <a class="ref-photo-card" href="/propriedade.php" style="--card-img:url('/assets/cards/card2.jpg')">
        <span class="ref-photo-badge"><?= fmt($totalSetores) ?> setor<?= $totalSetores === 1 ? '' : 'es' ?></span>
        <span class="ref-photo-arrow" aria-hidden="true">↗</span>
        <span class="ref-photo-copy"><strong>Propriedade</strong><small>Setores, câmeras e imagens</small></span>
      </a>
      <a class="ref-photo-card" href="/alertas.php" style="--card-img:url('/assets/cards/card3.jpg')">
        <span class="ref-photo-badge <?= $ocorrenciasPendentes > 0 ? 'ref-badge-alert' : '' ?>"><?= fmt($ocorrenciasPendentes) ?> pendente<?= $ocorrenciasPendentes === 1 ? '' : 's' ?></span>
        <span class="ref-photo-arrow" aria-hidden="true">↗</span>
        <span class="ref-photo-copy"><strong>Alertas</strong><small>Imagens e ocorrências para conferir</small></span>
      </a>
    </div>
    <div class="ref-notice">
      <div><strong>Seu rebanho em um lugar</strong><p><?= $totalRebanho === null ? 'Informe o total do rebanho para acompanhar a cobertura das fichas.' : fmt($animaisCadastrados) . ' ficha(s) de ' . fmt($totalRebanho) . ' animal(is) informado(s) no rebanho.' ?></p></div>
      <a href="<?= $totalRebanho === null ? '/rebanho.php' : '/animais.php' ?>"><?= $totalRebanho === null ? 'Informar total' : 'Ver animais' ?> <span aria-hidden="true">↗</span></a>
    </div>
    <div class="ref-bottom-grid">
      <section class="ref-chart" aria-labelledby="ref-chart-title">
        <div class="ref-section-top"><h2 id="ref-chart-title">Quantidade de alertas</h2><span>Exemplo de 7 dias</span></div>
        <div class="ref-chart-plot" role="img" aria-label="Dados fictícios de quantidade de alertas por dia: segunda 1, terça 0, quarta 2, quinta 0, sexta 1, sábado 1, domingo 0.">
          <?php foreach ([['Seg',1],['Ter',0],['Qua',2],['Qui',0],['Sex',1],['Sáb',1],['Dom',0]] as [$dia,$valor]): ?>
            <div class="ref-chart-col"><span class="ref-chart-value"><?= $valor ?></span><span class="ref-chart-bar" style="--bar:<?= $valor ?>"></span><span class="ref-chart-day"><?= $dia ?></span></div>
          <?php endforeach; ?>
        </div>
        <p class="ref-chart-note">Dados fictícios para demonstrar a visualização. Não representam uma contagem feita pela IA.</p>
      </section>
      <section class="ref-activity" aria-labelledby="ref-activity-title">
        <div class="ref-section-top"><h2 id="ref-activity-title">Registros do sistema</h2><a href="/ocorrencias.php">Ver manejo ↗</a></div>
        <a href="/rebanho.php" class="ref-activity-row"><span><strong>Total informado</strong><small>Quantidade declarada pelo produtor</small></span><b><?= $totalRebanho === null ? '—' : fmt($totalRebanho) ?></b></a>
        <a href="/animais.php" class="ref-activity-row"><span><strong>Fichas de animais</strong><small><?= fmt($animaisComFoto) ?> com foto de referência</small></span><b><?= fmt($animaisCadastrados) ?></b></a>
        <a href="/ocorrencias.php" class="ref-activity-row"><span><strong>Manejos registrados</strong><small>Vacinas, tratamentos e pesagens</small></span><b><?= fmt($totalManejos) ?></b></a>
      </section>
    </div>
    <?php endif; ?>
  </div>
  <aside class="ref-side" aria-label="Resumo e ações">
    <div class="ref-side-top"><span class="ref-side-symbol" aria-hidden="true">✳</span><strong>VisãoPecuária</strong></div>
    <div class="ref-side-content">
      <p class="ref-side-kicker">ACOMPANHAMENTO</p>
      <h2><?= $erroBanco ? 'Dados indisponíveis' : ($ocorrenciasPendentes > 0 ? fmt($ocorrenciasPendentes) . ' alerta(s) pendente(s)' : 'Rebanho em acompanhamento') ?></h2>
      <p><?= $erroBanco ? 'Confira a conexão com o banco de dados.' : ($ocorrenciasPendentes > 0 ? 'Há registros aguardando conferência na área de alertas.' : 'Nenhum alerta pendente no momento. Acompanhe as fichas e os registros de manejo.') ?></p>
      <div class="ref-side-divider"></div>
      <h3>Resumo atual</h3>
      <div class="ref-side-stat"><span>Animais cadastrados</span><b><?= fmt($animaisCadastrados) ?></b></div>
      <div class="ref-side-stat"><span>Alertas pendentes</span><b><?= fmt($ocorrenciasPendentes) ?></b></div>
      <div class="ref-side-stat"><span>Setores cadastrados</span><b><?= fmt($totalSetores) ?></b></div>
      <div class="ref-side-divider"></div>
      <h3>Acessar</h3>
      <a class="ref-side-action ref-side-primary" href="/alertas.php">Abrir alertas <span aria-hidden="true">↗</span></a>
      <a class="ref-side-action" href="/camera_simulada.php">Câmera simulada <span aria-hidden="true">↗</span></a>
      <a class="ref-side-action" href="/identificacao.php">Identificação experimental <span aria-hidden="true">↗</span></a>
      <p class="ref-side-foot">As análises de IA são experimentais e pedem conferência humana.</p>
    </div>
  </aside>
</main>
<script defer src="/assets/js/app-shell.js"></script>
</body>
</html>
