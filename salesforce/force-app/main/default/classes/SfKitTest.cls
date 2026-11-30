/**
 * Testes do cliente (SfKit), assinatura (SfKitSigner) e resposta (SfKitResponse).
 */
@IsTest
private class SfKitTest {
    private static void configure(String secret) {
        SfKitSettings.testOverride = new SfKit_Setting__mdt(
            Named_Credential__c = 'SfKit_PHP',
            Signing_Secret__c = secret,
            Timeout_Seconds__c = 10
        );
    }

    @IsTest
    static void signerMatchesPhpVector() {
        // Vetor idêntico ao de php/tests/Server/AppTest.php::testCrossLanguageVector
        String c = SfKitSigner.canonical('1700000000', '005000000000001', '00D000000000001', 'post', '/orders', 'a=1', '{"x":1}');
        System.assertEquals('1700000000\n005000000000001\n00D000000000001\nPOST\n/orders\na=1\n{"x":1}', c);
        System.assertEquals('/9wtqFrHGajrhZYvMG5uBh40xCX/GDZdjhD6RK/4hA8=', SfKitSigner.sign('topsecret', c));
    }

    @IsTest
    static void getBuildsEndpointQueryAndSignature() {
        configure('abc');
        SfKitMock m = new SfKitMock(200, '[{"Id":"1"}]');
        Test.setMock(HttpCalloutMock.class, m);

        Test.startTest();
        SfKitResponse r = SfKit.get('/orders', new Map<String, Object>{ 'status' => 'open', 'page' => 2, 'skip' => null });
        Test.stopTest();

        System.assertEquals('callout:SfKit_PHP/orders?page=2&status=open', m.captured.getEndpoint());
        System.assertEquals('GET', m.captured.getMethod());
        String ts = m.captured.getHeader('X-SfKit-Timestamp');
        String expected = SfKitSigner.sign('abc', SfKitSigner.canonical(ts, UserInfo.getUserId(), UserInfo.getOrganizationId(), 'GET', '/orders', 'page=2&status=open', ''));
        System.assertEquals(expected, m.captured.getHeader('X-SfKit-Signature'));
        System.assertEquals(1, r.asList().size());
        System.assertNotEquals(null, r.requestId);
    }

    @IsTest
    static void postSendsJsonBodyAndSkipsSignatureWithoutSecret() {
        configure('');
        SfKitMock m = new SfKitMock(201, '{"id":"9"}');
        Test.setMock(HttpCalloutMock.class, m);

        Test.startTest();
        SfKitResponse r = SfKit.post('/orders', new Map<String, Object>{ 'accountId' => '001' });
        Test.stopTest();

        System.assertEquals('{"accountId":"001"}', m.captured.getBody());
        System.assertEquals(null, m.captured.getHeader('X-SfKit-Signature'));
        System.assertEquals('9', r.asMap().get('id'));
    }

    @IsTest
    static void phpErrorBecomesSfKitException() {
        configure('abc');
        Test.setMock(HttpCalloutMock.class, new SfKitMock(404, '{"error":{"code":"ORDER_NOT_FOUND","message":"Pedido não encontrado"}}'));

        Test.startTest();
        try {
            SfKit.get('/orders/1');
            System.assert(false, 'deveria lançar');
        } catch (SfKitException e) {
            System.assertEquals(404, e.statusCode);
            System.assertEquals('ORDER_NOT_FOUND', e.errorCode);
            System.assertEquals('Pedido não encontrado', e.getMessage());
        }
        Test.stopTest();
    }

    @IsTest
    static void sendRawDoesNotThrowOnHttpError() {
        configure('');
        Test.setMock(HttpCalloutMock.class, new SfKitMock(500, '<html>boom</html>'));
        Test.startTest();
        SfKitResponse r = SfKit.sendRaw('GET', '/x', null, null);
        Test.stopTest();
        System.assertEquals(false, r.isSuccess());
        System.assertEquals('<html>boom</html>', r.json());
    }

    @IsTest
    static void rejectsUnsafePaths() {
        for (String bad : new List<String>{ 'orders', '/a/../b', '/a?x=1', '/a b', '//x', null }) {
            try {
                SfKit.validatePath(bad);
                System.assert(false, 'aceitou caminho inválido: ' + bad);
            } catch (SfKitException e) {
                System.assertEquals('INVALID_PATH', e.errorCode);
            }
        }
        System.assertEquals('/orders/42', SfKit.validatePath('/orders/42'));
    }
}
