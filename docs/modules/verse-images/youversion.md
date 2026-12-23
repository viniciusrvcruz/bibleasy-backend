# Imagens de versículos (YouVersion)

Arte com o texto do versículo, vinda da [YouVersion Platform](https://developers.youversion.com/guides/images). O backend faz a intermediação: o frontend nunca chama a YouVersion, e a App Key fica só no servidor.

`GET /api/verse-images?passage=PSA.23.1-3&language=pt_br`: público, sem autenticação.

## Fluxo

```mermaid
sequenceDiagram
    participant Client
    participant MW as throttle:verse-images
    participant VC as VerseImageController
    participant GA as GetVerseImagesAction
    participant A as YouVersionVerseImageAdapter
    participant YV as YouVersion /images

    Client->>MW: GET /api/verse-images
    MW->>VC: dentro do limite
    VC->>GA: execute(passage, language)
    GA->>A: getImages(passage, language)
    A->>YV: GET /images (X-YVP-App-Key)
    YV-->>A: 200 / 204 / 429 / 5xx
    A-->>VC: VerseImagesResponseDTO (images + maxAge)
    VC-->>Client: lista + Cache-Control
```

## Arquivos

| Arquivo | Papel |
|---------|-------|
| `app/Http/Controllers/VerseImageController.php` | `index()` chama a action, devolve `VerseImageResource::collection` e define o `Cache-Control` |
| `app/Http/Requests/VerseImageRequest.php` | Valida `passage` e `language`; helpers `passage()` / `language()` |
| `app/Actions/VerseImage/GetVerseImagesAction.php` | Repassa ao provedor injetado |
| `app/Services/VerseImage/Interfaces/VerseImageProviderInterface.php` | Contrato do provedor |
| `app/Services/VerseImage/Adapters/YouVersionVerseImageAdapter.php` | Chamada HTTP, mapeamento de idioma, URLs por tamanho, `max-age` |
| `app/Services/VerseImage/DTOs/VerseImageDTO.php` | Uma imagem |
| `app/Services/VerseImage/DTOs/VerseImagesResponseDTO.php` | Lista + `maxAge` (segundos; `null` = não guardar) |
| `app/Http/Resources/VerseImageResource.php` | JSON público de uma imagem |
| `app/Support/VerseImageRateLimit.php` | Rate limiter `verse-images` |

Há um provedor só, então não há factory: a interface é ligada ao adapter no `AppServiceProvider`.

```php
$this->app->bind(VerseImageProviderInterface::class, YouVersionVerseImageAdapter::class);
```

Para trocar de provedor, crie outro adapter que implemente a interface e mude o bind. Uma factory só faz sentido com mais de uma fonte ativa ao mesmo tempo, como em `ChapterSourceAdapterFactory`.

### Variáveis de ambiente

| Variável | Uso |
|----------|-----|
| `YOUVERSION_APP_KEY` | App Key da YouVersion Platform (`services.youversion.app_key`). **Confidencial** pelos Termos de Uso: nunca vai para o frontend |
| `YOUVERSION_BASE_URL` | Opcional; padrão `https://api.youversion.com/v1` |

Sem a chave, o endpoint responde lista vazia e registra um warning, sem chamar a API.

## Contrato

| Parâmetro | Regra |
|-----------|-------|
| `passage` | Um versículo (`JHN.3.16`) ou um intervalo dentro de um capítulo (`1CO.13.4-7`). Livro em código USFM maiúsculo de `BookAbbreviationEnum`; o fim do intervalo precisa ser maior que o início. Capítulo inteiro, versículos soltos e intervalos entre capítulos dão `422` |
| `language` | `Rule::enum(VersionLanguageEnum::class)`: `pt_br` ou `en` |

Resposta: um array puro, sem `data`, como os outros Resources (`JsonResource::withoutWrapping()`).

```json
[
  {
    "id": "string",
    "passage_id": "PSA.23.1-3",
    "urls": { "thumb": "https://…?size=thumb", "card": "https://…?size=card", "full": "https://…?size=full" },
    "width": 1280,
    "height": 1280,
    "aspect_ratio": 1.0,
    "attribution": "© YouVersion"
  }
]
```

- `passage_id` é o da imagem, que pode cobrir só parte da passagem pedida: a YouVersion devolve arte de qualquer versículo do intervalo.
- `attribution` vem `null` quando a origem manda vazio. Quando vem preenchido, o frontend exibe sempre (os Termos proíbem remover avisos).
- No máximo 20 imagens (`page_size=20`), na ordem da YouVersion, sem paginação.

## Cache: só no navegador

As respostas da Images API são **`private`**: só podem ficar em cache por usuário ou sessão, nunca num cache que outros usuários leiam. Por isso:

- **Nada de `Cache::remember`.** O adapter **não** herda de `AbstractCachedChapterAdapter` e não guarda nada no Redis: cada requisição chega à YouVersion.
- O endpoint repassa o prazo da origem: `Cache-Control: private, max-age=<max-age da YouVersion − Age>`. Para a Cloudflare, `private` significa "não guarde".
- Sem `max-age` utilizável (ausente, `0`, já vencido pelo `Age`, ou com `no-store`/`no-cache`) → `Cache-Control: no-store`. `s-maxage` é ignorado, pois vale para cache compartilhado.
- Falhas (`429`, `5xx`, erro de conexão, corpo inválido) sempre saem com `no-store`: um `5xx` nunca é guardado.

Não adicione regra de cache na Cloudflare para esta rota nem cache em `routeRules` no frontend.

## Mapeamento de idioma

`VersionLanguageEnum` → `language_ranges[]` fica no adapter, num `match` sem `default`:

| Versão | `language_ranges[]` |
|--------|---------------------|
| `pt_br` | `pt` |
| `en` | `en` |

- `/images` **não** faz fallback de região: `pt-BR` é reconhecido mas não tem arte (responde `204`). Por isso `pt`.
- O `match` não tem `default` de propósito: um idioma novo no enum sem mapeamento lança `UnhandledMatchError` (fora do `try`, então não vira lista vazia silenciosa) e o teste que percorre `VersionLanguageEnum::cases()` falha.
- Não use uma regra genérica do tipo "corta a região": chinês exige a região (`zh-CN`, `zh-TW`, `zh-HK`), e `zh` puro não devolve nada.
- A regra vale para `/images`. O endpoint de versículo do dia (`/verse-of-the-days`) faz fallback de região e, se um dia for usado, terá o próprio mapeamento.
- A query manda `language_ranges[]` repetido; `http_build_query` geraria `language_ranges[0]`, então o adapter normaliza.

## URLs por tamanho

A YouVersion só aceita presets no parâmetro `size` da `image_url`:

| Preset | Largura | Uso no frontend |
|--------|---------|-----------------|
| `thumb` | 320px | Miniaturas e pilha |
| `card` | 1200px | Palco do modal |
| `full` | até 2048px | Compartilhar, copiar, baixar |

O adapter monta as três com `Uri::of($imageUrl)->withQuery(['size' => …])`, que preserva os parâmetros que a URL já tiver e substitui um `size` existente.

## Falhas viram lista vazia

A YouVersion pode mudar ou encerrar o serviço sem aviso, então nenhuma falha derruba a página: o endpoint responde `200` com `[]` e o frontend volta ao layout sem imagens.

| Situação | Resposta | Log |
|----------|----------|-----|
| `204` (sem arte para a passagem) | `[]`, com o `max-age` da origem se houver | `info` |
| `429` (limite da App Key) | `[]`, `no-store` | `warning` com `retry_after` |
| `5xx` | `[]`, `no-store` | `warning` |
| Outros `4xx` (`400`, `401`, `403`, `404`, `422`) | `[]`, `no-store` | `error`: requisição ou App Key errada, não se resolve sozinho |
| Erro de conexão / timeout (5s) | `[]`, `no-store` | `warning` |
| Transferência interrompida no meio do corpo | `[]`, `no-store` | O do status recebido; `warning` se era `2xx` |
| `200` sem `data` em array | `[]`, `no-store` | `warning` |
| Registro malformado (sem `id`/`passage_id`, URL não `https`, dimensões inválidas) | Registro descartado, os demais seguem com o `max-age` da origem | `warning` |
| Todos os registros malformados | `[]`, `no-store` | `warning` |
| App Key ou base URL ausente | `[]`, `no-store`, sem chamar a API | `warning` |

Se `aspect_ratio` faltar, o adapter calcula `width / height` com três casas.

## Rate limiting

Registrado em `AppServiceProvider` via `VerseImageRateLimit::register()`, aplicado com `throttle:verse-images`.

| Regra | Valor |
|-------|-------|
| Limite | 30 requisições/minuto por **IP** |
| Ao estourar | `429` com `{ "message": "Too many requests. Please try again later." }` e `Retry-After` |
| Bypass | Nenhum: o frontend só chama esta rota no navegador (`server: false`), nunca no SSR |

O limite da YouVersion é **por App Key** (sem números publicados), compartilhado por todos os usuários. O limite por IP impede que um cliente sozinho o esgote. Diferente de capítulos, não há bloqueio de 1 hora.

## Termos de Uso

O que os [Termos da YouVersion Platform](https://platform.youversion.com/terms) impõem ao backend:

- App Key confidencial: só em `.env`, nunca em resposta ou log.
- As regras de cada ferramenta (como o cache `private`) são contratuais.
- Nenhum dado de usuário (IP, conta) é repassado à YouVersion: o backend chama a API com a própria chave.

Decisões de produto e de interface (moldura, crédito, compartilhar) estão no doc do frontend, em `docs/domains/bible/verse-images.md`.

## Testes

- `tests/Feature/VerseImage/Adapters/YouVersionVerseImageAdapterTest.php`: requisição enviada, mapeamento de todos os `VersionLanguageEnum::cases()`, DTO e URLs, `max-age`, cada falha da tabela acima e a ausência de cache no servidor (duas chamadas, duas requisições).
- `tests/Feature/VerseImage/VerseImageIndexTest.php`: formato da resposta, `Cache-Control`, falhas como `[]`, validação de `passage`/`language` e rate limit.

Tudo com `Http::fake`; nenhum teste chama a YouVersion.
