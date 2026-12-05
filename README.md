# Books Scraper API

Scraper do [Books to Scrape](https://books.toscrape.com) que coleta os 1000 livros do site em segundo plano, grava tudo em MySQL sem duplicar, guarda o histórico de preços e expõe os dados numa API REST.

**Stack:** PHP 8.4, Laravel 13, MySQL 8.4, filas do Laravel, Docker Compose e PHPUnit.

## Como rodar

Só é preciso ter Docker com o Compose.

```bash
git clone https://github.com/GabrielBruno7/books-scraper-api.git
cd books-scraper-api
docker compose up -d
```

O primeiro `up` leva cerca de um minuto: faz o build, cria o `.env`, gera a chave e roda as migrations sozinho.

| Serviço | Endereço |
| --- | --- |
| API | http://localhost:8080 |
| Documentação OpenAPI | http://localhost:8080/docs/api |
| Grafana (sem login) | http://localhost:3000 |

Abra o Grafana antes de disparar a coleta: o dashboard atualiza a cada 10 segundos e mostra a coleta avançando página a página.

```bash
curl -X POST localhost:8080/scrape    # 202, com o id da coleta
curl localhost:8080/scrape/1          # status e progresso
curl 'localhost:8080/books?category=poetry&min_rating=4&sort=-price'
```

Para testar as rotas no Postman, importe [`docs/postman/books-scraper-api.postman_collection.json`](docs/postman/books-scraper-api.postman_collection.json): ela traz todas as rotas, exemplos de filtros e testes automáticos. Rode o **Start scrape** primeiro e espere a coleta terminar.

## Endpoints

| Método | Rota | Descrição |
| --- | --- | --- |
| `POST` | `/scrape` | Inicia uma coleta em segundo plano. `202`, ou `409` se já houver uma em andamento |
| `GET` | `/scrape/{id}` | Status, progresso, contadores e falhas da coleta |
| `GET` | `/books` | Listagem paginada com filtros |
| `GET` | `/books/{id}` | Livro com categoria e histórico de preços |
| `GET` | `/categories` | Categorias com a quantidade de livros (os slugs do filtro) |
| `GET` | `/health` | Banco, fila e última coleta |

Filtros de `/books`: `title` (busca por parte do título), `category` (slug), `min_price` e `max_price`, `min_rating` (1 a 5), `sort` (`price`, `-price`, `rating`, `-rating` ou `title`), `per_page` (até 100) e `page`. Parâmetro inválido responde `422`. Há um limite de 60 requisições por minuto por IP.

## Como funciona

```
POST /scrape ──► cria a coleta (pending) e enfileira StartScrapeRun ──► responde 202
                     │
                     ▼  worker
StartScrapeRun: lê a página 1, descobre o total de páginas (50)
                     │
                     ▼  dividido entre os workers
Bus::batch com 50 jobs ScrapeCataloguePage, um por página:
  20 páginas de livro em paralelo ──► parser ──► grava pelo UPC (cria, atualiza ou mantém)
                     │
                     ▼
finally do batch: completed | completed_with_errors | failed
```

## Decisões técnicas

- **Laravel**, porque é a stack da VExpenses e porque já traz o que o problema pede (fila, batch, cliente HTTP com paralelismo e retry, lock, validação e migrations) sem montar peça por peça.
- **Dados da página de cada livro.** A listagem não tem categoria, estoque numérico nem UPC; ela serve só para descobrir as URLs.
- **Um job por página do catálogo, num `Bus::batch`.** Dá progresso real, isola falhas e escala com mais workers. As páginas de livro são buscadas em paralelo, com retry só para falhas passageiras.
- **Sem duplicidade pelo UPC**, com índice único. Cada livro é criado ou atualizado numa transação, e cada mudança de preço vira uma linha no histórico.
- **Preço em centavos inteiros**, convertido do texto sem passar por float. Na API ele sai como string (`"51.77"`).
- **Uma coleta por vez**, garantida por um lock. Se o worker morrer, a coleta parada há 5 minutos é marcada como `abandoned` e libera a próxima.
- **Fila no próprio MySQL** (driver `database`): uma coleta por vez não justifica um Redis.

O porquê de cada escolha, as alternativas descartadas, a configuração e a observabilidade estão em [`docs/decisoes-tecnicas.md`](docs/decisoes-tecnicas.md).

## Desempenho

A coleta escala com o número de workers, porque cada página do catálogo é um job. Para subir mais workers: `docker compose up -d --scale worker=4`.

| Workers | Tempo para coletar os 1000 livros |
| --- | --- |
| 1 | 81 a 109 s |
| 2 | 62 a 71 s |
| 4 | 34 a 38 s |
| 10 | 12 a 23 s |

Duas coletas por linha, com o banco zerado e sem nenhuma falha. A variação vem do tempo de resposta do site.

## Testes

```bash
docker compose exec app php artisan test     # 91 testes, sem acesso à rede
docker compose exec app ./vendor/bin/pint --test
```

Cobrem os parsers (contra páginas reais salvas), o fluxo completo da coleta com fila, a deduplicação e o histórico de preços, e todos os endpoints. Para validar à mão há um [plano de testes](docs/plano-de-testes.md) e uma [collection do Postman](docs/postman).

## Uso de IA no desenvolvimento

Usei o [Claude Code](https://claude.com/claude-code) (Claude Opus 5.5) durante todo o projeto, e o ChatGPT pontualmente, como segunda opinião.

- **O que ficou comigo:** a stack, os diferenciais e as decisões de arquitetura. Antes do código, pedi que a IA me questionasse sobre o plano; ela propunha opções e eu decidia (formato do job, chave de unicidade, formato do preço, `409` para coleta concorrente, falhas parciais). Discordei de algumas recomendações, como a de descartar o Grafana, e elas mudaram.
- **O que a IA fez:** a maior parte do código, dos testes e da documentação, seguindo essas decisões. Também rodou os testes e coletas reais a cada etapa e encontrou bugs no caminho, como a ordem entre o `finally` do batch e o `failed()` do job, e o log criado como root que travava o worker.
- **Como validei:** testei o projeto em condições reais e levei o que encontrei para a IA investigar. Ao escalar para 5 workers, encontrei uma condição de corrida na criação de categorias; reproduzimos o erro com duas conexões no MySQL, corrigimos e cobrimos com teste. Também partiram de mim a busca por título, a medição de tempo por número de workers e a revisão dos painéis do Grafana, que estavam mostrando "No data"; e foi questionando o retry que chegamos a repetir só as falhas passageiras.

As regras que passei para a IA (convenções, comandos e armadilhas do projeto) estão registradas no [`CLAUDE.md`](CLAUDE.md). Revisei o resultado e consigo explicar cada decisão. O histórico de PRs mostra a construção passo a passo.
