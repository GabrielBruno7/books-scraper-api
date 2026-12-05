# Books Scraper API

Scraper do [Books to Scrape](https://books.toscrape.com) que coleta os 1000 livros do site em segundo plano, grava tudo em MySQL sem duplicar, guarda o histórico de preços e expõe os dados numa API REST.

**Stack:** PHP 8.4, Laravel 13, MySQL 8.4, filas do Laravel (driver `database`), Docker Compose, PHPUnit, Grafana.

## Sumário

- [Como rodar](#como-rodar)
- [Endpoints](#endpoints)
- [Decisões técnicas](#decisões-técnicas)
- [Observabilidade](#observabilidade)
- [Testes](#testes)
- [Limitações e próximos passos](#limitações-e-próximos-passos)
- [Uso de IA no desenvolvimento](#uso-de-ia-no-desenvolvimento)

## Como rodar

Só é preciso ter Docker com o Compose.

```bash
git clone git@github.com:GabrielBruno7/books-scraper-api.git
cd books-scraper-api
docker compose up -d
```

O primeiro `up` faz o build da imagem e leva cerca de um minuto. O container da aplicação cria o `.env` a partir do `.env.example`, gera a chave e roda as migrations sozinho; o worker e o nginx só sobem depois disso.

| Serviço | Endereço | Para quê |
| --- | --- | --- |
| API | http://localhost:8080 | Endpoints REST |
| Documentação da API | http://localhost:8080/docs/api | OpenAPI gerado do código (Scramble) |
| Grafana | http://localhost:3000 | Dashboard das coletas e do catálogo, sem login |
| MySQL | `localhost:3307` | Usuário `books`, senha `secret`, banco `books` |

### Primeira coleta

```bash
curl -X POST localhost:8080/scrape
# 202 Accepted, com o id da coleta no corpo e no header Location

curl localhost:8080/scrape/1
# status, progresso por página e contadores
```

Com um worker a coleta completa leva por volta de 2 minutos e 15 segundos (50 páginas do catálogo + 1000 páginas de livro). Para acelerar, suba mais workers; o batch distribui as páginas entre eles. Com 3 workers a coleta caiu para cerca de 46 segundos:

```bash
docker compose up -d --scale worker=3
```

Depois disso, `curl 'localhost:8080/books?category=poetry&sort=-price'` já devolve dados.

### Comandos úteis

```bash
docker compose exec app php artisan test     # suíte de testes
docker compose exec app ./vendor/bin/pint    # padronização de código
docker compose logs -f worker                # logs JSON da coleta
docker compose down -v                       # derruba tudo e apaga o banco
```

### Configuração

Tudo tem valor padrão; dá para sobrescrever no `.env`:

| Variável | Padrão | O que controla |
| --- | --- | --- |
| `SCRAPER_CONCURRENCY` | `10` | Páginas de livro buscadas ao mesmo tempo por worker |
| `SCRAPER_TIMEOUT_SECONDS` | `10` | Timeout de cada requisição |
| `SCRAPER_TRIES` | `3` | Tentativas por página antes de registrar falha |
| `SCRAPER_RETRY_DELAY_MS` | `500` | Espera entre tentativas |
| `SCRAPER_STALE_AFTER_MINUTES` | `5` | Minutos sem progresso para uma coleta ser considerada abandonada |
| `SCRAPER_USER_AGENT` | `BooksScraperAPI/1.0 (technical challenge)` | Identificação do scraper |
| `SCRAPER_CATALOGUE_PAGE_URL` | `https://books.toscrape.com/catalogue/page-{page}.html` | Modelo da URL das páginas do catálogo |

## Endpoints

Todas as respostas são JSON. Limite de 60 requisições por minuto por IP. A documentação completa, com schemas, fica em http://localhost:8080/docs/api, e há uma collection do Postman em [`docs/postman`](docs/postman).

| Método | Rota | Descrição |
| --- | --- | --- |
| `POST` | `/scrape` | Inicia uma coleta em segundo plano. `202` com a coleta, ou `409` com a coleta que já está em andamento (a não ser que ela esteja parada, veja abaixo) |
| `GET` | `/scrape/{id}` | Status, progresso, contadores, falhas e duração da coleta |
| `GET` | `/books` | Listagem paginada com filtros e ordenação |
| `GET` | `/books/{id}` | Livro com categoria e histórico de preços |
| `GET` | `/categories` | Categorias com a quantidade de livros (para descobrir os slugs do filtro) |
| `GET` | `/health` | Banco, fila e última coleta. `503` se o banco estiver fora |

### Filtros de `GET /books`

| Parâmetro | Exemplo | Regra |
| --- | --- | --- |
| `category` | `poetry` | Slug da categoria (veja `GET /categories`) |
| `min_price` / `max_price` | `10.50` | Faixa inclusiva em libras, no máximo 2 casas decimais; cada limite funciona sozinho |
| `min_rating` | `4` | Avaliação mínima, de 1 a 5 |
| `sort` | `-price` | `price`, `-price`, `rating`, `-rating` ou `title` (`-` = decrescente). Sem ele, ordena por id |
| `per_page` | `50` | De 1 a 100, padrão 20 |
| `page` | `2` | Página |

Parâmetro inválido responde `422` dizendo o campo. Os links de paginação preservam os filtros.

```bash
curl 'localhost:8080/books?category=poetry&min_price=10&max_price=30&min_rating=4&sort=-price'
```

Um livro na resposta:

```json
{
  "id": 1,
  "upc": "a897fe39b1053632",
  "title": "A Light in the Attic",
  "price": "51.77",
  "currency": "GBP",
  "stock": 22,
  "rating": 3,
  "category": { "id": 1, "name": "Poetry", "slug": "poetry" },
  "url": "https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html",
  "last_seen_at": "2026-12-04T19:30:04.000000Z"
}
```

`GET /books/{id}` traz também `price_history`, do preço mais recente para o mais antigo, com a coleta que registrou cada um.

### Ciclo de vida de uma coleta

```
pending ──► running ──► completed
                   ├──► completed_with_errors   (algum livro ou página falhou, mas houve dados)
                   └──► failed                  (nada foi coletado, por exemplo site fora do ar)

pending/running ──► abandoned                   (sem progresso por SCRAPER_STALE_AFTER_MINUTES)
```

Se o worker morrer no meio de uma coleta, ela deixaria de progredir e ficaria `running` para sempre, bloqueando novas coletas. Por isso, quando chega um `POST /scrape` e a coleta em andamento está há mais de 5 minutos sem progresso, ela é marcada como `abandoned` (com o motivo em `error_message`), o batch dela é cancelado e a nova coleta começa. Se o worker voltar depois, os jobs restantes da coleta abandonada são pulados, sem reabri-la.

## Decisões técnicas

### Coleta

- **Os dados vêm da página de cada livro, não da listagem.** A listagem só tem título, preço, avaliação e "In stock". Categoria, estoque com número ("In stock (22 available)") e UPC só existem na página do livro. A listagem serve para descobrir as URLs e o total de páginas.
- **Um job por página do catálogo, num `Bus::batch`.** O `POST /scrape` cria a coleta e enfileira `StartScrapeRun`, que lê o total de páginas e dispara um batch com 50 jobs `ScrapeCataloguePage`. Isso dá progresso real (`processed_pages / total_pages`), isola falhas (uma página quebrada não derruba as outras) e permite escalar com mais workers. No fim do batch, o callback `finally` fecha a coleta com o status final.
- **Páginas de livro em paralelo com `Http::pool`**, até 10 por vez, com timeout, 3 tentativas com espera e `User-Agent` próprio. As tentativas ficam no cliente HTTP, não no job: repetir o job inteiro contaria de novo os livros já gravados.
- **Falha registrada antes de relançar a exceção.** O Laravel executa o `finally` do batch antes do `failed()` do job. Se a falha da página fosse registrada no `failed()`, a coleta fecharia como `completed` sem enxergá-la. Há um teste para esse caso.
- **Fila no driver `database`.** Uma coleta por vez não justifica Redis; a fila fica no próprio MySQL e o compose tem um container a menos.
- **Uma coleta por vez.** Um lock no cache garante que duas requisições simultâneas não iniciem duas coletas; com uma em andamento, `POST /scrape` responde `409` com o id dela.
- **Coleta parada é abandonada.** Cada página processada atualiza o `updated_at` da coleta, que funciona como sinal de vida: uma página leva poucos segundos, então 5 minutos sem atualização significam que ninguém está trabalhando nela. A verificação acontece no `POST /scrape`, que é onde a coleta parada atrapalharia; assim não é preciso um agendador só para isso.

### Dados

- **Livro único pelo UPC**, com índice único no banco. É o identificador natural do produto; a URL tem um slug que pode mudar. A URL também é guardada.
- **Sem duplicidade e com atualização:** cada livro é buscado pelo UPC e criado ou atualizado numa transação. A coleta conta separadamente os criados, os atualizados e os que vieram iguais.
- **Preço em centavos inteiros (`price_cents`)**, com o value object `Money` fazendo a conversão a partir do texto (`"51.77"` → `5177`), sem passar por float. Na API o preço sai como string decimal (`"51.77"`), que não perde precisão em nenhum cliente, junto com `currency`. A moeda vem da configuração e não é uma coluna, porque o site inteiro é em libra; se surgir uma segunda moeda, aí sim ela vira coluna.
- **Histórico de preços** em `price_history_entries`: o primeiro preço visto e depois cada mudança, ligados à coleta que os registrou. Mudanças de título, estoque ou avaliação atualizam o livro sem gerar histórico.
- **`last_seen_at`** marca a última coleta em que o livro apareceu. Livros que somem do site não são apagados; essa coluna permite identificá-los depois.
- **Falhas em tabela própria (`scrape_failures`)**, uma linha por URL com o motivo. Com vários workers gravando ao mesmo tempo, anexar falhas numa coluna JSON geraria condição de corrida.

### API

- **Rotas na raiz** (`/scrape`, `/books`), sem o prefixo `/api`, exatamente como o enunciado descreve.
- **Filtro de categoria por slug** (`?category=poetry`), mais legível que id, com `GET /categories` para descobrir os valores. Categoria inexistente devolve lista vazia, como qualquer filtro sem resultado.
- **Validação em Form Request**, formato da resposta em API Resources e controllers finos. O preço do filtro é validado com no máximo duas casas e convertido para centavos antes da consulta.
- **Sem autenticação**: o enunciado não pede e ela dificultaria a avaliação. Em produção, o `POST /scrape` ficaria atrás de autenticação.

### Código

- **Separação de responsabilidades:** os parsers só recebem HTML e devolvem dados; o `PageFetcher` é uma interface com uma implementação HTTP, trocável nos testes; o `ScrapedBookRecorder` só grava; o `CataloguePageScraper` só orquestra uma página; os logs ficam num listener de eventos, sem que a coleta saiba que eles existem.
- **Sem comentários no código.** A intenção fica nos nomes de classes, métodos e testes.
- **Uma PR por etapa**, com commits pequenos e descrição do que muda e de como testar. O histórico do repositório conta a construção passo a passo.

### Alternativas descartadas

- **Percorrer o site pelas categorias:** daria a categoria sem abrir cada livro, mas continuaria sem o estoque numérico e sem o UPC.
- **Um único job sequencial:** mais simples, mas sem progresso por página, sem isolamento de falhas e sem paralelismo entre workers.
- **Prometheus:** com PHP-FPM, que não guarda estado entre requisições, exigiria armazenamento compartilhado para os contadores e mais dois containers. As métricas já ficam no banco, então o Grafana lê direto do MySQL.
- **Página de dashboard própria em Blade:** substituída pelo Grafana, que entrega mais com menos código.

## Observabilidade

- **Logs estruturados em JSON** no stderr (`docker compose logs -f worker`) e em `storage/logs/laravel.log`. Cada entrada leva o `scrape_run_id` e a página no contexto, que o Laravel propaga automaticamente para os jobs da fila:
  ```json
  {"message":"scrape.page_scraped","context":{"page":1,"books_created":20,"books_failed":0,"duration_ms":3709},"extra":{"scrape_run_id":3,"page":1}}
  ```
  Eventos: `scrape.started`, `scrape.page_scraped`, `scrape.book_failed`, `scrape.page_failed` e `scrape.finished`.
- **Métricas de cada coleta** gravadas em `scrape_runs` (páginas, criados, atualizados, sem mudança, falhas, início, fim) e `scrape_failures`.
- **Grafana** em http://localhost:3000, sem login, com um dashboard provisionado a partir do repositório: totais, histórico das coletas com duração, livros por avaliação, categoria e faixa de preço, últimas mudanças de preço e últimas falhas. Atualiza a cada 10 segundos, então dá para acompanhar uma coleta em andamento. Ele lê o MySQL com um usuário que só tem `SELECT`.
- **`GET /health`** para monitoração: banco, jobs pendentes, jobs com falha e status da última coleta.

## Testes

```bash
docker compose exec app php artisan test
```

81 testes, sem acesso à rede:

- **Parsers**, contra páginas reais do site salvas em `tests/Fixtures` (primeira e última página do catálogo e uma página de livro), incluindo livro sem estoque e página quebrada.
- **Cliente HTTP** com `Http::fake`: tentativas, `User-Agent`, status de erro, site inacessível e busca em paralelo.
- **Gravação**: criação, nova coleta sem duplicar, preço novo gerando histórico, outras mudanças sem histórico.
- **Fluxo completo da coleta** com fila `database` e worker de verdade, simulando o site: coleta completa, segunda coleta sem duplicar, livro que falha, página que falha e site fora do ar.
- **Coleta abandonada**: coleta parada liberando uma nova, batch cancelado, coleta com progresso recente ainda bloqueando, e coleta abandonada que não é reaberta quando o worker volta.
- **Endpoints**: `202`/`409`/`404` da coleta, paginação, cada filtro, filtros combinados, ordenação, validações (`422`), detalhe com histórico, categorias e `/health`.
- `Money`, logs e eventos.

Para conferir o padrão de código, como um CI faria: `docker compose exec app ./vendor/bin/pint --test`.

Para a verificação manual, ponta a ponta, há um [plano de testes](docs/plano-de-testes.md).

## Limitações e próximos passos

- **Coleta parada só é detectada no próximo `POST /scrape`:** até lá, `GET /scrape/{id}` continua mostrando `running`. Um comando agendado a cada minuto resolveria, ao custo de um container de agendador.
- **Livros removidos do site** não são marcados; o `last_seen_at` já permite identificá-los.
- **Agendamento:** a coleta só roda sob demanda; um `schedule` diário no Laravel resolveria.
- **Autenticação** no `POST /scrape` em um ambiente real.

## Uso de IA no desenvolvimento

Usei IA durante todo o projeto, e descrevo aqui como.

**Ferramenta:** [Claude Code](https://claude.com/claude-code), com o modelo Claude Opus 5.5, rodando no terminal com acesso ao repositório, ao Docker e ao GitHub. Usei também o ChatGPT pontualmente, como segunda opinião.

**O que ficou comigo:**

- A escolha da stack (PHP + Laravel + MySQL) e de quais diferenciais entrariam: Docker Compose, testes, histórico de preços e observabilidade.
- Antes de qualquer código, pedi que a IA me questionasse sobre o plano, rodada por rodada. Ela propunha opções com uma recomendação e eu decidia. Saíram daí, por exemplo, o formato do job, a chave de unicidade, o formato do preço, o 409 para coleta concorrente e o tratamento de falhas parciais.
- Discordei de algumas recomendações e elas mudaram. A IA tinha descartado o Grafana por imaginá-lo junto com Prometheus; questionei, e chegamos ao Grafana lendo direto do MySQL, no lugar de uma página própria.
- Levei a decisão sobre o formato do preço para o ChatGPT. Adotei a validação mais rígida do filtro que ele sugeriu e recusei a coluna de moeda.
- As regras de código: nenhum comentário, princípios SOLID, uma PR por etapa com commits pequenos, código em inglês e documentação em português.

**O que a IA fez:**

- Escreveu a maior parte do código, dos testes, das descrições das PRs e deste README, seguindo as decisões acima.
- Rodou os testes e o Pint a cada etapa e fez coletas reais contra o site para validar.
- Encontrou e corrigiu bugs durante o caminho, cada um com teste ou validação:
  - a ordem entre o `finally` do batch e o `failed()` do job;
  - o `max_price` sozinho sendo recusado;
  - ids de categoria com buracos causados pelo `createOrFirst`;
  - o healthcheck do MySQL liberando a aplicação antes da hora num volume novo;
  - logs em JSON vazando na saída dos testes.

Revisei o resultado e consigo explicar cada decisão. O histórico de PRs mostra a construção passo a passo.
