# SfKit — PHP + Apex + LWC, juntos

**PHP é o backend, LWC é o frontend, Apex é a ponte.** Um único kit com as duas metades já combinadas:

| | O que você escreve | Pasta |
|---|---|---|
| **Frontend (Salesforce)** | LWC com `php.get('/orders')` — como um `fetch` | `salesforce/` |
| **Ponte (Salesforce)** | nada: `SfKitGateway` + `SfKit` já fazem (segurança, assinatura, erros) | `salesforce/` |
| **Backend (PHP)** | rotas: `$app->get('/orders', fn() => ...)` | `php/` |

```js
// LWC
import { php } from 'c/sfkitApi';
const orders = await php.get('/orders', { status: 'open' });
await php.post('/orders', { customer: 'ACME', total: 199.9 });
```
```php
// PHP
$app = new App();
$app->use(new VerifySignature(getenv('SFKIT_SECRET')));
$app->get('/orders', fn (Request $r) => $db->orders($r->query('status')));
$app->post('/orders', function (Request $r) use ($sf) {
    $d = $r->require('customer', 'total');
    return Response::json(['id' => $sf->sobjects()->create('Order__c', $d)], 201);   // PHP → Salesforce
});
$app->run();
```
```apex
// Apex (trigger/batch/queueable) → PHP
SfKitResponse r = SfKit.post('/orders', new Map<String,Object>{ 'accountId' => acc.Id });
```
```php
// PHP → Apex (classe que implementa SfKitHandler)
$sf->apex()->handler('OrderHandler', 'POST', ['accountId' => '001...']);
```

## Por onde começar
1. **[docs/QUICKSTART.md](docs/QUICKSTART.md)** — do zero ao pedido na tela em ~20 min.
2. **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)** — fluxos, contratos, segurança, limites e tabela de erros.
3. [php/README.md](php/README.md) — cliente Salesforce (OAuth, SOQL, Bulk, Composite...) e servidor.

## Estrutura
```
sfkit/
├── php/                      composer: sfkit/salesforce-php
│   ├── src/                  Salesforce, Auth, Query, Rest, Bulk, Apex, Model, Laravel
│   ├── src/Server/           App, Router, Request, Response, HttpException, Signature, Middleware
│   ├── examples/public/      backend de exemplo para o LWC sfkitOrders
│   └── tests/
├── salesforce/               projeto SFDX
│   └── force-app/main/default/
│       ├── classes/          SfKit*, com testes
│       ├── lwc/              sfkitApi, sfkitErrorPanel, sfkitOrders (+ testes Jest)
│       ├── objects/          SfKit_Route__mdt, SfKit_Setting__mdt
│       ├── customMetadata/   registros de exemplo
│       └── permissionsets/   SfKit_User, SfKit_Integration
└── docs/
```

## Segurança em uma frase
O navegador só fala com o Apex; o Apex só encaminha rotas **cadastradas** (allowlist), assina cada chamada com
HMAC + usuário + org, e o PHP rejeita tudo que não estiver assinado. Detalhes em `docs/ARCHITECTURE.md`.

## Status
- PHP: testado (unitários + servidor real recebendo chamadas assinadas como o Apex faz).
- LWC: testes Jest passando.
- Apex: escrito e testes incluídos, **ainda não compilado/executado em uma org** — rode
  `sf project deploy start --test-level RunLocalTests` e me mande qualquer erro que eu corrijo.
