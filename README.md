# AgroVigia

## Laboratório de saúde sintética (synthetic-v1)

Abra `/saude_simulada.php` ou **Alertas > Abrir laboratório de saúde simulada**.
Dois segmentadores por regressão logística foram treinados em texturas procedurais de lesão
e mapas de intensidade térmica fictícia. Os exemplos são recortes abstratos de 96 × 96 pixels,
não fotografias de bovinos. A entrada disponível nesta versão é a galeria de teste sintética;
os modelos não são aplicados automaticamente a fotografias reais ou ao vídeo do pasto.

- Gerador, treinamento e inferência: `ai/saude_sintetica.py` (NumPy e Pillow).
- Reproduzir: `.venv/Scripts/python.exe ai/saude_sintetica.py train`.
- Dados e máscaras: `storage/saude_sintetica`, com manifesto de sementes e divisão por imagem.
- Por modelo: 120 imagens de treino, 40 de validação e 40 de teste, classes equilibradas.
- Pesos e relatório: `ai/models/saude_sintetica`. Os testes pertencem à mesma família de gerador;
  desempenho perfeito nesse conjunto simples não estima desempenho em fotografias reais.
- Detectar um padrão na galeria cria um alerta **SIMULAÇÃO**, com setor/animal opcionais,
  sem diagnosticar nem alterar o cadastro clínico. Há deduplicação dos alertas pendentes.
- Os alertas aparecem na tela, nos avisos demonstrativos e no pacote offline.
- A limpeza automática de pacotes remove somente cópias do navegador, nunca os dados do servidor.

Para uso real, substituir a base por imagens anotadas e avaliar em fazendas/câmeras independentes.
Não há treino de manqueira nesta etapa, nem reconstrução de temperaturas a partir das cores.

Protótipo acadêmico em PHP e SQLite para registros do rebanho, análise experimental de imagens, alertas e uso demonstrativo no celular.

## 1. Verificar o PHP

No computador utilizado para iniciar o projeto, foi encontrado o PHP do XAMPP em `C:\xampp\php\php.exe`. No PowerShell, dentro da pasta do projeto, confira a versão:

```powershell
& 'C:\xampp\php\php.exe' -v
```

Se o PHP estiver instalado em outro caminho, substitua o caminho acima pelo caminho correto. O projeto foi iniciado com PHP 8.3; a extensão PDO SQLite está disponível nesta instalação.

## 2. Iniciar o site

No PowerShell, execute os dois comandos abaixo. O primeiro abre a pasta do projeto, mesmo que o PowerShell tenha iniciado em outra pasta:

```powershell
Set-Location -LiteralPath 'C:\Users\anasg\OneDrive\Documentos\AgroVigia'
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
```

Abra no navegador: http://127.0.0.1:8000. Mantenha o PowerShell aberto enquanto utiliza o site; pressione `Ctrl+C` para parar.

### Demonstração no celular pela rede local

Para abrir o AgroVigia no celular, conecte o computador e o telefone à mesma rede Wi-Fi. Inicie o servidor aceitando conexões da rede com `& 'C:\xampp\php\php.exe' -S 0.0.0.0:8000 -t public`, descubra o endereço IPv4 privado do computador e abra `http://IP-DO-COMPUTADOR:8000` no celular. Se o Windows pedir, permita acesso na rede privada. O teste de foto funciona sem internet pública, desde que os dois aparelhos alcancem o servidor e a IA esteja instalada no computador. A foto sai do celular, mas a análise Python roda no computador.

Nos formulários de imagem, o campo de arquivo solicita a câmera traseira em celulares compatíveis. O navegador pode mostrar a câmera ou um seletor de arquivos. Para testar a comparação individual, use **Identificação experimental** e cadastre primeiro fotos de referência dos animais. A comparação é experimental e retorna candidatos visuais; não confirma a identidade.

### Câmera simulada por vídeo

Para a demonstração de saúde, selecione o vídeo e abra **Saúde simulada no vídeo**.
Escolha o modelo, o boi cadastrado e um exemplo com ou sem padrão sintético.
Quando o detector encontrar bovinos no quadro, o sistema executará o modelo de saúde
sobre o exemplo sintético selecionado. Uma detecção positiva cria um alerta de simulação
com a ficha associada manualmente, setor, câmera, segundo do vídeo, quadro capturado
e imagem sintética. A análise clínica dos pixels do vídeo permanece fora deste experimento.

O pacote offline inclui o quadro capturado, a imagem sintética, os dados básicos da ficha
e até quatro referências do animal. O vídeo completo permanece no servidor para limitar
o espaço ocupado no celular. Abra a câmera simulada ou Alertas no celular por HTTPS
e aguarde a confirmação de preparação antes de sair da rede. Alertas pendentes iguais
do mesmo vídeo, animal, modelo e exemplo são reaproveitados.

