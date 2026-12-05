# Decisões técnicas em detalhe

Complemento do [README](../README.md): o porquê de cada escolha, o ciclo de vida da coleta, configuração, observabilidade e testes.

## Sumário

- [Coleta](#coleta), [dados](#dados), [API](#api) e [código](#código)
- [Alternativas descartadas](#alternativas-descartadas)
- [Ciclo de vida de uma coleta](#ciclo-de-vida-de-uma-coleta)
- [Filtros e formato da resposta](#filtros-de-get-books)
- [Configuração](#configuração)
- [Observabilidade](#observabilidade)
- [Testes](#testes)
- [Limitações e próximos passos](#limitações-e-próximos-passos)

## Coleta

- **Os dados vêm da página de cada livro, não da listagem.** A listagem só tem título, preço, avaliação e "In stock". Categoria, estoque com número ("In stock (22 available)") e UPC só existem na página do livro. A listagem serve para descobrir as URLs e o total de páginas.
- **Um job por página do catálogo, num `Bus::batch`.** O `POST /scrape` cria a coleta e enfileira `StartScrapeRun`, que lê o total de páginas e dispara um batch com 50 jobs `ScrapeCataloguePage`. Isso dá progresso real (`processed_pages / total_pages`), isola falhas (uma página quebrada não derruba as outras) e permite escalar com mais workers. No fim do batch, o callback `finally` fecha a coleta com o status final.
- **Escala medida** (tabela no README): de 81 a 109 s com 1 worker até 12 a 23 s com 10. O ganho não é linear porque o primeiro job, que lê o total de páginas, roda sozinho, e o tempo de resposta do site varia. Acima de 50 workers não há ganho: são 50 jobs.
- **Páginas de livro em paralelo com `Http::pool`**, até 10 por vez, com timeout e `User-Agent` próprio. As tentativas ficam no cliente HTTP, não no job: repetir o job inteiro contaria de novo os livros já gravados.
- **Retry só para falhas passageiras:** até 3 tentativas para erro de conexão ou timeout, `5xx` e `429`, com a espera dobrando a cada vez (500 ms, depois 1 s). Um `404` ou `403` não é repetido, porque a resposta seria a mesma.
- **Falha registrada antes de relançar a exceção.** O Laravel executa o `finally` do batch antes do `failed()` do job. Se a falha da página fosse registrada no `failed()`, a coleta fecharia como `completed` sem enxergá-la. Há um teste para esse caso.
- **Fila no driver `database`.** Uma coleta por vez não justifica Redis; a fila fica no próprio MySQL e o compose tem um container a menos.
- **Uma coleta por vez.** Um lock no cache garante que duas requisições simultâneas não iniciem duas coletas; com uma em andamento, `POST /scrape` responde `409` com o id dela.
- **Coleta parada é abandonada.** Cada página processada atualiza o `updated_at` da coleta, que funciona como sinal de vida: uma página leva poucos segundos, então 5 minutos sem atualização significam que ninguém está trabalhando nela. A verificação acontece no `POST /scrape`, que é onde a coleta parada atrapalharia; assim não é preciso um agendador só para isso.

## Dados

- **Livro único pelo UPC**, com índice único no banco. É o identificador natural do produto; a URL tem um slug que pode mudar. A URL também é guardada.
- **Sem duplicidade e com atualização:** cada livro é buscado pelo UPC e criado ou atualizado numa transação. A coleta conta separadamente os criados, os atualizados e os que vieram iguais.
- **Preço em centavos inteiros (`price_cents`)**, com o value object `Money` fazendo a conversão a partir do texto (`"51.77"` → `5177`), sem passar por float. Na API o preço sai como string decimal (`"51.77"`), que não perde precisão em nenhum cliente, junto com `currency`. A moeda vem da configuração e não é uma coluna, porque o site inteiro é em libra; se surgir uma segunda moeda, aí sim ela vira coluna.
- **Categoria criada fora da transação do livro.** Com vários workers, dois podem tentar criar a mesma categoria ao mesmo tempo; o índice único barra o segundo, e o `createOrFirst` busca a que o primeiro criou. Dentro de uma transação essa busca falhava: no isolamento padrão do MySQL (`REPEATABLE READ`), a transação só enxerga o banco como estava na primeira leitura. Por isso a categoria é resolvida antes de abrir a transação que grava o livro.
- **Histórico de preços** em `price_history_entries`: o primeiro preço visto e depois cada mudança, ligados à coleta que os registrou. Mudanças de título, estoque ou avaliação atualizam o livro sem gerar histórico.
- **`last_seen_at`** marca a última coleta em que o livro apareceu. Livros que somem do site não são apagados; essa coluna permite identificá-los depois.
- **Falhas em tabela própria (`scrape_failures`)**, uma linha por URL com o motivo. Com vários workers gravando ao mesmo tempo, anexar falhas numa coluna JSON geraria condição de corrida.

## API

- **Rotas na raiz** (`/scrape`, `/books`), sem o prefixo `/api`, exatamente como o enunciado descreve.
- **Filtro de categoria por slug** (`?category=poetry`), mais legível que id, com `GET /categories` para descobrir os valores. Categoria inexistente devolve lista vazia, como qualquer filtro sem resultado.
- **Busca por título com `LIKE '%termo%'`.** Não usa índice, então o banco percorre a tabela; com 1000 livros é instantâneo. Com milhões de registros, o caminho seria um índice `FULLTEXT` ou um motor de busca.
- **Validação em Form Request**, formato da resposta em API Resources e controllers finos. O preço do filtro é validado com no máximo duas casas e convertido para centavos antes da consulta.
- **Sem autenticação**: o enunciado não pede e ela dificultaria a avaliação. Em produção, o `POST /scrape` ficaria atrás de autenticação.

## Código

- **Separação de responsabilidades:** os parsers só recebem HTML e devolvem dados; o `PageFetcher` é uma interface com uma implementação HTTP, trocável nos testes; o `ScrapedBookRecorder` só grava; o `CataloguePageScraper` só orquestra uma página; os logs ficam num listener de eventos, sem que a coleta saiba que eles existem.
- **Sem comentários no código.** A intenção fica nos nomes de classes, métodos e testes.
- **Uma PR por etapa**, com commits pequenos e descrição do que muda e de como testar. O histórico do repositório conta a construção passo a passo.

## Alternativas descartadas

- **Percorrer o site pelas categorias:** daria a categoria sem abrir cada livro, mas continuaria sem o estoque numérico e sem o UPC.
- **Um único job sequencial:** mais simples, mas sem progresso por página, sem isolamento de falhas e sem paralelismo entre workers.
- **Prometheus:** com PHP-FPM, que não guarda estado entre requisições, exigiria armazenamento compartilhado para os contadores e mais dois containers. As métricas já ficam no banco, então o Grafana lê direto do MySQL.
- **Página de dashboard própria em Blade:** substituída pelo Grafana, que entrega mais com menos código.

## Ciclo de vida de uma coleta

```
pending ──► running ──► completed
                   ├──► completed_with_errors   (algum livro ou página falhou, mas houve dados)
                   └──► failed                  (nada foi coletado, por exemplo site fora do ar)

pending/running ──► abandoned                   (sem progresso por SCRAPER_STALE_AFTER_MINUTES)
```

Se o worker morrer no meio de uma coleta, ela deixaria de progredir e ficaria `running` para sempre, bloqueando novas coletas. Por isso, quando chega um `POST /scrape` e a coleta em andamento está há mais de 5 minutos sem progresso, ela é marcada como `abandoned` (com o motivo em `error_message`), o batch dela é cancelado e a nova coleta começa. Se o worker voltar depois, os jobs restantes da coleta abandonada são pulados, sem reabri-la.

## Filtros de `GET /books`

| Parâmetro | Exemplo | Regra |
| --- | --- | --- |
| `title` | `light` | Busca por parte do título, sem diferenciar maiúsculas de minúsculas. `%` e `_` são tratados como texto, não como curinga |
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
  "last_seen_at": "2026-12-04T19:30:04.000000Z",
  "created_at": "2026-12-04T19:30:04.000000Z",
  "updated_at": "2026-12-04T19:30:04.000000Z"
}
```

`GET /books/{id}` traz também `price_history`, do preço mais recente para o mais antigo, com a coleta que registrou cada um.

## Configuração

O MySQL fica exposto em `localhost:3307` (usuário `books`, senha `secret`, banco `books`). Comandos úteis:

```bash
docker compose logs -f worker     # logs JSON da coleta
docker compose down -v            # derruba tudo e apaga o banco
```

Tudo tem valor padrão; dá para sobrescrever no `.env`:

| Variável | Padrão | O que controla |
| --- | --- | --- |
| `SCRAPER_CONCURRENCY` | `10` | Páginas de livro buscadas ao mesmo tempo por worker |
| `SCRAPER_TIMEOUT_SECONDS` | `10` | Timeout de cada requisição |
| `SCRAPER_TRIES` | `3` | Tentativas por página antes de registrar falha |
| `SCRAPER_RETRY_DELAY_MS` | `500` | Espera antes da segunda tentativa; dobra a cada nova tentativa |
| `SCRAPER_STALE_AFTER_MINUTES` | `5` | Minutos sem progresso para uma coleta ser considerada abandonada |
| `SCRAPER_USER_AGENT` | `BooksScraperAPI/1.0 (technical challenge)` | Identificação do scraper |
| `SCRAPER_CATALOGUE_PAGE_URL` | `https://books.toscrape.com/catalogue/page-{page}.html` | Modelo da URL das páginas do catálogo |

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

91 testes, sem acesso à rede:

- **Parsers**, contra páginas reais do site salvas em `tests/Fixtures` (primeira e última página do catálogo e uma página de livro), incluindo livro sem estoque e página quebrada.
- **Cliente HTTP** com `Http::fake`: retry só em falhas passageiras (`5xx`, `429`, conexão) e nunca em `404`, espera dobrando, `User-Agent`, status de erro, site inacessível e busca em paralelo.
- **Gravação**: criação, nova coleta sem duplicar, preço novo gerando histórico, outras mudanças sem histórico e categoria criada fora da transação do livro (a condição de corrida entre workers).
- **Fluxo completo da coleta** com fila `database` e worker de verdade, simulando o site: coleta completa, segunda coleta sem duplicar, livro que falha, página que falha e site fora do ar.
- **Coleta abandonada**: coleta parada liberando uma nova, batch cancelado, coleta com progresso recente ainda bloqueando, e coleta abandonada que não é reaberta quando o worker volta.
- **Endpoints**: `202`/`409`/`404` da coleta, paginação, cada filtro (incluindo a busca por título com `%` e `_` tratados como texto), filtros combinados, ordenação, validações (`422`), detalhe com histórico, categorias e `/health`.
- `Money`, logs e eventos.

## Limitações e próximos passos

- **Coleta parada só é detectada no próximo `POST /scrape`:** até lá, `GET /scrape/{id}` continua mostrando `running`. Um comando agendado a cada minuto resolveria, ao custo de um container de agendador.
- **Livros removidos do site** não são marcados; o `last_seen_at` já permite identificá-los.
- **Agendamento:** a coleta só roda sob demanda; um `schedule` diário no Laravel resolveria.
- **Autenticação** no `POST /scrape` em um ambiente real.
