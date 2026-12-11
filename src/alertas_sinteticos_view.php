<?php
// A aba Alertas mostra apenas cenários de saúde da demonstração.
$stmt = $pdo->query("SELECT a.id,a.tipo,a.exemplo,a.arquivo_demo,a.resultado,a.status,a.criado_em,
        n.id AS animal_id,n.nome AS animal_nome,n.identificacao,s.nome AS setor
    FROM alertas_sinteticos a
    LEFT JOIN animais n ON n.id=a.animal_id
    LEFT JOIN setores s ON s.id=a.setor_id
    WHERE a.arquivo_demo IS NOT NULL
    ORDER BY CASE a.status WHEN 'Pendente' THEN 0 ELSE 1 END,a.id DESC");
$alertasSaude = $stmt->fetchAll();
$pendentesSaude = array_values(array_filter($alertasSaude, static fn(array $a): bool => $a['status'] === 'Pendente'));
$historicoSaude = array_values(array_filter($alertasSaude, static fn(array $a): bool => $a['status'] !== 'Pendente'));
?>
<section class="painel"><div class="lista-cabecalho"><div><h2>Alertas de saúde</h2><p class="ajuda">Cada alerta mostra a imagem de demonstração e o animal associado.</p></div><a class="nav-link" href="/saude_simulada.php">Preparar demonstração</a></div>
<?php if (!$pendentesSaude): ?><p class="vazio">Nenhum alerta de saúde pendente. Abra a demonstração para processar as imagens.</p><?php endif; ?>
<div class="alertas-lista">
<?php foreach ($pendentesSaude as $a):
    $sinal = $a['tipo'] === 'ferida' ? 'Possível ferimento externo (simulação)' : 'Possível alteração térmica (simulação)';
    $resultado = json_decode((string)$a['resultado'], true) ?: [];
?>
<article class="painel alerta-cartao"><div class="alerta-conteudo"><div class="alerta-cabecalho"><h3><?=e($a['animal_nome'] ?: $a['identificacao'] ?: 'Animal sem ficha')?></h3><span class="estado">Pendente</span></div>
<p class="alerta-meta"><strong><?=e($sinal)?></strong> · Imagem <?=e($a['arquivo_demo'])?></p>
<p class="alerta-local"><strong>Animal associado:</strong> <?=e($a['animal_nome'] ?: 'Não informado')?> · <?=e($a['identificacao'] ?: 'sem identificação')?></p>
<p class="alerta-local"><strong>Local:</strong> <?=e($a['setor'] ?: 'Câmera de demonstração')?></p>
<p class="alerta-descricao"><?=e($resultado['aviso'] ?? 'Cenário demonstrativo; não representa diagnóstico real.')?> A correspondência com a ficha é pré-configurada para a apresentação.</p>
<?php if ($a['animal_id']): ?><p><a class="nav-link" href="/animal.php?id=<?=(int)$a['animal_id']?>">Abrir ficha do animal</a></p><?php endif; ?>
<form method="post" action="/saude_simulada.php"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao" value="verificar"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><button class="botao-verificar" type="submit">Marcar como verificado</button></form></div>
<div class="alerta-foto"><p class="alerta-midia-titulo">Imagem associada ao alerta</p><a href="/assets/demo/<?=e($a['arquivo_demo'])?>" target="_blank" rel="noopener"><img class="foto-analise" src="/assets/demo/<?=e($a['arquivo_demo'])?>" alt="<?=e($sinal)?> associada a <?=e($a['identificacao'] ?: 'um animal')?>"></a></div></article>
<?php endforeach; ?>
</div></section>
<section class="painel historico-alertas"><h2>Histórico de alertas de saúde</h2>
<?php if (!$historicoSaude): ?><p class="vazio">Ainda não há alertas de saúde verificados.</p><?php else: ?><div class="lista-animais">
<?php foreach ($historicoSaude as $a): ?><article class="animal"><h3><?=e(($a['animal_nome'] ?: $a['identificacao'] ?: 'Animal') . ' · ' . $a['arquivo_demo'])?></h3><p><?=e($a['tipo'] === 'ferida' ? 'Possível ferimento externo (simulação)' : 'Possível alteração térmica (simulação)')?> · <?=e($a['status'])?> · <?=e($a['criado_em'])?></p><?php if ($a['animal_id']): ?><a class="nav-link" href="/animal.php?id=<?=(int)$a['animal_id']?>">Ver ficha</a><?php endif; ?></article><?php endforeach; ?>
</div><?php endif; ?></section>
