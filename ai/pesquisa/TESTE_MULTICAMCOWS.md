# Teste exploratório: MegaDescriptor e MultiCamCows2024

## Amostra e método

Foram baixados recortes individuais da base pública [MultiCamCows2024](https://data.bristol.ac.uk/data/dataset/2inu67jru7a6821kkgehxg3cv2), de 15/08/2023. O experimento comparou imagens com sufixo `_1` na galeria e `_2` nas consultas, interpretados aqui como câmeras diferentes; essa interpretação do sufixo ainda precisa ser confirmada na documentação original. As fotos de cada par estão na mesma pasta de trajetória diária, conforme a organização do conjunto. Portanto, este não é um teste de dias diferentes e as imagens podem ter sido feitas em sequência próxima.

O MegaDescriptor-T-224 foi executado sobre recortes fornecidos pelo conjunto, sem passar pelo detector do AgroVigia. Cada animal da galeria teve uma foto de referência. A similaridade foi medida pela distância cosseno entre descritores normalizados; a primeira sugestão corresponde à maior similaridade. Os modelos e imagens foram usados apenas para pesquisa; observar as restrições não comerciais de suas licenças antes de qualquer uso comercial.

Galeria: 004, 007, 009, 016, 021, 033. Calibração: consultas conhecidas 004, 007 e 009; desconhecidas 043 e 056. Avaliação: consultas conhecidas 016, 021 e 033; desconhecidas 065 e 079. Um limiar exploratório de 0,419653 foi escolhido um milionésimo acima da maior similaridade dos dois desconhecidos de calibração, antes de examinar os resultados da avaliação. É uma escolha ilustrativa, não um limiar validado; as consultas de calibração e avaliação compartilham a mesma galeria.

## Resultados

Na calibração, 1 dos 3 conhecidos foi sugerido corretamente em primeiro lugar e aceito; os outros 2 foram rejeitados. Os 2 desconhecidos da calibração foram rejeitados, como esperado pelo modo de escolha do limiar.

Na avaliação, os 3 conhecidos tiveram a identidade correta em primeiro lugar e foram aceitos. Um dos 2 desconhecidos foi rejeitado; o outro (065) foi aceito incorretamente como 033. Sem limiar, ambos receberiam uma sugestão da galeria. Considerando todos os 6 conhecidos, sem aplicar o limiar, houve 4 primeiras sugestões corretas em 6 consultas; esta contagem inclui a calibração e não é uma avaliação independente de desempenho.

## Limitações

O conjunto é muito pequeno para estimar taxas confiáveis. O limite foi ajustado com apenas dois desconhecidos. Os animais são holandeses, fotografados em ambiente interno e de cima, e podem não representar o rebanho ou as câmeras do AgroVigia. A presença dessas imagens ou de imagens relacionadas no treinamento do modelo não foi verificada. Não foram medidos desempenho em vídeo bruto, detecção, iluminação de campo nem operação no celular. A confirmação humana continua necessária.

O código e os resultados completos estão na pasta local ignorada `.verificacao/`, em `avaliar_multicam.py` e `resultado_multicam.json`. Nenhum cadastro do AgroVigia foi alterado.
