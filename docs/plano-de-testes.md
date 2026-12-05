# Plano de testes manuais

Roteiro para conferir, ponta a ponta, cada requisito do desafio com a aplicação rodando. Os testes automatizados (`php artisan test`) cobrem as mesmas regras sem rede; este plano mostra o comportamento real, contra o site.

Antes de começar, defina `API=http://localhost:8080`. Para a parte de API há também a collection do Postman em [`docs/postman`](postman), que pode ser importada no Postman ou rodada com o Newman:

```bash
docker run --rm --network host -v "$PWD/docs/postman":/etc/newman postman/newman:6-alpine \
  run books-scraper-api.postman_collection.json
```

## 1. Ambiente

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 1.1 | `docker compose down -v && docker compose up -d` | Todos os containers sobem: `app` (healthy), `mysql` (healthy), `nginx`, `worker` e `grafana` (`docker compose ps`) |
| 1.2 | `curl $API/health` | `200` com `"database":"ok"`, fila zerada e `"last_scrape_run":null` |
| 1.3 | Abrir http://localhost:8080/docs/api | Documentação com as rotas `/scrape`, `/books` e `/categories` |
| 1.4 | Abrir http://localhost:3000 | Dashboard **Books Scraper** sem pedir login, com os painéis zerados |
| 1.5 | `docker compose exec app php artisan test` | `91 passed`, sem nenhuma linha de log no meio da saída |
| 1.6 | `ls -l storage/logs` | Os testes não criam `laravel.log`. Se o arquivo existir, a permissão é `-rw-rw-rw-`, para o worker (usuário `www-data`) conseguir escrever nele mesmo que um comando como root o tenha criado |

## 2. Coleta em segundo plano

Rode esta seção depois do passo 1.5: a coleta tem que funcionar mesmo depois dos testes, que rodam como root.

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 2.1 | `curl -i -X POST $API/scrape` | `202 Accepted`, `Location: http://localhost:8080/scrape/1` e `"status":"pending"`, respondido na hora |
| 2.2 | Repetir `curl -i -X POST $API/scrape` logo em seguida | `409 Conflict`, `"A scrape is already in progress."` e a coleta 1 em `scrape_run` |
| 2.3 | `curl $API/scrape/1` algumas vezes | `"status":"running"`, `processed_pages` e `percentage` subindo, `books.created` crescendo de 20 em 20 |
| 2.4 | `docker compose logs -f worker` | Logs JSON `scrape.started`, um `scrape.page_scraped` por página e `scrape.finished`, todos com `"scrape_run_id":1` em `extra` |
| 2.5 | Grafana durante a coleta | Tabela "Scrape runs" com a coleta em andamento e os totais aumentando (atualiza a cada 10 s) |
| 2.6 | Esperar de 1 minuto e meio a 2 minutos e consultar `curl $API/scrape/1` | `"status":"completed"`, `50 / 50` páginas, `"created":1000`, `"failed":0`, `failures: []` e `duration_seconds` preenchido |
| 2.7 | `curl $API/scrape/999` | `404` |

## 3. Persistência e dados coletados

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 3.1 | `curl "$API/books?per_page=1"` | `meta.total` = `1000` |
| 3.2 | `curl $API/categories` | 50 categorias em ordem alfabética, cada uma com `books_count`; a soma dá 1000 |
| 3.3 | `curl $API/books/1` | "A Light in the Attic": preço `"51.77"`, `"currency":"GBP"`, estoque `22`, avaliação `3`, categoria Poetry, URL do livro e `price_history` com um item (`51.77`, coleta 1) |
| 3.4 | Abrir a URL do livro 3.3 no navegador | Título, preço, estoque, avaliação e categoria iguais aos da API |
| 3.5 | Conferir no banco: `docker compose exec mysql mysql -ubooks -psecret books -e "SELECT COUNT(*), COUNT(DISTINCT upc) FROM books"` | `1000` e `1000` |

## 4. Sem duplicidade e atualização de preço

Este passo simula uma mudança de preço no site, que na prática nunca acontece porque o Books to Scrape é estático. O livro 1 passa a constar com £10.00 e estoque 1, como se uma coleta anterior tivesse visto esses valores. O livro 2 tem só o estoque alterado.

```bash
docker compose exec -T mysql mysql -ubooks -psecret books -e "
  UPDATE books SET price_cents = 1000, stock = 1 WHERE id = 1;
  INSERT INTO price_history_entries (book_id, scrape_run_id, price_cents, recorded_at) VALUES (1, NULL, 1000, NOW());
  UPDATE books SET stock = 5 WHERE id = 2;"
```

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 4.1 | `curl -X POST $API/scrape` e esperar terminar | Nova coleta `completed` com `"created":0`, `"updated":2` e `"unchanged":998` |
| 4.2 | `curl "$API/books?per_page=1"` | Continua `1000`: nada foi duplicado |
| 4.3 | `curl $API/books/1` | Preço voltou para `"51.77"` e estoque para `22`; `price_history` com três itens, do mais novo para o mais antigo: `51.77` (nova coleta), `10.00` (simulado) e `51.77` (coleta 1) |
| 4.4 | `curl $API/books/2` | Estoque voltou para `20`, e `price_history` continua com um item só, porque o preço não mudou |
| 4.5 | Grafana, painel "Latest price changes" | "A Light in the Attic": preço antigo £10.00, novo £51.77 |

