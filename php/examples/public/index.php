<?php

/**
 * Backend PHP de exemplo para o LWC "sfkitOrders".
 *
 * Rodar localmente:
 *   SFKIT_SECRET=troque-este-segredo php -S 0.0.0.0:8080 -t examples/public
 *
 * Em produção: coloque atrás de HTTPS e aponte a Named Credential SfKit_PHP para a URL base.
 * O mesmo segredo deve estar em SfKit_Setting__mdt.Default.Signing_Secret__c no Salesforce.
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use SfKit\Server\App;
use SfKit\Server\HttpException;
use SfKit\Server\Middleware\VerifySignature;
use SfKit\Server\Request;
use SfKit\Server\Response;

$secret = getenv('SFKIT_SECRET') ?: throw new RuntimeException('Defina a variável SFKIT_SECRET.');

// "Banco de dados" do exemplo: um arquivo JSON. Troque por PDO/Eloquent/Doctrine no seu projeto.
$file = sys_get_temp_dir() . '/sfkit-orders.json';
$load = static fn (): array => is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
$save = static fn (array $o) => file_put_contents($file, json_encode(array_values($o)));

$app = new App(debug: getenv('APP_DEBUG') === '1');

// 1) Só aceita chamadas assinadas pelo seu Salesforce.
$app->use(new VerifySignature($secret));

// 2) Rotas (as mesmas liberadas em SfKit_Route__mdt no Salesforce).
$app->get('/orders', function (Request $r) use ($load) {
    $status = $r->query('status');

    return array_values(array_filter($load(), static fn ($o) => !$status || $o['status'] === $status));
});

$app->post('/orders', function (Request $r) use ($load, $save) {
    $in = $r->require('customer', 'total');
    $orders = $load();
    $order = [
        'id' => bin2hex(random_bytes(4)),
        'number' => 'PED-' . str_pad((string) (count($orders) + 1), 4, '0', STR_PAD_LEFT),
        'customer' => (string) $in['customer'],
        'total' => (float) $in['total'],
        'status' => 'open',
        'createdBy' => $r->salesforceUserId(), // quem clicou no LWC
    ];
    $orders[] = $order;
    $save($orders);

    return Response::json($order, 201);
});

$app->get('/orders/{id}', function (Request $r) use ($load) {
    foreach ($load() as $o) {
        if ($o['id'] === $r->param('id')) {
            return $o;
        }
    }
    throw new HttpException(404, 'Pedido não encontrado.', 'ORDER_NOT_FOUND');
});

$app->patch('/orders/{id}', function (Request $r) use ($load, $save) {
    $orders = $load();
    foreach ($orders as &$o) {
        if ($o['id'] === $r->param('id')) {
            $o = array_merge($o, array_intersect_key($r->json(), array_flip(['customer', 'total', 'status'])));
            $save($orders);

            return $o;
        }
    }
    throw new HttpException(404, 'Pedido não encontrado.', 'ORDER_NOT_FOUND');
});

$app->delete('/orders/{id}', function (Request $r) use ($load, $save) {
    $orders = $load();
    $left = array_filter($orders, static fn ($o) => $o['id'] !== $r->param('id'));
    if (count($left) === count($orders)) {
        throw new HttpException(404, 'Pedido não encontrado.', 'ORDER_NOT_FOUND');
    }
    $save($left);

    return null; // 204
});

$app->run();
