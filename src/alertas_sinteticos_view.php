<?php
// Incluído pela página de alertas, que já inicializa PDO, sessão e escape HTML.
$sinteticos = $pdo->query("SELECT a.*, s.nome AS setor, n.identificacao, c.nome AS camera_nome, c.localizacao
    FROM alertas_sinteticos a
    LEFT JOIN setores s ON s.id = a.setor_id
    LEFT JOIN animais n ON n.id = a.animal_id
    LEFT JOIN videos_camera v ON v.id = a.video_id
    LEFT JOIN cameras c ON c.id = v.camera_id
    WHERE a.status = 'Pendente' ORDER BY a.id DESC")->fetchAll();
?>
<section class="painel">
  <h2>Alertas de simulação</h2>
  <p><a href="/saude_simulada.php">Abrir laboratório de saúde simulada</a></p>
  <?php if (!$sinteticos): ?><p>Nenhuma detecção sintética pendente.</p><?php endif; ?>
  <?php foreach ($sinteticos as $s): ?>
    <article class="animal" data-pacote-offline="simulacao:<?=(int)$s['id']?>">
      <h3>SIMULAÇÃO · <?=$s['tipo'] === 'ferida' ? 'Lesão visual sintética' : 'Aquecimento térmico simulado'?></h3>
      <p>Padrão artificial detectado pelo modelo synthetic-v1. Não representa avaliação de saúde de um animal real.</p>
      <p>Setor: <?=e($s['setor'] ?? 'Não informado')?><?php if ($s['identificacao']): ?> · Animal: <?=e($s['identificacao'])?><?php endif; ?></p>
      <p><?=e($s['criado_em'])?> (UTC)</p>
      <?php if ($s['animal_id']): ?>
        <p><a href="/animal.php?id=<?=(int)$s['animal_id']?>">Ver ficha do boi</a> · <a href="/offline_alertas.php">Abrir pacote offline</a></p>
      <?php endif; ?>
      <?php if ($s['imagem_id']): ?>
        <p>Vídeo #<?=(int)$s['video_id']?> · <?=e((string)round((float)$s['segundo_video'], 1))?> segundos · <?=e($s['camera_nome'] ?? 'Câmera não informada')?> · <?=e($s['localizacao'] ?? '')?></p>
        <img class="foto-analise" src="/propriedade.php?imagem=<?=(int)$s['imagem_id']?>" alt="Quadro do vídeo analisado para presença de bovinos">
      <?php endif; ?>
      <?php if ($s['video_id']): ?>
        <p class="alerta-midia-titulo">Vídeo gravado usado na demonstração</p>
        <video class="alerta-video" controls playsinline preload="metadata" src="/api/camera_simulada_video.php?id=<?=(int)$s['video_id']?>"></video>
      <?php endif; ?>
      <p class="ajuda">O modelo de saúde analisou somente este recorte sintético:</p>
      <img width="192" height="192" src="/saude_simulada.php?imagem=1&amp;tipo=<?=e($s['tipo'])?>&amp;exemplo=<?=(int)$s['exemplo']?>" alt="Recorte sintético analisado pelo modelo">
      <details>
        <summary>Ver imagens ilustrativas do cenário</summary>
        <p class="ajuda">As imagens abaixo são ilustrações; não foram analisadas pela IA. As térmicas não contêm medições de temperatura.</p>
        <div class="demo-midia-grade">
          <?php for ($numero = 1; $numero <= 2; $numero++): $arquivo = $s['tipo'] === 'ferida' ? 'ferida_' . $numero : 'termica_' . $numero; ?>
            <figure><img src="/assets/demo/<?=e($arquivo)?>.png" alt="<?= $s['tipo'] === 'ferida' ? 'Foto ilustrativa de vaca com ferimento' : 'Imagem térmica simulada de vaca' ?>" loading="lazy"><figcaption><?= $s['tipo'] === 'ferida' ? 'Ferimento ilustrativo' : 'Imagem térmica simulada' ?> <?=$numero?></figcaption></figure>
          <?php endfor; ?>
        </div>
      </details>
      <form method="post" action="/saude_simulada.php">
        <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
        <input type="hidden" name="acao" value="verificar">
        <input type="hidden" name="id" value="<?=(int)$s['id']?>">
        <button>Marcar simulação como verificada</button>
      </form>
    </article>
  <?php endforeach; ?>
</section>
