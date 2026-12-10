# Pesquisa de reidentificação individual

## Objetivo

Pesquisar modelos que comparem imagens de um mesmo bovino e apresentem candidatos para confirmação humana. A funcionalidade existente em `ai/comparar.py` usa características de um detector genérico e continua experimental; não é adequada para confirmação automática nem diagnóstico.

## Fontes pesquisadas

- [MegaDescriptor-T-224](https://huggingface.co/BVRA/MegaDescriptor-T-224): modelo genérico de reidentificação animal. O cartão informa licença CC BY-NC 4.0, restrita a uso não comercial. O teste local é acadêmico; antes de qualquer uso comercial, examinar as condições do modelo e dos dados.
- [OpenCowID](https://github.com/neis-lab/OpenCowID): pesquisa de reidentificação de vacas leiteiras. É necessário verificar implementação, pesos, licenças e adequação às imagens reais antes de integrá-lo.
- [OpenCows2020](https://data.bris.ac.uk/data/dataset/10m32xl88x2b61zlkkgz3fml17): imagens de vacas Holandesas, principalmente vistas de cima, com identificação individual. A licença indicada pelo repositório é para uso não comercial. Os recortes locais utilizados não representam pastagens de corte nem são um teste independente para um modelo que possa ter sido treinado no mesmo conjunto.
- [Cattely](https://github.com/aideep1400/Cattely-Cattle-Face-Images-Dataset): imagens frontais de rostos de bovinos; verificar licenciamento antes de qualquer redistribuição ou uso comercial.

## Achados iniciais

O YOLO genérico não detectou bovinos em seis recortes de corpo do OpenCows2020 no limiar habitual de 0,35. Ao testar limiar 0,05 e resolução de entrada 1280, detectou um dos seis. Esses recortes já eram imagens individuais pequenas; o experimento não mede desempenho em quadros completos das câmeras.

Ao contornar apenas para pesquisa a etapa de detecção, o descritor genérico atual classificou incorretamente as duas imagens de consulta disponíveis entre quatro referências. Amostra insuficiente para estimar precisão geral. Nunca tratar recortes manuais como prova de que o fluxo automático funciona.

## Comparação exploratória com MegaDescriptor

Foi avaliado localmente o checkpoint `BVRA/MegaDescriptor-T-224`, revisão `3ea58ff6c6195bc748bb86c111ff40c32bdddcba`, em recortes já existentes do OpenCows2020. A galeria continha uma imagem para cada uma de quatro identidades; havia uma segunda imagem para cada uma de duas identidades. Para os mesmos dois casos em que o descritor genérico errou, o MegaDescriptor colocou a identidade esperada em primeiro lugar (2 de 2). As imagens foram redimensionadas para 224 x 224, normalizadas com média e desvio 0,5 e comparadas por similaridade de cosseno. O detector foi contornado nesta comparação: os resultados não representam o funcionamento completo por câmera.

Trata-se de duas consultas, insuficientes para medir precisão. O modelo declara pré-treinamento em conjuntos de reidentificação animal, incluindo conjuntos de bovinos; o OpenCows2020 pode ter contribuído para o treinamento. Portanto, não é um teste independente nem demonstra generalização para outros animais ou fazendas. A licença do modelo é CC BY-NC 4.0, para uso não comercial, e a licença do conjunto também restringe o uso comercial. Nenhum modelo de pesquisa foi integrado ao aplicativo de uso normal.

O checkpoint é compatível com uma implementação antiga do `timm`. Para a experiência, `timm==0.6.13` foi instalado apenas em `.verificacao/timm_legacy`, e o carregamento foi realizado com `torch.load(..., weights_only=True)`. Scripts, fotos e pesos da experiência estão na pasta ignorada `.verificacao`; não são parte do aplicativo.

### Amostra ampliada de rostos

Foi feita uma segunda comparação com 20 imagens do conjunto Cattely: dez identidades, com uma imagem de referência e uma imagem de consulta por animal. As imagens são recortes frontais extraídos de vídeos e podem ser correlacionadas; não foram comprovadamente separadas por dia, vídeo ou câmera. Não há teste de rejeição de animais desconhecidos. A possível presença dessas imagens ou de dados relacionados no treinamento dos modelos não foi verificada.

O MegaDescriptor apresentou a identidade correta em primeiro lugar em 7 de 10 consultas e entre os três primeiros candidatos em 10 de 10. O descritor genérico do YOLO apresentou o correto em primeiro lugar em 4 de 10 e entre os três primeiros em 7 de 10. A galeria tinha somente dez animais conhecidos. Os dois métodos receberam os recortes diretamente, sem executar o detector; portanto, os resultados medem apenas a ordenação de candidatos nesses recortes e não a precisão do AgroVigia de ponta a ponta.

O YOLO usado pela aplicação não detectou o animal em sete de oito imagens faciais previamente verificadas do mesmo conjunto. Assim, a integração atual não consegue necessariamente processar os recortes avaliados. Os escores não são probabilidades e não há limiar validado para afirmar identidade. Amostra pequena, fotos potencialmente correlacionadas, ausência de desconhecidos e possível sobreposição com o treinamento impedem generalizar os resultados para uma fazenda.

A coleta e a avaliação locais estão em `.verificacao/buscar_fotos.py`, `.verificacao/avaliar_ampliado.py` e `.verificacao/resultado_ampliado.json`; arquivos de pesquisa e pesos permanecem fora do aplicativo. O MegaDescriptor tem licença CC BY-NC 4.0, e as condições de uso e distribuição do Cattely devem ser verificadas antes de reutilização. Não foi treinado nem integrado novo modelo ao aplicativo.

## Protocolo proposto

1. Selecionar pontos reais de câmera e registrar vídeos autorizados em condições diferentes; coletar também imagens de celular com orientação e distância variadas.
2. Associar os animais a identidades verdadeiras de referência, com confirmação de pessoas responsáveis; registrar horário, câmera, ângulo e evento de captura.
3. Separar aquisição por sessão, dia e câmera entre desenvolvimento, calibração e teste final. Identidades desconhecidas devem permanecer fora da galeria na avaliação aberta; evitar recortes consecutivos do mesmo vídeo nos dois lados da avaliação.
4. Medir separadamente detecção e reidentificação: animais não detectados, falsos positivos, proporção correta no primeiro candidato e entre os três primeiros, rejeição de desconhecidos, falsos vínculos, cobertura e tempo por imagem. Relatar denominadores e condições dos experimentos.
5. Calibrar limiares de rejeição apenas no conjunto de calibração; registrar versão do modelo, configurações, origem e licença. Não converter similaridade diretamente em probabilidade.
6. Após avaliação independente, desenvolver proposta de integração opcional e offline, sujeito a licença, capacidade de processamento e confirmação do produtor. Manter saída “não identificado”.

## Etapas para a câmera

O detector atual espera cenas que contenham animais inteiros e pode falhar em recortes próximos. Reunir quadros reais da posição de câmera proposta, rotular animais visíveis e medir o detector nas condições de distância, luz, sobreposição e raça pretendidas. Avaliar ajustes e treinamento apenas com dados de desenvolvimento; reservar gravações independentes para validação. Limiar reduzido pode aumentar falsos positivos, então não deve ser ativado em produção sem medição.