Em **Propriedade e câmeras**, abra **Câmera simulada por vídeo**. Envie um clipe MP4 ou WebM de até 250 MB, associe-o a um setor e, opcionalmente, a uma câmera cadastrada. O vídeo fica em `storage/videos` e pode ser selecionado novamente na página. Ao iniciar, a página reproduz o clipe em loop e envia um quadro a cada 7 segundos para a IA instalada no servidor. Quadros com possíveis bovinos são salvos em `storage/cameras` e criam um alerta pendente; quadros sem detecção não são armazenados. É uma simulação com vídeo gravado, não uma transmissão de câmera real. Para arquivos grandes, os limites `upload_max_filesize` e `post_max_size` do PHP também precisam permitir o tamanho escolhido.

Imagens térmicas fictícias podem aparecer na apresentação como ilustrações identificadas como **simulação**. O modelo atual detecta bovinos em imagens comuns; não estima temperatura e não identifica ferimentos, manqueira ou doença. A comparação individual é experimental e pede conferência humana.

## 3. Cadastrar um animal

Na página inicial, clique em **Acessar cadastro de animais**. Informe uma identificação única, como `BOI-001`; raça, sexo, data de nascimento e observações são opcionais. Clique em **Cadastrar animal**. Os registros aparecem ao lado ou abaixo do formulário, conforme o tamanho da tela.

Para alterar um registro, clique em **Editar**, faça as mudanças e escolha **Salvar alterações**. Para remover, clique em **Excluir** e confirme na tela seguinte. A exclusão é definitiva.

Para consultar os dados de um animal, suas fotos de referência e suas ocorrências em uma única tela, clique em **Ver ficha** na lista de animais. A ficha também oferece atalhos para editar os dados, registrar uma ocorrência ou adicionar uma foto de referência.

Na ficha do animal, a seção **Histórico de manejo e saúde** permite registrar, editar e remover vacinações, tratamentos e pesagens. Para vacinações e tratamentos, informe o produto ou procedimento; para pesagens, registre o peso em quilogramas. Esses dados ficam no banco SQLite local e entram na cópia de segurança da pasta `storage`.

## 4. Registrar ocorrências

Na página inicial, selecione **Ocorrências**. Escolha um animal cadastrado, data, tipo e descrição; o local é opcional. Também é possível associar uma imagem importada de câmera. Nesse caso, a ocorrência e seu alerta exibem o setor e a câmera da imagem, além do local digitado. No histórico, é possível filtrar por animal, período e situação, editar ou excluir registros e marcar uma pendência como verificada. Ao excluir uma ocorrência vinculada a uma análise, a associação é removida, mas a foto e a análise permanecem em **Analisar foto com IA**. O registro é manual e não representa diagnóstico. Para preservar o histórico, animais com ocorrências não podem ser excluídos nesta versão.

Em **Alertas**, consulte ocorrências pendentes e alertas automáticos criados quando a IA detecta possíveis bovinos em imagens importadas de câmeras. A contagem serve apenas para destacar uma imagem para revisão humana; pode conter erros e não identifica animais, ferimentos ou doenças. No alerta de câmera, é possível iniciar uma ocorrência e escolher o animal manualmente; o registro passa a exibir o setor e a câmera de origem da imagem. Marcar o alerta como verificado registra a conferência. A tela oferece avisos demonstrativos neste dispositivo: mantenha-a aberta para consultar novos alertas. Notificações do sistema em celulares dependem de um endereço HTTPS e o navegador precisa permitir notificações.

## 5. Total do rebanho e análise por IA

Em **Total do rebanho**, informe e atualize a quantidade total de bovinos da propriedade. Esse número é informado pelo produtor e pode ser diferente da quantidade de fichas individuais cadastradas.

### Propriedade e câmeras

No painel inicial, abra **Propriedade e câmeras** para registrar os dados de uma fazenda e cadastrar seus setores. Depois, cadastre cada câmera em um setor, com uma descrição de sua localização e, opcionalmente, latitude e longitude em graus decimais. Importe fotos JPEG ou PNG e associe-as a um setor e, opcionalmente, a uma câmera cadastrada. Com a IA preparada, cada foto importada é analisada localmente; se forem detectados possíveis bovinos, o sistema cria um alerta para revisão. Também é possível usar a **Câmera simulada por vídeo** para analisar quadros extraídos de um clipe gravado. Se a IA não estiver disponível, a foto continua salva e pode ser reanalisada depois. O modelo atual detecta bovinos, mas não detecta sinais de doença ou ferimentos e pode errar a contagem. As fotos ficam em `storage/cameras` e os vídeos em `storage/videos`; se uma câmera for excluída, suas imagens continuam associadas ao setor, sem a câmera. Ainda não há transmissão contínua de uma câmera IP real.

Em **Analisar foto com IA**, envie uma imagem JPEG ou PNG para detectar possíveis bovinos. Após conferir a foto e a contagem, escolha um animal cadastrado e descreva a observação para criar uma ocorrência com vínculo à imagem. A escolha da identidade é feita pelo usuário. A IA não identifica indivíduos, não detecta ferimentos e não faz diagnóstico. A contagem se limita à imagem e pode conter erros. Vídeos e câmeras contínuas ainda não estão disponíveis.

