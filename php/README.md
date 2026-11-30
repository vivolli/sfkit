# sfkit/salesforce-php (lado PHP)

> Parte do monorepo **SfKit** (veja o [README principal](../README.md)). Este pacote tem **duas** funções:
> **cliente** (PHP → Salesforce) e **servidor** (Salesforce/LWC → PHP).

## Servidor: PHP como backend do LWC

```php
use SfKit\Server\{App, Request, Response, HttpException};
use SfKit\Server\Middleware\VerifySignature;

$app = new App(debug: false /*, basePath: '/api'*/);
$app->use(new VerifySignature(getenv('SFKIT_SECRET')));          // só aceita chamadas assinadas

$app->get('/orders/{id}', function (Request $r) use ($db) {
    return $db->find($r->param('id')) ?? throw new HttpException(404, 'Pedido não encontrado', 'ORDER_NOT_FOUND');
});
$app->post('/orders', function (Request $r) {
    $d = $r->require('customer', 'total');                       // 422 automático se faltar
    return Response::json(['id' => save($d, $r->salesforceUserId())], 201);
});
$app->group('/admin', function ($router) { $router->add('GET', '/stats', fn () => stats()); }, [new MeuMiddleware()]);
$app->run();
```

- Handler retorna **array/objeto** → JSON 200 · **`null`** → 204 · **`Response`** → como está.
- Erros: `throw new HttpException(status, mensagem, 'CODIGO')`. Exceções inesperadas viram 500 sem vazar detalhes.
- Middleware: `use(fn(Request $r, callable $next) => $next($r))` ou classe `MiddlewareInterface`.
- `VerifySignature` aceita lista de segredos (rotação), cache PSR-16 anti-replay e `allowedOrgIds`.
- Teste sem servidor: `$app->handle(new Request('GET', '/orders'))`.
- Exemplo completo: `examples/public/index.php`.

## Cliente: PHP → Salesforce

Framework PHP **agnóstico** (PSR-18/17/16/3) para integrar qualquer app PHP ao Salesforce.
Funciona em Laravel, Symfony, Slim ou PHP puro. PHP 8.2+.

## Instalação

```bash
composer require sfkit/salesforce-php guzzlehttp/guzzle   # ou qualquer cliente PSR-18
```

## Autenticação

```php
use SfKit\{Salesforce, Config};

// 1) JWT Bearer (recomendado para integrações server-to-server)
$sf = Salesforce::withJwt('CONSUMER_KEY', 'user@empresa.com', file_get_contents('server.key'));

// 2) Client Credentials (loginUrl = My Domain)
$sf = Salesforce::withClientCredentials($id, $secret, new Config('https://empresa.my.salesforce.com'));

// 3) Refresh token (fluxo web, em nome do usuário)
$sf = Salesforce::withRefreshToken($id, $secret, $refreshToken);
```

Passe um cache PSR-16 (`$cache`) para compartilhar o token entre requests. 401 renova o token sozinho.
Sandbox: `new Config('https://test.salesforce.com')`.

## Uso

```php
// CRUD
$id = $sf->sobjects()->create('Account', ['Name' => 'Acme']);
$acc = $sf->sobjects()->get('Account', $id);
$sf->sobjects()->update('Account', $id, ['Phone' => '11 4000-0000']);
$sf->sobjects()->upsert('Account', 'ExternalId__c', 'ABC-1', ['Name' => 'Acme']);
$sf->sobjects()->delete('Account', $id);

// SOQL builder (valores escapados, identificadores validados)
foreach ($sf->query('Opportunity')->select('Id', 'Name', 'Amount')
    ->where('StageName', 'Closed Won')->where('Amount', '>', 10000)
    ->orderBy('Amount', 'DESC')->get() as $opp) { /* paginação automática */ }

$sf->soql("SELECT COUNT() FROM Lead")->totalSize();
$sf->rest()->search('FIND {Acme} IN NAME FIELDS RETURNING Account(Id,Name)');

// Composite / Collections (chunks de 200 automáticos)
$sf->composite()->createMany('Contact', $arrayDe5000);

// Bulk API 2.0 (milhões de linhas)
$r = $sf->bulk()->ingest('Account', 'upsert', $rows, 'ExternalId__c');
foreach ($sf->bulk()->query('SELECT Id, Name FROM Account') as $row) { }

// Apex: handlers SfKitHandler, Apex REST próprio e Apex anônimo
$sf->apex()->handler('OrderHandler', 'POST', ['accountId' => '001...']);
$sf->apex()->call('POST', '/meuservico/v1/pedidos', ['id' => 1]);

// Models
Model::setConnection($sf);
final class Account extends \SfKit\Model\Model { protected static string $sobject = 'Account'; }
$a = Account::find($id); $a->Name = 'Novo'; $a->save();

// Limites
$sf->limits(); $sf->apiUsage()?->remaining();
```

Qualquer endpoint não coberto: `$sf->rest()->call('GET', 'sobjects/Account/describe')`.

## Webhooks (Apex -> PHP)

```php
$data = \SfKit\Webhook\SignatureVerifier::fromGlobals($secret); // HMAC-SHA256 em X-Signature
```

## Laravel

Auto-discovery ativo. `php artisan vendor:publish --tag=salesforce-config` e preencha `SF_*` no `.env`.
Use `Salesforce::query('Account')...` (facade) ou injete `SfKit\Salesforce`.

## Testes

`composer install && composer test` (os testes usam um cliente PSR-18 falso, sem rede).

### Roadmap

- [ ] Pub/Sub API (gRPC) e CometD/Streaming para Platform Events e CDC
- [ ] Metadata API / Tooling avançado (deploy de metadados)
- [ ] Analytics (Reports/Dashboards) e UI API
- [ ] Connect API (Chatter, Experience Cloud) e Einstein/Data Cloud
- [ ] Bundle Symfony, driver de fila para Bulk assíncrono
- [ ] Geração de classes tipadas a partir do `describe`
- [ ] Testes de integração contra uma Developer Edition

> Versão de API padrão `v65.0`: ajuste em `Config` para a mais recente da sua org (`$sf->rest()->versions()`).
