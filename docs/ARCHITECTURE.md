# Arquitetura do SfKit

## Visão geral

```
 NAVEGADOR            SALESFORCE (Apex)                                         SEU SERVIDOR
┌──────────┐ Apex  ┌───────────────┐   ┌──────────┐  HTTPS + HMAC  ┌──────────┐   ┌──────────────────┐
│   LWC    │──────▶│ SfKitGateway  │──▶│  SfKit   │───────────────▶│  Named   │──▶│  App (PHP)       │
│c/sfkitApi│◀──────│  (allowlist)  │◀──│ (cliente)│◀───────────────│Credential│   │ Router+Middleware│
└──────────┘ JSON  └───────────────┘   └──────────┘                └──────────┘   │ VerifySignature  │
                   ┌───────────────┐  REST / Apex REST                           └────────┬─────────┘
                   │ SfKitInbound  │◀─────────────────────────────────────────────────────┘
                   │ + SfKitHandler│   $sf->apex()->handler('OrderHandler', ...)
                   └───────────────┘   $sf->sobjects()->create(...)   (PHP → Salesforce)
```

É o desenho de um site comum: **LWC = frontend**, **PHP = backend**. O **Apex é a ponte**: o navegador do
Salesforce não deve (e, por CSP, geralmente não pode) falar direto com um servidor externo, e o Apex guarda segredos.

## As duas metades

| Metade | Pasta | O que faz |
|---|---|---|
| **PHP** | `php/` | **Cliente** do Salesforce (OAuth, REST, SOQL, Bulk, Composite, Apex REST) **e servidor** (`App`, `Router`, `Request`, `Response`, `VerifySignature`) para virar o backend do LWC. |
| **Salesforce** | `salesforce/` | **Apex** (`SfKit`, `SfKitGateway`, `SfKitInbound`/`SfKitHandler`) e **LWC** (`c/sfkitApi`, `sfkitErrorPanel`, exemplo `sfkitOrders`). |

## Os 4 fluxos

| # | Fluxo | Como |
|---|---|---|
| 1 | **LWC → PHP** | `php.get('/orders')` → `SfKitGateway` → `SfKit` → Named Credential → `$app->get('/orders', ...)` |
| 2 | **Apex → PHP** | `SfKit.post('/orders', body)` em trigger/batch/queueable |
| 3 | **PHP → Salesforce** | `$sf->sobjects()`, `$sf->query()`, `$sf->bulk()` ... |
| 4 | **PHP → Apex** | `$sf->apex()->handler('OrderHandler', 'POST', $dados)` → classe que implementa `SfKitHandler` |

## Mapa de classes

**PHP (`SfKit\...`)**
- `Salesforce` — entrada do cliente (`withJwt`, `withClientCredentials`...): `sobjects()`, `query()`, `bulk()`, `composite()`, `apex()`, `rest()`.
- `Server\App` — micro-framework: `use()`, `get/post/put/patch/delete()`, `group()`, `run()`, `handle()` (testável).
- `Server\Request` — `param()`, `query()`, `json()`, `input()`, `require()`, `salesforceUserId()`, `requestId()`.
- `Server\Response` — `json()`, `noContent()`, `error()`. O handler pode apenas retornar um array.
- `Server\HttpException` — erro padronizado (status + code + message).
- `Server\Middleware\VerifySignature` — valida HMAC, janela de tempo, replay, org permitida.
- `Server\Signature` — **fonte da verdade** do formato assinado.

**Apex**
- `SfKit` — `get/post/put/patch/del/send/sendRaw` (Apex → PHP) · `SfKitResponse` · `SfKitException` (`statusCode`, `errorCode`).
- `SfKitSettings` / `SfKitSigner` / `SfKitRouteRegistry` — configuração, assinatura, lista de rotas.
- `SfKitGateway` — `@AuraEnabled` usado pelo LWC.
- `SfKitInbound` + `SfKitHandler` + `SfKitContext` — PHP → Apex.
- `SfKitMock` — mock de callout para os **seus** testes.

**LWC**
- `c/sfkitApi` — `php.get/post/put/patch/delete/getCached`, `phpGet` (@wire), `SfKitError`.
- `c-sfkit-error-panel` — exibe erros.

## Contratos (não mude um lado sem o outro)

