# Testes

Stack: **Pest** + plugin Laravel. Feature tests usam `Tests\TestCase` com `RefreshDatabase` (ver `tests/Pest.php`).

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
| Estilo | `composer lint` (Pint) | Formatação Laravel + `declare(strict_types=1)` em todo arquivo |
| Análise estática | `composer analyse` (Larastan) | Tipos e chamadas válidas em `app/`, `database/`, `routes/` **e `tests/`** |
| Cobertura de tipos | `composer type-coverage` | 100% de parâmetros, retornos, propriedades e constantes tipados |
| Testes | `./vendor/bin/pest --ci` | Unit, Feature e **Arch** |

### Testes de arquitetura (`tests/Arch/`)

As convenções do [AGENTS.md](../../AGENTS.md) viram testes: controllers finos, camadas de domínio sem depender de `App\Http`, Actions com `execute()`, DTOs `readonly`, adapters implementando o contrato do contexto, exceptions estendendo `CustomException`, `env()` só em `config/`, além dos presets `php`, `security` e `laravel` do Pest.

Se uma regra falhar, siga a convenção em vez de afrouxar a regra. Exceções legítimas entram em `->ignoring()` **com um comentário explicando o motivo**.

### Suíte estrita

O `phpunit.xml` faz a suíte falhar em testes **sem asserção** (risky), **pulados**, incompletos, e em warnings, notices e deprecations. `pest --ci` também falha se sobrar um `->only()`. Não use `->skip()` para contornar um teste quebrado: corrija o teste ou o código.

## Relacionado

- [Arquitetura](../architecture/overview.md) — como delegar (Action vs Service; sem “padrão capítulo”)
- [Módulos](../modules/) — comportamento assertável por área
