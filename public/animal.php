<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/src/database.php';

function e(string $valor): string { return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function dataBr(string $valor): string {
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $data && $data->format('Y-m-d') === $valor ? $data->format('d/m/Y') : $valor;
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$animal = null;
$fotos = $ocorrencias = $manejos = [];
$erro = null; $errosManejo=[]; $manejoEditar=null; $mensagemManejo=$_SESSION['manejo_msg']??null; unset($_SESSION['manejo_msg']);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$camposManejo=['tipo'=>'Vacinação','data_manejo'=>date('Y-m-d'),'item'=>'','peso_kg'=>'','observacoes'=>''];
if (!$id) {
    http_response_code(404);
    $erro = 'Animal não encontrado.';
} else {
    try {
        $pdo = banco();
        $st = $pdo->prepare('SELECT id, identificacao, nome, raca, sexo, nascimento, observacoes FROM animais WHERE id = ?');
        $st->execute([$id]);
        $animal = $st->fetch();
        if (!$animal) {
            http_response_code(404);
            $erro = 'Animal não encontrado.';
        } else {
            $st = $pdo->prepare('SELECT id, criado_em FROM fotos_referencia WHERE animal_id = ? ORDER BY id DESC');
            $st->execute([$id]);
            $fotos = $st->fetchAll();
            $st = $pdo->prepare('SELECT o.id, o.data_ocorrencia, o.tipo, o.descricao, o.local, o.status, oa.analise_id, oic.imagem_id AS imagem_camera_id, s.nome AS setor_camera_nome, c.nome AS camera_nome FROM ocorrencias o LEFT JOIN ocorrencia_analises oa ON oa.ocorrencia_id = o.id LEFT JOIN ocorrencia_imagens_cameras oic ON oic.ocorrencia_id=o.id LEFT JOIN imagens_cameras ic ON ic.id=oic.imagem_id LEFT JOIN setores s ON s.id=ic.setor_id LEFT JOIN cameras c ON c.id=ic.camera_id WHERE o.animal_id = ? ORDER BY o.data_ocorrencia DESC, o.id DESC');
            $st->execute([$id]);
            $ocorrencias = $st->fetchAll();
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                $acao=isset($_POST['acao_manejo'])&&is_string($_POST['acao_manejo'])?$_POST['acao_manejo']:'';
                $manejoId=filter_var($_POST['manejo_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if (!isset($_POST['csrf'])||!is_string($_POST['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])) $errosManejo[]='A sessão expirou. Atualize a página e tente novamente.';
                elseif ($acao==='excluir_manejo'&&$manejoId) {
                    $del=$pdo->prepare('DELETE FROM manejos WHERE id=? AND animal_id=?');$del->execute([$manejoId,$id]);
                    if($del->rowCount()) {$_SESSION['manejo_msg']='Registro de manejo removido.';header('Location: /animal.php?id='.(int)$id.'#manejo',true,303);exit;}
                    $errosManejo[]='Registro de manejo não encontrado.';
                } elseif (in_array($acao,['criar_manejo','editar_manejo'],true)) {
                    foreach($camposManejo as $campo=>$_) $camposManejo[$campo]=isset($_POST[$campo])&&is_string($_POST[$campo])?trim($_POST[$campo]):'';
                    if(!in_array($camposManejo['tipo'],['Vacinação','Tratamento','Pesagem'],true)) $errosManejo[]='Selecione um tipo de manejo válido.';
                    $data=DateTimeImmutable::createFromFormat('!Y-m-d',$camposManejo['data_manejo']);
                    if(!$data||$data->format('Y-m-d')!==$camposManejo['data_manejo']||$camposManejo['data_manejo']>date('Y-m-d')) $errosManejo[]='Informe uma data válida que não seja futura.';
                    if($camposManejo['tipo']!=='Pesagem'&&($camposManejo['item']===''||mb_strlen($camposManejo['item'])>120)) $errosManejo[]='Informe o nome da vacina ou tratamento (até 120 caracteres).';
                    if(mb_strlen($camposManejo['observacoes'])>1000) $errosManejo[]='As observações devem ter até 1.000 caracteres.';
                    $peso=null;
                    if($camposManejo['tipo']==='Pesagem') {
                        $pesoRaw=str_replace(',','.',$camposManejo['peso_kg']);
                        if($pesoRaw===''||!is_numeric($pesoRaw)||(float)$pesoRaw<=0||(float)$pesoRaw>2000) $errosManejo[]='Informe um peso maior que zero e de até 2.000 kg.';
                        else $peso=(float)$pesoRaw;
                    }
                    if($acao==='editar_manejo'&&!$manejoId) $errosManejo[]='Registro de manejo inválido.';
                    if(!$errosManejo) {
                        if($acao==='editar_manejo') {$st=$pdo->prepare('UPDATE manejos SET tipo=?,data_manejo=?,item=?,peso_kg=?,observacoes=? WHERE id=? AND animal_id=?');$st->execute([$camposManejo['tipo'],$camposManejo['data_manejo'],$camposManejo['item']?:null,$peso,$camposManejo['observacoes']?:null,$manejoId,$id]);}
                        else {$st=$pdo->prepare('INSERT INTO manejos(animal_id,tipo,data_manejo,item,peso_kg,observacoes) VALUES (?,?,?,?,?,?)');$st->execute([$id,$camposManejo['tipo'],$camposManejo['data_manejo'],$camposManejo['item']?:null,$peso,$camposManejo['observacoes']?:null]);}
                        $_SESSION['manejo_msg']=$acao==='editar_manejo'?'Registro de manejo atualizado.':'Registro de manejo salvo.';header('Location: /animal.php?id='.(int)$id.'#manejo',true,303);exit;
                    }
                } else $errosManejo[]='Ação de manejo inválida.';
            } elseif (isset($_GET['editar_manejo'])) {
                $editId=filter_var($_GET['editar_manejo'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                $st=$pdo->prepare('SELECT id,tipo,data_manejo,item,peso_kg,observacoes FROM manejos WHERE id=? AND animal_id=?');$st->execute([$editId?:0,$id]);$manejoEditar=$st->fetch()?:null;
                if($manejoEditar) foreach($camposManejo as $campo=>$_) $camposManejo[$campo]=(string)($manejoEditar[$campo]??'');
                else $errosManejo[]='Registro de manejo não encontrado para este animal.';
            }
            $st=$pdo->prepare('SELECT id,tipo,data_manejo,item,peso_kg,observacoes FROM manejos WHERE animal_id=? ORDER BY data_manejo DESC,id DESC');
            $st->execute([$id]);$manejos=$st->fetchAll();
        }
    } catch (PDOException $ex) {
        error_log('VisãoPecuaria ficha: ' . $ex->getMessage());
        http_response_code(500);
        $erro = 'Não foi possível carregar a ficha do animal.';
        $animal = null;
    }
}
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ficha do animal | VisãoPecuaria</title><link rel="stylesheet" href="/assets/css/style.css"></head>
<body><header class="topo"><div class="container topo-interno"><a class="marca" href="/"><span class="marca-icone">VP</span> VisãoPecuaria</a><a class="nav-link" href="/animais.php">Animais</a></div></header>
<main class="container cadastro ficha">
<?php if ($erro): ?>
    <div class="mensagem erro" role="alert"><?=e($erro)?></div><a class="nav-link" href="/animais.php">Voltar para animais</a>
<?php else: ?>
    <p class="sobretitulo">FICHA DO ANIMAL</p>
    <h1><?=e($animal['nome'] ?: $animal['identificacao'])?></h1>
    <p class="introducao">Identificação: <?=e($animal['identificacao'])?></p>
<div class="ficha-acoes"><a class="botao-link" href="/animais.php?editar=<?=(int)$id?>">Editar dados</a><a class="botao-link botao-secundario" href="/ocorrencias.php?animal=<?=(int)$id?>">Registrar ocorrência</a><a class="botao-link botao-secundario" href="/identificacao.php?animal=<?=(int)$id?>">Fotos de referência e comparação</a></div>
    <section class="painel ficha-secao" aria-labelledby="dados-titulo"><h2 id="dados-titulo">Dados do animal</h2>
        <dl class="ficha-dados">
            <div><dt>Identificação</dt><dd><?=e($animal['identificacao'])?></dd></div>
            <div><dt>Nome</dt><dd><?=e($animal['nome'] ?: 'Não informado')?></dd></div>
            <div><dt>Raça</dt><dd><?=e($animal['raca'] ?: 'Não informada')?></dd></div>
            <div><dt>Sexo</dt><dd><?=e($animal['sexo'] ?: 'Não informado')?></dd></div>
            <div><dt>Nascimento</dt><dd><?=e($animal['nascimento'] ? dataBr($animal['nascimento']) : 'Não informado')?></dd></div>
        </dl>
        <h3 class="ficha-subtitulo">Observações</h3><p class="ficha-observacoes"><?= $animal['observacoes'] ? nl2br(e($animal['observacoes'])) : 'Nenhuma observação cadastrada.' ?></p>
    </section>
    <section class="painel ficha-secao" aria-labelledby="fotos-titulo"><h2 id="fotos-titulo">Fotos de referência</h2><p class="ajuda">Fotos associadas a este animal para a comparação experimental.</p>
        <?php if (!$fotos): ?><p class="vazio">Este animal ainda não possui fotos de referência.</p><?php else: ?><div class="refs-grid ficha-fotos"><?php foreach ($fotos as $foto): ?><figure><a href="/identificacao.php?foto=<?=(int)$foto['id']?>" target="_blank" rel="noopener"><img class="foto-analise" src="/identificacao.php?foto=<?=(int)$foto['id']?>" alt="Foto de referência de <?=e($animal['nome'] ?: $animal['identificacao'])?>"></a><figcaption>Adicionada em <?=e(dataBr(substr($foto['criado_em'], 0, 10)))?> (UTC)</figcaption></figure><?php endforeach; ?></div><?php endif; ?>
    </section>
    <section class="painel ficha-secao" id="manejo" aria-labelledby="manejo-titulo"><h2 id="manejo-titulo">Histórico de manejo e saúde</h2><p class="ajuda">Registre vacinação, tratamentos e pesagens para manter o histórico deste animal organizado.</p>
        <?php if($mensagemManejo):?><div class="mensagem sucesso" role="status"><?=e($mensagemManejo)?></div><?php endif;?>
        <?php if($errosManejo):?><div class="mensagem erro" role="alert"><?php foreach($errosManejo as $mensagemErro):?><p><?=e($mensagemErro)?></p><?php endforeach;?></div><?php endif;?>
        <form method="post" action="/animal.php?id=<?=(int)$id?>#manejo" class="manejo-form"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao_manejo" value="<?=$manejoEditar?'editar_manejo':'criar_manejo'?>"><?php if($manejoEditar):?><input type="hidden" name="manejo_id" value="<?=(int)$manejoEditar['id']?>"><?php endif;?>
            <div class="manejo-campos"><div><label for="manejo-tipo">Tipo *</label><select id="manejo-tipo" name="tipo" required><?php foreach(['Vacinação','Tratamento','Pesagem'] as $tipoManejo):?><option value="<?=e($tipoManejo)?>" <?=$camposManejo['tipo']===$tipoManejo?'selected':''?>><?=e($tipoManejo)?></option><?php endforeach;?></select></div><div><label for="manejo-data">Data *</label><input type="date" id="manejo-data" name="data_manejo" max="<?=e(date('Y-m-d'))?>" value="<?=e($camposManejo['data_manejo'])?>" required></div><div><label for="manejo-item">Vacina ou tratamento</label><input id="manejo-item" name="item" maxlength="120" value="<?=e($camposManejo['item'])?>" placeholder="Ex.: vacina contra febre aftosa"></div><div><label for="manejo-peso">Peso (kg) — para pesagem</label><input type="number" id="manejo-peso" name="peso_kg" min="0.1" max="2000" step="0.1" value="<?=e($camposManejo['peso_kg'])?>" placeholder="Ex.: 385,5"></div></div>
            <label for="manejo-observacoes">Observações</label><textarea id="manejo-observacoes" name="observacoes" maxlength="1000" rows="3" placeholder="Dose, lote, responsável ou observações adicionais"><?=e($camposManejo['observacoes'])?></textarea><p class="ajuda">Para vacinação ou tratamento, informe o produto/procedimento. Para pesagem, informe o peso em kg.</p><button type="submit"><?=$manejoEditar?'Salvar alterações':'Registrar manejo'?></button><?php if($manejoEditar):?> <a class="nav-link" href="/animal.php?id=<?=(int)$id?>#manejo">Cancelar edição</a><?php endif;?>
        </form>
        <h3 class="ficha-subtitulo">Registros anteriores (<?=count($manejos)?>)</h3><?php if(!$manejos):?><p class="vazio">Ainda não há vacinação, tratamento ou pesagem registrado.</p><?php else:?><?php foreach($manejos as $manejo):?><article class="animal"><h3><?=e($manejo['tipo'])?></h3><p><?=e(dataBr($manejo['data_manejo']))?><?php if($manejo['peso_kg']!==null):?> · <strong><?=e(number_format((float)$manejo['peso_kg'],1,',','.'))?> kg</strong><?php endif;?></p><?php if($manejo['item']):?><p><strong>Produto/procedimento:</strong> <?=e($manejo['item'])?></p><?php endif;?><?php if($manejo['observacoes']):?><p class="observacao"><?=nl2br(e($manejo['observacoes']))?></p><?php endif;?><div class="acoes-animal"><a class="nav-link" href="/animal.php?id=<?=(int)$id?>&editar_manejo=<?=(int)$manejo['id']?>#manejo">Editar</a><form method="post" action="/animal.php?id=<?=(int)$id?>#manejo" onsubmit="return confirm('Excluir este registro de manejo? Esta ação não pode ser desfeita.');"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="acao_manejo" value="excluir_manejo"><input type="hidden" name="manejo_id" value="<?=(int)$manejo['id']?>"><button class="link-excluir botao-texto" type="submit">Excluir</button></form></div></article><?php endforeach;?><?php endif;?>
    </section>
    <section class="painel ficha-secao" aria-labelledby="historico-titulo"><h2 id="historico-titulo">Histórico de ocorrências</h2><p class="ajuda"><?=count($ocorrencias)?> ocorrência(s) registrada(s) para este animal.</p>
        <?php if (!$ocorrencias): ?><p class="vazio">Este animal ainda não possui ocorrências registradas.</p><?php else: ?><?php foreach ($ocorrencias as $oc): ?><article class="animal"><h3><?=e($oc['tipo'])?> <span class="estado"><?=e($oc['status'])?></span></h3><p><?=e(dataBr($oc['data_ocorrencia']))?><?php if ($oc['local']): ?> · Local informado: <?=e($oc['local'])?><?php endif; ?></p><?php if($oc['imagem_camera_id']):?><p><strong>Origem da imagem:</strong> Setor <?=e($oc['setor_camera_nome']??'não informado')?><?php if($oc['camera_nome']):?> · Câmera <?=e($oc['camera_nome'])?><?php endif;?> · <a class="nav-link" href="/propriedade.php?imagem=<?=(int)$oc['imagem_camera_id']?>" target="_blank" rel="noopener">Ver imagem de câmera</a></p><?php endif;?><p class="observacao"><?=nl2br(e($oc['descricao']))?></p><?php if ($oc['analise_id']): ?><p><a class="nav-link" href="/analise.php?imagem=<?=(int)$oc['analise_id']?>" target="_blank" rel="noopener">Ver foto da ocorrência</a> · animal associado pelo usuário</p><?php endif; ?></article><?php endforeach; ?><?php endif; ?>
        <p class="ficha-link"><a class="nav-link" href="/ocorrencias.php">Acessar todas as ocorrências</a></p>
    </section>
<?php endif; ?>
</main><script defer src="/assets/js/app-shell.js"></script></body></html>