## 5. Filtros, paginação e busca por ID

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 5.1 | `curl $API/books` | 20 livros, `meta.per_page` = 20, `links.next` aponta para `page=2` |
| 5.2 | `curl "$API/books?per_page=50&page=2"` | 50 livros, `meta.current_page` = 2 |
| 5.3 | `curl "$API/books?category=poetry"` | Só livros com `category.slug` = `poetry`; `meta.total` igual ao `books_count` de Poetry em `/categories` |
| 5.4 | `curl "$API/books?min_price=10.00&max_price=20.00"` | Todos os preços entre 10.00 e 20.00, inclusive |
| 5.5 | `curl "$API/books?max_price=11"` | Só o limite superior aplicado: todos os preços até 11.00 |
| 5.6 | `curl "$API/books?min_rating=4"` | Só avaliações 4 e 5 |
| 5.7 | `curl "$API/books?category=fiction&min_rating=3&max_price=40&sort=-price"` | Todos os filtros ao mesmo tempo, do mais caro para o mais barato |
| 5.8 | `curl "$API/books?sort=title&per_page=5"` | Ordem alfabética de título |
| 5.9 | `curl "$API/books?min_rating=5&per_page=2"` e olhar `links.next` | O link da próxima página mantém `min_rating=5&per_page=2` |
| 5.10 | `curl "$API/books?category=nao-existe"` | `200` com lista vazia |
| 5.11 | `curl "$API/books?title=LIGHT"` | Livros com "light" em qualquer parte do título, como "A Light in the Attic" e "A Flight of Arrows", sem diferenciar maiúsculas de minúsculas |
| 5.12 | `curl "$API/books?title=love&category=romance&sort=-price"` | Só romances com "love" no título, do mais caro para o mais barato |
| 5.13 | `curl "$API/books?title=_"` | `200` com lista vazia: o `_` é tratado como texto, e nenhum título do site tem esse caractere |
| 5.14 | `curl $API/books/1` e `curl $API/books/999999` | `200` com o livro; `404` |

## 6. Validação

Cada linha deve responder `422` com `errors` apontando o campo.

| # | Requisição | Campo com erro |
| --- | --- | --- |
| 6.1 | `?min_price=10.555` | `min_price` (mais de 2 casas) |
| 6.2 | `?max_price=barato` | `max_price` (não numérico) |
| 6.3 | `?min_price=-1` | `min_price` (negativo) |
| 6.4 | `?min_price=20&max_price=10` | `max_price` (menor que o mínimo) |
| 6.5 | `?min_rating=6` | `min_rating` (fora de 1 a 5) |
| 6.6 | `?sort=stock` | `sort` (ordenação desconhecida) |
| 6.7 | `?per_page=101` | `per_page` (acima de 100) |

## 7. Falhas

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 7.1 | Simular o site fora do ar: `echo 'SCRAPER_CATALOGUE_PAGE_URL=https://books.toscrape.com/catalogue/nao-existe-{page}.html' >> .env && docker compose restart worker` e então `curl -X POST $API/scrape` | Em poucos segundos a coleta fica `"status":"failed"`, com `error_message` dizendo que a página respondeu 404 |
| 7.2 | `docker compose logs worker` | `scrape.finished` com nível `WARNING` e o erro |
| 7.3 | `curl $API/health` | Última coleta `failed` e `failed_jobs` = 1 |
| 7.4 | Desfazer: `sed -i '/^SCRAPER_CATALOGUE_PAGE_URL=/d' .env && docker compose restart worker` | Um novo `POST /scrape` volta a completar normalmente |

As falhas parciais (`completed_with_errors`, quando só alguns livros ou páginas falham) são cobertas pelos testes automatizados em `tests/Feature/Scraping/ScrapeRunFlowTest.php`, porque não há como provocá-las no site real de forma controlada.

## 8. Coleta abandonada

Para não esperar 5 minutos, reduza o limite para 1 minuto: `echo 'SCRAPER_STALE_AFTER_MINUTES=1' >> .env && docker compose restart worker`.

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 8.1 | `curl -X POST $API/scrape`, esperar umas 5 páginas e então `docker compose kill worker` | A coleta para de progredir e continua `running` em `GET /scrape/{id}` |
| 8.2 | `curl -i -X POST $API/scrape` logo em seguida | `409`: a coleta ainda não passou do limite |
| 8.3 | Esperar mais de 1 minuto e repetir `curl -i -X POST $API/scrape` | `202` com uma coleta nova; a anterior fica `"status":"abandoned"`, com `"error_message":"Abandoned after 1 minute without progress."` |
| 8.4 | `docker compose start worker` e acompanhar as duas coletas | A abandonada continua `abandoned`, parada no mesmo número de páginas; a nova vai até o fim, com os 1000 livros `unchanged` |
| 8.5 | Desfazer: `sed -i '/^SCRAPER_STALE_AFTER_MINUTES=/d' .env && docker compose restart worker` | O limite volta a ser de 5 minutos |

## 9. Worker que cai

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 9.1 | `docker compose exec worker kill 1` e, alguns segundos depois, `docker compose ps worker` | O worker volta sozinho (`Up` há poucos segundos), por causa do `restart: unless-stopped`. Um `docker compose kill` ou `stop` feito de propósito, como no passo 8.1, não é desfeito |
| 9.2 | `curl -X POST $API/scrape` e esperar | A coleta completa normalmente com o worker que voltou |

## 10. Limite de requisições

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 10.1 | `for i in $(seq 1 61); do curl -s -o /dev/null -w '%{http_code}\n' $API/categories; done \| sort \| uniq -c` | 60 respostas `200` e 1 `429` |

## 11. Escala

| # | Passo | Resultado esperado |
| --- | --- | --- |
| 11.1 | `docker compose exec app php artisan migrate:fresh --force`, `docker compose up -d --scale worker=4` e `curl -X POST $API/scrape` | A coleta termina em cerca de 35 segundos (contra 1 minuto e meio a 2 minutos com um worker), com os 1000 livros criados e nenhuma falha; os tempos de referência estão na tabela do README. Depois, volte para um worker com `docker compose up -d --scale worker=1` |
