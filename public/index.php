<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/database.php';

function fmt(int $n): string { return number_format($n, 0, ',', '.'); }

$totalRebanho = null;
$animaisCadastrados = 0;
$animaisComFoto = 0;
$fotosReferencia = 0;
$ocorrenciasPendentes = 0;
$totalOcorrencias = 0;
$manejos = ['Vacinação' => 0, 'Tratamento' => 0, 'Pesagem' => 0];
$setores = [];
$totalSetores = 0;
$totalCameras = 0;
$propriedade = null;
$ultimaPendencia = null;
$recentesAnimais = [];
$atividade7 = array_fill(0, 7, 0);
$pendencias7 = array_fill(0, 7, 0);
$erroBanco = false;

try {
    $pdo = banco();

    $total = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'total_rebanho'")->fetchColumn();
    $totalRebanho = $total === false ? null : (int) $total;
    $animaisCadastrados = (int) $pdo->query('SELECT COUNT(*) FROM animais')->fetchColumn();
    $animaisComFoto = (int) $pdo->query('SELECT COUNT(DISTINCT animal_id) FROM fotos_referencia')->fetchColumn();
    $fotosReferencia = (int) $pdo->query('SELECT COUNT(*) FROM fotos_referencia')->fetchColumn();
    $totalOcorrencias = (int) $pdo->query('SELECT COUNT(*) FROM ocorrencias')->fetchColumn();
    $ocorrenciasPendentes = (int) $pdo->query("SELECT
        (SELECT COUNT(*) FROM ocorrencias WHERE status = 'Pendente') +
        (SELECT COUNT(*) FROM alertas_camera WHERE status = 'Pendente') +
        (SELECT COUNT(*) FROM alertas_sinteticos WHERE status = 'Pendente')")->fetchColumn();

    foreach ($pdo->query('SELECT tipo, COUNT(*) AS total FROM manejos GROUP BY tipo')->fetchAll() as $linha) {
        if (isset($manejos[$linha['tipo']])) $manejos[$linha['tipo']] = (int) $linha['total'];
    }

    $totalSetores = (int) $pdo->query('SELECT COUNT(*) FROM setores')->fetchColumn();
    $totalCameras = (int) $pdo->query('SELECT COUNT(*) FROM cameras')->fetchColumn();
    $setores = $pdo->query('SELECT s.nome,
            COUNT(DISTINCT c.id) AS cameras,
            COUNT(DISTINCT ic.id) AS imagens
        FROM setores s
        LEFT JOIN cameras c ON c.setor_id = s.id
        LEFT JOIN imagens_cameras ic ON ic.setor_id = s.id
        GROUP BY s.id
        ORDER BY imagens DESC, cameras DESC, s.nome ASC
        LIMIT 5')->fetchAll();

    $prop = $pdo->query('SELECT nome, municipio, estado FROM propriedade WHERE id = 1')->fetch();
    $propriedade = $prop ?: null;

    $ultimaPendencia = $pdo->query("SELECT o.tipo, o.descricao, a.identificacao
        FROM ocorrencias o JOIN animais a ON a.id = o.animal_id
        WHERE o.status = 'Pendente' ORDER BY o.id DESC LIMIT 1")->fetch() ?: null;

    $recentesAnimais = $pdo->query('SELECT nome, identificacao FROM animais ORDER BY id DESC LIMIT 3')->fetchAll();

    // Barrinhas dos últimos 7 dias (ocorrências registradas e pendências criadas).
    $hoje = new DateTimeImmutable('today');
    $diaParaIndice = static function (string $dia) use ($hoje): ?int {
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $dia);
        if (!$data) return null;
        $diff = (int) $hoje->diff($data)->format('%a');
        return ($data <= $hoje && $diff <= 6) ? 6 - $diff : null;
    };
    foreach ($pdo->query("SELECT substr(criado_em, 1, 10) AS dia, COUNT(*) AS total FROM ocorrencias
            WHERE date(criado_em) >= date('now', '-6 days') GROUP BY dia")->fetchAll() as $linha) {
        $i = $diaParaIndice($linha['dia']);
        if ($i !== null) $atividade7[$i] = (int) $linha['total'];
    }
    foreach (["SELECT substr(criado_em, 1, 10) AS dia, COUNT(*) AS total FROM ocorrencias WHERE status = 'Pendente'",
              "SELECT substr(criado_em, 1, 10) AS dia, COUNT(*) AS total FROM alertas_camera WHERE status = 'Pendente'",
              "SELECT substr(criado_em, 1, 10) AS dia, COUNT(*) AS total FROM alertas_sinteticos WHERE status = 'Pendente'"] as $sql) {
        foreach ($pdo->query($sql . " AND date(criado_em) >= date('now', '-6 days') GROUP BY dia")->fetchAll() as $linha) {
            $i = $diaParaIndice($linha['dia']);
            if ($i !== null) $pendencias7[$i] += (int) $linha['total'];
        }
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $erroBanco = true;
}

$cobertura = ($totalRebanho !== null && $totalRebanho > 0)
    ? (int) round(min(100, $animaisCadastrados / $totalRebanho * 100)) : 0;
$totalManejos = array_sum($manejos);
$pctIndice = $totalOcorrencias > 0
    ? (int) round(min(100, $ocorrenciasPendentes / max($totalOcorrencias, $ocorrenciasPendentes) * 100)) : 0;
$pctFotos = $animaisCadastrados > 0
    ? (int) round(min(100, $animaisComFoto / $animaisCadastrados * 100)) : 0;
$topSetor = $setores[0] ?? null;
$localPropriedade = $propriedade
    ? trim(($propriedade['nome'] ?? '') . ($propriedade['municipio'] ? ' · ' . $propriedade['municipio'] : '') . ($propriedade['estado'] ? '/' . $propriedade['estado'] : ''), ' ·')
    : '';

function barras(array $valores): string {
    $maximo = max($valores ?: [0]);
    $html = '';
    foreach ($valores as $valor) {
        $altura = $maximo > 0 ? max(10, (int) round($valor / $maximo * 100)) : 12;
        $html .= '<i style="--h:' . $altura . '" title="' . fmt((int) $valor) . '"></i>';
    }
    return $html;
}
function anel(int $pct): float { return round(163.36 * $pct / 100, 1); }

$folha = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 4 13c0-5 4-9 10-9 3 0 6 1 6 1s0 4-1 7c-1.5 4.5-5 8-8 8Z"/><path d="M4 21c4-6 8-10 13-12"/></svg>';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#06231e">
    <title>VisãoPecuaria | Painel do rebanho</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topo">
    <div class="container topo-interno">
        <a class="marca" href="/" aria-label="VisãoPecuaria, página inicial"><span class="marca-icone"><?= $folha ?></span> VisãoPecuaria</a>
    </div>
</header>
<main class="container">
    <section class="painel-inicio" aria-labelledby="titulo-painel">
        <div class="dash-topo">
            <div>
                <p class="sobretitulo">Visão geral<?= $localPropriedade !== '' ? ' · ' . htmlspecialchars($localPropriedade, ENT_QUOTES, 'UTF-8') : '' ?></p>
                <h1 id="titulo-painel">Painel do rebanho</h1>
                <p class="introducao">Acompanhe os registros da propriedade e acesse as ferramentas do VisãoPecuaria.</p>
            </div>
            <a class="botao-preto" href="/animais.php">+ Novo animal</a>
        </div>

        <?php if ($erroBanco): ?>
            <div class="mensagem erro" role="alert" style="margin-top:22px">Não foi possível carregar os dados do painel. Verifique o acesso ao banco de dados e tente novamente.</div>
        <?php else: ?>

        <!-- Linha 1: indicadores -->
        <div class="dash-grade kpi-grade">
            <a class="kpi-cartao" href="/rebanho.php" aria-label="Total do rebanho: atualizar total informado">
                <span class="kpi-label">Total do rebanho</span>
                <span class="kpi-valor-row">
                    <span>
                        <span class="kpi-valor"><?= $totalRebanho === null ? '—' : fmt($totalRebanho) ?></span><br>
                        <span class="kpi-delta<?= $totalRebanho === null ? ' zerado' : '' ?>"><?= $totalRebanho === null ? 'Informe o total' : $cobertura . '% com ficha' ?></span>
                    </span>
                    <span class="spark" title="Ocorrências registradas nos últimos 7 dias"><?= barras($atividade7) ?></span>
                </span>
            </a>

            <a class="kpi-cartao" href="/animais.php" aria-label="Animais cadastrados: ver fichas">
                <span class="kpi-label">Animais cadastrados</span>
                <span class="kpi-valor-row">
                    <span>
                        <span class="kpi-valor"><?= fmt($animaisCadastrados) ?></span><br>
                        <span class="kpi-delta"><?= fmt($animaisComFoto) ?> com foto</span>
                    </span>
                    <span class="spark" title="Ocorrências registradas nos últimos 7 dias"><?= barras($atividade7) ?></span>
                </span>
            </a>

            <a class="kpi-cartao" href="/alertas.php" aria-label="Alertas pendentes: conferir alertas">
                <span class="kpi-label">Alertas pendentes</span>
                <span class="kpi-valor-row">
                    <span>
                        <span class="kpi-valor"><?= fmt($ocorrenciasPendentes) ?></span><br>
                        <span class="kpi-delta<?= $ocorrenciasPendentes > 0 ? ' alerta' : ' zerado' ?>"><?= $ocorrenciasPendentes > 0 ? 'Aguardando conferência' : 'Nenhuma pendência' ?></span>
                    </span>
                    <span class="spark alerta<?= array_sum($pendencias7) === 0 ? ' zerado' : '' ?>" title="Pendências criadas nos últimos 7 dias"><?= barras($pendencias7) ?></span>
                </span>
            </a>
        </div>

        <!-- Linha 2: cobertura, manejos e setores -->
        <div class="dash-grade dash-meio">
            <article class="dash-cartao gauge-cartao">
                <h2>Cobertura do rebanho</h2>
                <?php if ($totalRebanho === null || $totalRebanho === 0): ?>
                    <p class="gauge-valor">—</p>
                    <p class="dash-subtitulo">Informe o total do rebanho para medir quantas fichas individuais já foram cadastradas.</p>
                    <svg class="gauge-svg" viewBox="0 0 180 100" aria-hidden="true">
                        <path class="gauge-trilho-vazio" d="M20 92 A70 70 0 0 1 160 92" fill="none" stroke-width="17"/>
                    </svg>
                    <p class="gauge-legenda"><?= fmt($animaisCadastrados) ?> ficha(s) cadastrada(s) · <a class="nav-link" href="/rebanho.php">informar total</a></p>
                <?php else: ?>
                    <p class="gauge-valor"><?= $cobertura ?><small>%</small></p>
                    <svg class="gauge-svg" viewBox="0 0 180 100" role="img" aria-label="Medidor: <?= $cobertura ?>% do rebanho com ficha individual">
                        <path class="gauge-fundo" d="M20 92 A70 70 0 0 1 160 92" fill="none" stroke-width="17"/>
                        <path class="gauge-frente" d="M20 92 A70 70 0 0 1 160 92" fill="none" stroke-width="17"
                              stroke-dasharray="<?= round(219.9 * $cobertura / 100, 1) ?> 219.9"/>
                    </svg>
                    <p class="gauge-legenda"><strong><?= fmt($animaisCadastrados) ?></strong> de <?= fmt($totalRebanho) ?> cabeças com ficha</p>
                <?php endif; ?>
            </article>

            <article class="dash-cartao manejo-cartao">
                <h2>Manejos registrados</h2>
                <p class="manejo-total"><?= fmt($totalManejos) ?><?php if ($totalManejos > 0): ?> <small>registros</small><?php endif; ?></p>
                <?php if ($totalManejos === 0): ?>
                    <p class="dash-subtitulo">Nenhuma vacinação, tratamento ou pesagem registrada ainda. Os registros aparecem aqui e na ficha de cada animal.</p>
                <?php else: ?>
                    <div class="manejo-linhas">
                        <?php foreach ($manejos as $tipo => $qtd): ?>
                            <div class="manejo-linha"><span class="manejo-ponto" aria-hidden="true"></span><?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?><b><?= fmt($qtd) ?></b><span class="pct"><?= $totalManejos > 0 ? (int) round($qtd / $totalManejos * 100) : 0 ?>%</span></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <a class="botao-detalhes" href="/ocorrencias.php">Ver detalhes</a>
            </article>

            <article class="dash-cartao setores-cartao">
                <h2>Setores e câmeras</h2>
                <p class="dash-subtitulo">Imagens importadas por setor da propriedade.</p>
                <?php if (!$setores): ?>
                    <div class="mapa-vazio" style="margin-top:16px">
                        <span>Nenhum setor cadastrado ainda.</span>
                        <span>Cadastre os pastos e o curral para organizar as imagens das câmeras.</span>
                        <a class="nav-link" href="/propriedade.php#setores">Cadastrar setor</a>
                    </div>
                <?php else: ?>
                    <div class="setores-corpo">
                        <div>
                            <div class="setor-lista">
                                <?php foreach ($setores as $s): ?>
                                    <div class="setor-item">
                                        <span class="manejo-ponto" aria-hidden="true"></span>
                                        <b><?= htmlspecialchars($s['nome'], ENT_QUOTES, 'UTF-8') ?></b>
                                        <span><?= fmt((int) $s['imagens']) ?> imagem<?= (int) $s['imagens'] === 1 ? '' : 's' ?> · <?= fmt((int) $s['cameras']) ?> câmera<?= (int) $s['cameras'] === 1 ? '' : 's' ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="setor-rodape"><?= fmt($totalSetores) ?> setor<?= $totalSetores === 1 ? '' : 'es' ?> · <?= fmt($totalCameras) ?> câmera<?= $totalCameras === 1 ? '' : 's' ?> — <a href="/propriedade.php">gerenciar</a></p>
                        </div>
                        <div class="mapa-wrap" role="img" aria-label="Mapa ilustrativo dos setores; setor em destaque: <?= htmlspecialchars($topSetor['nome'], ENT_QUOTES, 'UTF-8') ?>">
                            <svg class="mapa-svg" viewBox="0 0 320 200" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                                <rect width="320" height="200" rx="14" fill="#e9f0e8"/>
                                <path d="M6 22 L118 8 L150 66 L70 96 L8 78 Z" fill="#cfe3cf"/>
                                <path d="M118 8 L232 4 L252 54 L150 66 Z" fill="#dcebd8"/>
                                <path d="M252 54 L314 30 L318 92 L238 104 L226 72 Z" fill="#f0b18a"/>
                                <path d="M226 72 L254 84 L240 126 L196 112 Z" fill="#ee7a3f"/>
                                <path d="M70 96 L150 66 L196 112 L150 158 L60 150 Z" fill="#bcd8bd"/>
                                <path d="M8 78 L70 96 L60 150 L6 142 Z" fill="#dcebd8"/>
                                <path d="M150 158 L196 112 L240 126 L232 190 L140 196 Z" fill="#cfe3cf"/>
                                <path d="M240 126 L300 118 L316 160 L260 196 L232 190 Z" fill="#e2efe0"/>
                                <path d="M238 104 L318 92 L314 140 L300 118 L240 126 Z" fill="#f6cdb0"/>
                                <path d="M-4 168 C60 150 120 178 180 162 C230 150 280 168 326 156" fill="none" stroke="#a9cde0" stroke-width="7" stroke-linecap="round" opacity=".75"/>
                                <circle cx="92" cy="52" r="5" fill="#fff" stroke="#14563b" stroke-width="2.5"/>
                                <circle cx="172" cy="92" r="5" fill="#fff" stroke="#14563b" stroke-width="2.5"/>
                                <circle cx="262" cy="78" r="5" fill="#fff" stroke="#b34a12" stroke-width="2.5"/>
                                <circle cx="126" cy="138" r="5" fill="#fff" stroke="#14563b" stroke-width="2.5"/>
                            </svg>
                            <?php if ($topSetor && (int) $topSetor['imagens'] > 0): ?>
                                <div class="mapa-chip">
                                    <span><strong><?= htmlspecialchars($topSetor['nome'], ENT_QUOTES, 'UTF-8') ?></strong><small>Mais imagens importadas</small></span>
                                    <span class="mapa-chip-valor"><?= fmt((int) $topSetor['imagens']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </article>
        </div>

        <!-- Linha 3: pendências, fotos e análise por IA -->
        <div class="dash-grade dash-baixo">
            <div class="baixo-esquerda">
                <a class="indice-escuro" href="/alertas.php" aria-label="Índice de pendências: <?= fmt($ocorrenciasPendentes) ?>. Abrir alertas">
                    <span class="anel-wrap" aria-hidden="true">
                        <svg width="64" height="64" viewBox="0 0 64 64">
                            <circle class="anel-fundo" cx="32" cy="32" r="26" fill="none" stroke-width="6"/>
                            <?php if ($pctIndice > 0): ?><circle class="anel-frente-laranja" cx="32" cy="32" r="26" fill="none" stroke-width="6" stroke-linecap="round"
                                    stroke-dasharray="<?= anel($pctIndice) ?> 163.4" transform="rotate(-90 32 32)"/><?php endif; ?>
                        </svg>
                        <span class="anel-valor"><?= $ocorrenciasPendentes > 99 ? '99+' : fmt($ocorrenciasPendentes) ?></span>
                    </span>
                    <span>
                        <h2>Índice de pendências</h2>
                        <p><?= $ocorrenciasPendentes > 0
                            ? 'Aguardando conferência humana' . ($ultimaPendencia ? ' · última: ' . htmlspecialchars($ultimaPendencia['tipo'], ENT_QUOTES, 'UTF-8') . ' de ' . htmlspecialchars($ultimaPendencia['identificacao'], ENT_QUOTES, 'UTF-8') : '')
                            : 'Nenhuma ocorrência ou alerta aguardando conferência' ?></p>
                    </span>
                    <span class="indice-seta" aria-hidden="true">→</span>
                </a>

                <a class="nivel-clara" href="/identificacao.php" aria-label="Animais com foto: <?= fmt($animaisComFoto) ?>. Comparar fotos">
                    <span class="anel-wrap" aria-hidden="true">
                        <svg width="64" height="64" viewBox="0 0 64 64">
                            <circle class="anel-fundo" cx="32" cy="32" r="26" fill="none" stroke-width="6"/>
                            <?php if ($pctFotos > 0): ?><circle class="anel-frente-verde" cx="32" cy="32" r="26" fill="none" stroke-width="6" stroke-linecap="round"
                                    stroke-dasharray="<?= anel($pctFotos) ?> 163.4" transform="rotate(-90 32 32)"/><?php endif; ?>
                        </svg>
                        <span class="anel-valor"><?= $animaisCadastrados > 0 ? $pctFotos . '%' : fmt($animaisComFoto) ?></span>
                    </span>
                    <span>
                        <h2>Animais com foto de referência</h2>
                        <p><?= fmt($fotosReferencia) ?> foto(s) de referência em <?= fmt($animaisComFoto) ?> animal(is) — útil para a comparação experimental.</p>
                    </span>
                    <span class="indice-seta" aria-hidden="true">→</span>
                </a>
            </div>

            <article class="comunidade-verde">
                <div class="comu-marca"><?= $folha ?> VisãoPecuaria</div>
                <a class="comu-seta" href="/alertas.php" aria-label="Abrir alertas">↗</a>
                <h2>Confira o alerta no pasto</h2>
                <p>Ficha do boi, foto e vídeo do que a IA achou de estranho ficam no alerta — compare com a foto que você tirar e crie o alerta.</p>
                <div class="comu-tags" aria-hidden="true">
                    <span class="tag-rot clara">Foto + vídeo do alerta</span>
                    <span class="tag-rot escura">Sincroniza sozinho</span>
                </div>
                <svg class="comu-grama" viewBox="0 0 200 170" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
                    <path d="M8 170 C14 110 6 70 22 18 C34 66 30 120 26 170 Z" fill="#0b6e3e"/>
                    <path d="M34 170 C44 104 40 52 62 0 C70 58 62 120 54 170 Z" fill="#1d9e57"/>
                    <path d="M66 170 C70 118 66 74 84 34 C92 82 88 128 84 170 Z" fill="#2fbf71"/>
                    <path d="M96 170 C104 100 100 46 122 4 C130 62 120 124 114 170 Z" fill="#157347"/>
                    <path d="M126 170 C132 116 128 76 146 36 C154 86 150 130 144 170 Z" fill="#46cd80"/>
                    <path d="M156 170 C164 106 160 58 180 14 C188 68 180 126 174 170 Z" fill="#1d9e57"/>
                    <path d="M182 170 C186 124 184 88 198 54 C204 96 200 136 198 170 Z" fill="#0f6b45"/>
                    <circle cx="150" cy="52" r="10" fill="#7ddba6" opacity=".35"/>
                    <circle cx="52" cy="86" r="7" fill="#bfe8d2" opacity=".4"/>
                </svg>
                <div class="comu-rodape">
                    <span class="avatares" aria-hidden="true">
                        <?php if ($recentesAnimais): ?>
                            <?php foreach ($recentesAnimais as $animal): ?>
                                <span><?= htmlspecialchars(mb_strtoupper(mb_substr($animal['nome'] ?: $animal['identificacao'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span>?</span><span>?</span><span>?</span>
                        <?php endif; ?>
                    </span>
                    <small><?= fmt($animaisCadastrados) ?> animal(is) cadastrado(s)</small>
                </div>
            </article>
        </div>

        <?php endif; ?>
    </section>
</main>
<script defer src="/assets/js/app-shell.js"></script>
</body>
</html>
