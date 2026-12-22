# Dados editoriais (src/data)

Estes JSONs são importados pelas páginas de Eventos, Ofertas, Preços e Gre-Nal
e **precisam estar versionados** para o site compilar a partir de um clone limpo.

> ⚠️ Os arquivos `eventos.json`, `ofertas.json`, `precos.json` e `grenal.json`
> neste repositório são **sementes vazias** (estruturas mínimas válidas), criadas
> porque os dados reais existiam só na máquina local e estavam fora do Git
> (a regra `data/` do `.gitignore` ignorava esta pasta).
> **Substitua cada arquivo pelos dados reais** e faça commit antes do próximo deploy,
> senão Eventos/Ofertas/Preços aparecem vazios e o Gre-Nal zerado.

Formatos esperados:

- `eventos.json`: lista de `{ nome, tipo, data (AAAA-MM-DD), dataFim (AAAA-MM-DD ou null), horario, local, cidade, descricao }`.
  Eventos cuja data final já passou são filtrados no build.
- `ofertas.json`: lista de `{ produto, categoria, mercado, preco, precoOriginal, desconto, validade (AAAA-MM-DD), destaque }`.
  Ofertas vencidas são filtradas no build.
- `precos.json`: `{ categorias: string[], mercados: string[], produtos: [{ nome, categoria, precos: { [mercado]: numero } }] }`.
- `grenal.json`: `{ totalJogos, vitoriasGremio, vitoriasInter, empates, golsGremio, golsInter, ultimosJogos: [{ data, campeonato, estadio, gremio, inter, destaque }] }`.
