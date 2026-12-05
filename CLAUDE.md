# CLAUDE.md

Instruções para agentes de IA que trabalham neste repositório. O que o projeto faz e por quê está no [README](README.md) e em [`docs/decisoes-tecnicas.md`](docs/decisoes-tecnicas.md).

## Comandos

Tudo roda dentro do Docker; não há PHP local configurado para o projeto.

```bash
docker compose up -d                                        # sobe a stack (migrations rodam sozinhas)
docker compose exec app php artisan test                    # suíte completa
docker compose exec app ./vendor/bin/pint --test            # padrão de código
docker compose exec app php artisan migrate:fresh --force   # zera o banco
docker compose up -d --scale worker=5                       # mais workers
```

Antes de qualquer commit: testes e Pint passando.

## Convenções

- **Código, commits e nomes em inglês; README, docs e descrição de PR em português.**
- **Sem comentários no código.** A intenção fica nos nomes de classes, métodos e testes.
- **Uma PR por etapa**, a partir da `main`, em branch `feature/`, `fix/`, `refactor/`, `docs/` ou `chore/`. Commits pequenos, com assunto no imperativo e sem prefixo (`Retry only transient failures, doubling the wait each time`). Descrição da PR com as seções Problema, O que muda, Como testar e Validação.
- **README curto.** Uma linha por decisão; o detalhe vai para `docs/decisoes-tecnicas.md`.
- Ao mudar um endpoint ou filtro, atualizar também `docs/plano-de-testes.md` e a collection em `docs/postman`.
- Todo bug corrigido ganha um teste que falha sem a correção.

## Armadilhas conhecidas

- **Os testes rodam em SQLite; a aplicação, em MySQL.** Comportamento que depende do banco (isolamento de transação, `LIKE`, collation) precisa ser conferido também contra o MySQL da stack.
- **O retry fica no cliente HTTP, não no job.** Repetir o job contaria de novo os livros já gravados; a fila roda com `--tries=1`.
- **Categoria é resolvida fora da transação do livro.** Dentro dela, o `REPEATABLE READ` do MySQL esconde a categoria criada por outro worker e o `createOrFirst` falha.
- **Falha de página é registrada antes de relançar a exceção**, porque o `finally` do batch roda antes do `failed()` do job.
- **Testes não escrevem no log real** (`LOG_CHANNEL=null` no `phpunit.xml`); para verificar logs, use `Log::spy()`.