## 6. Identificação individual experimental

Em **Identificação experimental**, envie fotos que contenham um único bovino e associe-as a um animal conhecido, ou crie uma ficha provisória com nome e código gerados pelo sistema. Em **Cadastro de animais > Editar**, é possível alterar o nome e a identificação. Envie uma nova foto para comparar: a IA genérica ordena até três candidatos pela semelhança visual e o usuário precisa conferir manualmente. Ela não foi treinada nem validada para reconhecer indivíduos e não fornece confirmação de identidade. Fotos de animais diferentes e fotos diferentes do mesmo animal, com a identidade conhecida, são necessárias para avaliar a qualidade. O processamento ocorre localmente e pode demorar. Na galeria, é possível corrigir o animal associado a uma foto ou remover uma foto de referência; a remoção exclui também o arquivo local. As referências são armazenadas em `storage/referencias`.

## 7. Uso offline no celular

1. Cadastre fotos de referência em **Identificação experimental** e associe um alerta ao animal. Ocorrências pendentes e alertas de simulação vinculados a um animal permitem a comparação.
2. No celular, abra **Alertas** pelo endereço HTTPS do AgroVigia com conexão. Aguarde a mensagem informando que há alertas com referências para comparar sem conexão. O navegador guarda o modelo uma vez (aproximadamente 22 MB incluindo o runtime) e baixa as imagens dos alertas com até quatro referências por animal.
3. Abra **Alertas baixados neste celular** e use **Tirar foto e comparar** ou **Escolher foto** no cartão do animal. A comparação acontece no aparelho. Enquadre um único bovino de um ângulo parecido com as referências. O resultado indica uma possível correspondência visual e exige conferência humana.

**Manter offline** preserva um pacote até remoção manual. Os demais têm prazo local de sete dias, renovado enquanto houver atualizações online do alerta pendente. Para uso no celular, preserve os dados do site no navegador e acesse sempre pelo mesmo endereço.

A comparação offline usa o YOLO11n em ONNX e ONNX Runtime Web 1.22.0 (WebAssembly, uma thread). O descritor vem das camadas intermediárias do detector e o limite de similaridade é experimental. É possível reproduzir o arquivo ONNX instalando o pacote `onnx` no ambiente Python e executando `.venv/Scripts/python.exe ai/exportar_comparacao_offline.py`. A licença do runtime acompanha os arquivos em `public/assets/comparacao`.

Para preparar a IA em outro computador Windows, com Python 3.11 e acesso à internet, na pasta do projeto execute:

```powershell
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r ai/requirements.txt
New-Item -ItemType Directory -Force ai/models
.\.venv\Scripts\python.exe -c "import urllib.request; urllib.request.urlretrieve('https://github.com/ultralytics/assets/releases/download/v8.3.0/yolo11n.pt', 'ai/models/yolo11n.pt')"
```

Depois da preparação, a análise funciona localmente sem baixar o modelo a cada uso. A execução pode demorar, especialmente na primeira análise. O pacote e os modelos da Ultralytics têm opções de licença AGPL-3.0 ou Enterprise; analisem a licença antes de distribuir ou comercializar o projeto. Imagens e dados ficam em `storage`, que deve ser incluída nas cópias de segurança. A versão atual não possui autenticação e deve ser usada apenas em ambiente local confiável.

Ao abrir o cadastro pela primeira vez, o PHP cria automaticamente `storage/agrovigia.sqlite` e a tabela `animais`, sem apagar registros existentes. A pasta `storage` fica fora de `public` e o banco é ignorado pelo Git. Para preservar o banco e as fotos, pare o servidor e os demais programas que usem os dados e copie a pasta `storage` inteira para outro local. A aba **Configurações** apresenta instruções de cópia e restauração. Os registros são locais neste computador.

Este servidor é destinado ao desenvolvimento local. O endereço `127.0.0.1` funciona no próprio computador. Para testar no celular será necessário configurar acesso apropriado e atender aos requisitos de HTTPS para recursos como câmera e PWA.

## Estrutura

```text
AgroVigia/
├── public/             Arquivos acessíveis pelo navegador
│   ├── index.php       Página inicial
│   └── assets/css/     Estilos da interface
├── src/                Conexão com SQLite e regras em PHP
├── storage/            Banco SQLite local
├── ai/                 Detecção e comparação experimental de imagens
└── README.md
```

## Limitações atuais

- As câmeras não transmitem vídeo; as imagens são importadas manualmente.
- A detecção conta possíveis bovinos; não reconhece ferimentos ou doenças.
- A comparação individual é experimental, depende de fotos de referência e não confirma identidade.
- Os avisos móveis são demonstrativos e dependem de a tela de alertas permanecer aberta. Notificações do sistema exigem HTTPS e permissão do navegador.
- Os formulários de análise online usam o servidor. A comparação em **Alertas baixados** usa o modelo experimental no navegador, disponível após a preparação online.