**Assinatura** (`SfKitSigner.cls` ⇄ `Signature.php`; os dois lados têm teste com o mesmo vetor):
```
canonical = timestamp \n userId \n orgId \n METHOD \n path \n query \n body
signature = base64( HMAC_SHA256(segredo, canonical) )
headers   = X-SfKit-Timestamp, X-SfKit-Signature, X-SfKit-User, X-SfKit-Org, X-SfKit-Request-Id
```
**Erro do PHP** (lido por `SfKit.toException`): `{"error":{"code":"...","message":"...","details":{}}}`
**Erro para o LWC** (AuraHandledException): `{"status":404,"code":"...","message":"..."}` → `SfKitError`
**Sucesso do gateway**: `{status, data, requestId}`; `php.*` devolve só `data`.
**Handler Apex**: sucesso `{"data": ...}`; erro igual ao do PHP.

## Segurança

1. **Quem usa a tela**: Permission Set `SfKit_User` (acesso à classe `SfKitGateway`).
2. <a id="lista-de-rotas"></a>**Lista de rotas** (`SfKit_Route__mdt`): o gateway só encaminha o que estiver cadastrado.

   | Campo | Exemplo | Significado |
   |---|---|---|
   | `Path_Pattern__c` | `/orders/{id}` · `/reports/*` | `{x}` = um segmento; `*` no fim = qualquer subcaminho |
   | `Methods__c` | `GET,POST` | vazio = só GET |
   | `Required_Permission__c` | `Can_Refund` | Custom Permission exigida (opcional) |
   | `Active__c` | ✔ | liga/desliga |
3. **Caminho saneado**: só `[A-Za-z0-9._~/-]`, sem `..` nem `//`.
4. **Assinatura HMAC** + janela de 5 min + (opcional) cache anti-replay + (opcional) lista de orgs permitidas.
5. **Segredos fora do navegador**: URL, segredo e credenciais ficam em Named Credential/Custom Metadata, nunca no JS.
6. **O PHP não confia em headers soltos**: `X-SfKit-User/Org` entram na assinatura, então não dá para forjar o usuário.
7. **Erros 500 do PHP não vazam detalhes** (só com `debug: true`).

> ⚠️ O segredo HMAC em Custom Metadata *não protegido* é legível por admins da org. Restrinja o acesso e use
> rotação com `new VerifySignature([$novo, $antigo])`. Em pacote gerenciado, use metadado `Protected`.

## Limites do Salesforce que importam
- Máx. **100 callouts** por transação e **120 s** por callout; callout não pode vir depois de DML pendente na
  mesma transação (de trigger, use `Queueable` com `Database.AllowsCallouts`).
- Corpo de callout: até 6 MB síncrono / 12 MB assíncrono.
- `@AuraEnabled(cacheable=true)` (`php.getCached`/`phpGet`) pode servir dado em cache: para dados que mudam, use `php.get`.

## Diagnóstico de erros

| Sintoma / código | Causa provável | Solução |
|---|---|---|
| `ROUTE_NOT_ALLOWED` | rota/método não cadastrado ou inativo | crie/ative o registro em *SfKit Route* |
| `PERMISSION_DENIED` | falta a Custom Permission da rota | atribua a permissão ao usuário |
| `INVALID_PATH` | caractere proibido no caminho | use só letras, números e `._~-/` |
| `INVALID_SIGNATURE` (401) | segredos diferentes, ou PHP sob outro prefixo | `SFKIT_SECRET` = `Signing_Secret__c`; ajuste `basePath` |
| `SIGNATURE_EXPIRED` (401) | relógio do servidor PHP defasado | sincronize NTP (janela padrão 300 s) |
| `MISSING_SIGNATURE` (401) | chamada direta sem passar pelo Apex | esperado: o PHP só aceita chamadas assinadas |
| `NETWORK_ERROR` (status 0) | DNS/TLS/timeout/URL da Named Credential | teste a URL no navegador; HTTPS válido |
| "Unauthorized endpoint" | Named Credential inexistente/nome diferente | confira `Named_Credential__c` |
| `HANDLER_NOT_FOUND` | classe inexistente ou sem `implements SfKitHandler` | implemente a interface; confira o nome |
| `ROUTE_NOT_FOUND` (404 do PHP) | rota não declarada no `App` | adicione `$app->get(...)` |
| "uncommitted work pending" | DML antes do callout na transação | mova o callout para outra transação (Queueable) |

## Extensões previstas
Pub/Sub API (gRPC) para Platform Events/CDC → PHP; DTOs tipados a partir do `describe`; `sfkitForm`/`sfkitTable`
genéricos; bundle Symfony; Named Credential com OAuth por usuário.
