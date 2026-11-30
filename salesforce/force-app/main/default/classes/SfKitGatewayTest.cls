/**
 * Testes do SfKitGateway e do SfKitRouteRegistry (lista de rotas permitidas).
 */
@IsTest
private class SfKitGatewayTest {
    private static void routes() {
        SfKitRouteRegistry.testRoutes = new List<SfKit_Route__mdt>{
            new SfKit_Route__mdt(Path_Pattern__c = '/orders', Methods__c = 'GET,POST', Active__c = true),
            new SfKit_Route__mdt(Path_Pattern__c = '/orders/{id}', Methods__c = 'GET', Active__c = true),
            new SfKit_Route__mdt(Path_Pattern__c = '/reports/*', Methods__c = 'GET', Active__c = true),
            new SfKit_Route__mdt(Path_Pattern__c = '/secret', Methods__c = 'GET', Active__c = true, Required_Permission__c = 'SfKit_Does_Not_Exist'),
            new SfKit_Route__mdt(Path_Pattern__c = '/off', Methods__c = 'GET', Active__c = false)
        };
        SfKitSettings.testOverride = new SfKit_Setting__mdt(Named_Credential__c = 'SfKit_PHP', Signing_Secret__c = 'abc');
    }

    private static String errorCode(AuraHandledException e) {
        return (String) ((Map<String, Object>) JSON.deserializeUntyped(e.getMessage())).get('code');
    }

    @IsTest
    static void registryMatching() {
        routes();
        System.assertNotEquals(null, SfKitRouteRegistry.find('GET', '/orders'));
        System.assertNotEquals(null, SfKitRouteRegistry.find('POST', '/orders'));
        System.assertNotEquals(null, SfKitRouteRegistry.find('GET', '/orders/123'));
        System.assertNotEquals(null, SfKitRouteRegistry.find('GET', '/reports/2026/q1'));
        System.assertEquals(null, SfKitRouteRegistry.find('DELETE', '/orders'));
        System.assertEquals(null, SfKitRouteRegistry.find('GET', '/orders/1/items'));
        System.assertEquals(null, SfKitRouteRegistry.find('GET', '/off'));
        System.assertEquals(null, SfKitRouteRegistry.find('GET', '/unknown'));
    }

    @IsTest
    static void allowedRouteReturnsStatusAndData() {
        routes();
        Test.setMock(HttpCalloutMock.class, new SfKitMock(200, '{"items":[1,2]}'));
        Test.startTest();
        Map<String, Object> out = SfKitGateway.get('/orders', new Map<String, Object>{ 'status' => 'open' });
        Test.stopTest();
        System.assertEquals(200, out.get('status'));
        System.assertEquals(2, ((List<Object>) ((Map<String, Object>) out.get('data')).get('items')).size());
    }

    @IsTest
    static void sendPostForwardsBody() {
        routes();
        SfKitMock m = new SfKitMock(201, '{"id":"1"}');
        Test.setMock(HttpCalloutMock.class, m);
        Test.startTest();
        Map<String, Object> out = SfKitGateway.send('post', '/orders', null, '{"accountId":"001"}');
        Test.stopTest();
        System.assertEquals(201, out.get('status'));
        System.assertEquals('{"accountId":"001"}', m.captured.getBody());
    }

    @IsTest
    static void blockedRoutesAndMethods() {
        routes();
        Map<String, String> cases = new Map<String, String>{
            'DELETE|/orders' => 'ROUTE_NOT_ALLOWED',
            'GET|/unknown' => 'ROUTE_NOT_ALLOWED',
            'GET|/off' => 'ROUTE_NOT_ALLOWED',
            'GET|/secret' => 'PERMISSION_DENIED',
            'GET|/a/../orders' => 'INVALID_PATH',
            'TRACE|/orders' => 'METHOD_NOT_SUPPORTED'
        };
        for (String k : cases.keySet()) {
            List<String> p = k.split('\\|');
            try {
                SfKitGateway.send(p[0], p[1], null, null);
                System.assert(false, 'deveria bloquear ' + k);
            } catch (AuraHandledException e) {
                System.assertEquals(cases.get(k), errorCode(e), k);
            }
        }
    }

    @IsTest
    static void phpErrorIsForwardedAsStructuredJson() {
        routes();
        Test.setMock(HttpCalloutMock.class, new SfKitMock(422, '{"error":{"code":"VALIDATION_ERROR","message":"faltou accountId"}}'));
        Test.startTest();
        try {
            SfKitGateway.send('POST', '/orders', null, '{}');
            System.assert(false, 'deveria lançar');
        } catch (AuraHandledException e) {
            Map<String, Object> p = (Map<String, Object>) JSON.deserializeUntyped(e.getMessage());
            System.assertEquals(422, p.get('status'));
            System.assertEquals('VALIDATION_ERROR', p.get('code'));
            System.assertEquals('faltou accountId', p.get('message'));
        }
        Test.stopTest();
    }
}
