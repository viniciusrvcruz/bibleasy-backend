# Testes

Stack: **Pest** + plugin Laravel. Feature tests usam `Tests\TestCase` com `RefreshDatabase` (ver `tests/Pest.php`).

## Banco de testes

Os testes rodam em **PostgreSQL**, como em produção, num banco próprio: **`bible_testing`**. O `phpunit.xml` força esse nome (`force="true"`), então o `RefreshDatabase` nunca toca no `bible_db` de desenvolvimento.

- **Volume novo:** o `docker-compose.yml` cria o `bible_testing` automaticamente (`docker/postgres/init/`).
- **Volume já existente** (scripts de init só rodam na primeira inicialização): crie uma vez com

```bash
docker compose exec bible_postgresql psql -U user -d postgres -c "CREATE DATABASE bible_testing"
```

```bash
docker compose exec bible_api php artisan test
docker compose exec bible_api composer check   # everything CI runs
```

## Como achar exemplos

A pasta `tests/` espelha `app/`: alterou `app/Services/Support/` → procure `tests/Feature/Support/` ou `tests/Unit/Services/Support/`; alterou `app/Services/Version/` → o mesmo com `Version`, e assim por diante.

**Regra prática:** encontre o teste da feature **mais parecida** (mesmo tipo de delegação: Action, Service injetado, import, `Http::fake()`, auth) e copie estrutura de request, asserts e setup — não assuma que todo domínio testa igual ao de capítulos.

| O que você está fazendo | Onde buscar referência |
|-------------------------|------------------------|
| Novo endpoint REST | `tests/Feature/{Context}/` — rota + status + corpo |
| Service / adapter isolado | `tests/Unit/Services/{Context}/` ou subpasta `Adapters/` |
| Integração HTTP externa | Teste do **mesmo** contexto que usa `Http::fake()` (import, suporte, Api.Bible, etc.) |
| Auth Sanctum | `tests/Feature/User/` ou `Admin/`; helpers no `TestCase` |
| Middleware específico de rota | Teste na pasta do domínio da rota (não há pasta “global” de middleware) |
| Exceção de domínio | Assert `error` + status no teste da rota ou do service que lança |

Fixtures em `tests/Fixtures/` quando o payload for grande ou compartilhado.

Contrato JSON do domínio: [docs/modules/](../modules/) do módulo que você altera.

## Padrões do projeto

- **Auth:** `$this->actAsAdmin()` ou `actAsUser()` no `TestCase` (Sanctum).
- **HTTP externo:** `Http::fake()` — sem APIs reais nos testes.
- **Dados:** factories; seed só se o teste exigir.
- **Determinismo:** sem testes flake.
- **Comentários no código:** inglês.
- **Antes do PR:** `composer check` (roda tudo o que o CI roda; ver abaixo).

## Verificações automáticas (CI)

Todo PR passa pelas mesmas checagens, e qualquer falha bloqueia o merge. Rode localmente com:

```bash
docker compose exec bible_api composer check
```

| Checagem | Comando | O que garante |
|----------|---------|---------------|
| Vulnerabilidades | `composer audit --locked` | Nenhuma dependência com falha de segurança conhecida |
| Estilo | `composer lint` (Pint) | Formatação Laravel + `declare(strict_types=1)` em todo arquivo |
| Análise estática | `composer analyse` (Larastan) | Tipos e chamadas válidas em `app/`, `database/`, `routes/` **e `tests/`** |
| Cobertura de tipos | `composer type-coverage` | 100% de parâmetros, retornos, propriedades e constantes tipados |
| Testes | `./vendor/bin/pest --ci` | Unit, Feature e **Arch**, em PostgreSQL 18 |
| Migrations | `migrate:fresh` → `migrate:reset` → `migrate` | Todo `down()` desfaz o `up()` e as migrations reaplicam do zero |
| Infraestrutura | actionlint, hadolint, shellcheck, gitleaks | Workflows, Dockerfile e scripts válidos; nenhum segredo no histórico do git |

As duas últimas linhas rodam só no CI (precisam de banco limpo e de Docker).

### Deploy

O deploy (Coolify) só dispara **depois do CI passar num push para a `main`** (`cd.yml` via `workflow_run`). O disparo manual (`workflow_dispatch`) continua disponível para emergências. Cada deploy fica registrado no environment `production`, visível em **Deployments** na página do repositório.

### Dependências

O Dependabot abre PRs semanais contra a `develop`: Composer (minor/patch agrupados num PR só; major um por PR), GitHub Actions e a imagem base do PHP. As imagens dos linters no CI são fixadas por versão e atualizadas manualmente.

### Testes de arquitetura (`tests/Arch/`)

As convenções do [AGENTS.md](../../AGENTS.md) viram testes: controllers finos, camadas de domínio sem depender de `App\Http`, Actions com `execute()`, DTOs `readonly`, adapters implementando o contrato do contexto, exceptions estendendo `CustomException`, `env()` só em `config/`, além dos presets `php`, `security` e `laravel` do Pest.

Se uma regra falhar, siga a convenção em vez de afrouxar a regra. Exceções legítimas entram em `->ignoring()` **com um comentário explicando o motivo**.

### Suíte estrita

O `phpunit.xml` faz a suíte falhar em testes **sem asserção** (risky), **pulados**, incompletos, e em warnings, notices e deprecations. `pest --ci` também falha se sobrar um `->only()`. Não use `->skip()` para contornar um teste quebrado: corrija o teste ou o código.

## Relacionado

- [Arquitetura](../architecture/overview.md) — como delegar (Action vs Service; sem “padrão capítulo”)
- [Módulos](../modules/) — comportamento assertável por área
