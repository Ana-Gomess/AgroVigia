<?php
declare(strict_types=1); session_start(); require_once dirname(__DIR__).'/src/database.php';
function e(string $v): string {return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32)); $erros=[]; $mensagem=$_SESSION['rebanho_sucesso']??null; unset($_SESSION['rebanho_sucesso']); $valor=''; $cadastrados=0;
try {
 $pdo=banco();
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  $valor=isset($_POST['total'])&&is_string($_POST['total'])?trim($_POST['total']):'';
  if (!isset($_POST['csrf'])||!is_string($_POST['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])) $erros[]='A sessão expirou. Atualize a página.';
  if ($valor===''||!ctype_digit($valor)||strlen($valor)>7||(int)$valor>1000000) $erros[]='Informe um número inteiro entre 0 e 1.000.000.';
  if (!$erros) {$st=$pdo->prepare("INSERT INTO configuracoes(chave,valor) VALUES ('total_rebanho',?) ON CONFLICT(chave) DO UPDATE SET valor=excluded.valor");$st->execute([(string)(int)$valor]);$_SESSION['rebanho_sucesso']='Total do rebanho atualizado.';header('Location: /rebanho.php',true,303);exit;}
 } else {$st=$pdo->query("SELECT valor FROM configuracoes WHERE chave='total_rebanho'");$v=$st->fetchColumn();$valor=$v===false?'':(string)$v;}
 $cadastrados=(int)$pdo->query('SELECT COUNT(*) FROM animais')->fetchColumn();
} catch (PDOException $ex) {error_log($ex->getMessage());$erros[]='Não foi possível acessar o banco de dados.';}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rebanho | VisãoPecuária</title><link rel="stylesheet" href="/assets/css/style.css"></head><body><header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuária</a><a class="nav-link" href="/">Início</a></div></header><main class="container cadastro"><p class="sobretitulo">REBANHO</p><h1>Total do rebanho</h1><p class="introducao">Informe quantos bovinos existem na propriedade.</p><?php if($mensagem):?><div class="mensagem sucesso" role="status"><?= e($mensagem) ?></div><?php endif;?><?php if($erros):?><div class="mensagem erro" role="alert"><?php foreach($erros as $erro):?><p><?= e($erro) ?></p><?php endforeach;?></div><?php endif;?><section class="painel"><h2>Quantidade informada</h2><p class="ajuda">O total é informado pelo produtor e é diferente dos animais cadastrados individualmente ou vistos em uma imagem.</p><form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><label for="total">Total de animais *</label><input type="number" id="total" name="total" min="0" max="1000000" step="1" required value="<?= e($valor) ?>"><button>Salvar total</button></form><p class="ajuda">Animais cadastrados individualmente: <?= $cadastrados ?></p></section></main><script defer src="/assets/js/app-shell.js"></script></body></html>
