<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/database.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$propriedade = null;
$erro = null;
try {
    $pdo = banco();
    $propriedade = $pdo->query('SELECT nome, municipio, estado, observacoes FROM propriedade WHERE id = 1')->fetch() ?: null;
} catch (PDOException $ex) {
    error_log('VisãoPecuária configurações: ' . $ex->getMessage());
    http_response_code(500);
    $erro = 'Não foi possível carregar os dados da propriedade.';
}
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Configurações | VisãoPecuária</title><link rel="stylesheet" href="/assets/css/style.css"></head><body>
<header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuária</a><a class="nav-link" href="/">Início</a></div></header>
<main class="container cadastro"><p class="sobretitulo">VisãoPecuária</p><h1>Configurações</h1><p class="introducao">Consulte os dados da propriedade e saiba como proteger seus registros.</p>
<section class="painel configuracoes-secao" aria-labelledby="propriedade-titulo"><h2 id="propriedade-titulo">Informações da propriedade</h2>
<?php if ($erro): ?><div class="mensagem erro" role="alert"><?=e($erro)?></div>
<?php elseif (!$propriedade): ?><p class="vazio">Nenhuma propriedade cadastrada ainda.</p><a class="nav-link" href="/propriedade.php#fazenda">Cadastrar propriedade</a>
<?php else: ?><dl class="ficha-dados"><div><dt>Fazenda</dt><dd><?=e($propriedade['nome'])?></dd></div><div><dt>Município</dt><dd><?=e($propriedade['municipio'] ?: 'Não informado')?></dd></div><div><dt>Estado</dt><dd><?=e($propriedade['estado'] ?: 'Não informado')?></dd></div></dl><h3 class="ficha-subtitulo">Observações</h3><p class="ficha-observacoes"><?=$propriedade['observacoes'] ? nl2br(e($propriedade['observacoes'])) : 'Nenhuma observação cadastrada.'?></p><a class="nav-link" href="/propriedade.php#fazenda">Editar dados da propriedade</a><?php endif; ?>
</section>
<section class="painel configuracoes-secao instrucoes-backup" aria-labelledby="backup-titulo"><h2 id="backup-titulo">Cópia de segurança dos dados</h2><p>O VisãoPecuária guarda os cadastros e as imagens na pasta <code>storage</code>, dentro da pasta do projeto. A cópia deve incluir a pasta inteira: nela estão o banco <code>agrovigia.sqlite</code>, as fotos analisadas, as fotos de referência e as imagens importadas das câmeras, quando existirem.</p>
<div class="aviso"><strong>A cópia é manual.</strong> Esta tela apresenta orientações e não cria nem restaura backups automaticamente.</div>
<h3>Como fazer uma cópia</h3><ol><li>Encerre o servidor do VisãoPecuária no PowerShell com <kbd>Ctrl</kbd> + <kbd>C</kbd> e aguarde o fim de qualquer análise. Feche também outras janelas ou programas que estejam usando os dados do VisãoPecuária.</li><li>No Explorador de Arquivos, abra a pasta do projeto VisãoPecuária e copie a pasta <code>storage</code> inteira.</li><li>Cole a cópia em um local separado, como um pendrive ou outra unidade. Use uma pasta identificada com a data para não substituir cópias anteriores.</li><li>Confira se a cópia contém <code>agrovigia.sqlite</code> e, se existirem, as pastas <code>imagens</code>, <code>referencias</code>, <code>cameras</code> e <code>yolo_config</code>. Depois você pode iniciar o sistema novamente.</li></ol>
<h3>Como restaurar uma cópia</h3><ol><li>Pare o servidor e feche os demais programas que possam estar usando os dados.</li><li>Na pasta do projeto, renomeie a pasta <code>storage</code> atual para outro nome, como <code>storage-anterior</code>. Se esse nome já existir, escolha outro. Assim, você preserva os dados atuais antes de restaurar.</li><li>Copie a pasta <code>storage</code> do backup para dentro da pasta do projeto, mantendo o nome <code>storage</code>. Confira se o banco <code>agrovigia.sqlite</code> está dentro dela.</li><li>Inicie o VisãoPecuária e confira os animais, as ocorrências e as fotos. A cópia restaurada representa os dados existentes na data em que foi feita; alterações posteriores ficam na pasta anterior.</li></ol>
<p class="ajuda backup-nota">O backup dos dados não inclui a instalação do PHP, as bibliotecas Python ou os modelos de IA. Em outro computador, o ambiente do projeto também precisará ser preparado.</p>
</section></main><script defer src="/assets/js/app-shell.js"></script></body></html>
