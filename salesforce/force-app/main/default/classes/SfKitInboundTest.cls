/**
 * Testes do endpoint PHP -> Apex (SfKitInbound) e do contrato SfKitHandler.
 */
@IsTest
private class SfKitInboundTest {
    public class EchoHandler implements SfKitHandler {
        public Object handle(SfKitContext ctx) {
            if (ctx.method == 'DELETE') {
                throw SfKitException.of(409, 'CONFLICT', 'não pode apagar');
            }
            return new Map<String, Object>{ 'method' => ctx.method, 'first' => ctx.part(0), 'body' => ctx.body(), 'q' => ctx.params.get('q') };
        }
    }

    public class NotAHandler {
    }

    private static Map<String, Object> call(String method, String uri, String body, Map<String, String> params) {
        RestRequest req = new RestRequest();
        req.requestURI = uri;
        req.httpMethod = method;
        req.requestBody = body == null ? null : Blob.valueOf(body);
        if (params != null) {
            req.params.putAll(params);
        }
        RestContext.request = req;
        RestContext.response = new RestResponse();
        if (method == 'POST') {
            SfKitInbound.doPost();
        } else if (method == 'DELETE') {
            SfKitInbound.doDelete();
        } else {
            SfKitInbound.doGet();
        }
        return (Map<String, Object>) JSON.deserializeUntyped(RestContext.response.responseBody.toString());
    }

    @IsTest
    static void dispatchesToHandler() {
        Map<String, Object> out = call('POST', '/services/apexrest/sfkit/v1/SfKitInboundTest.EchoHandler/42/items', '{"a":1}', new Map<String, String>{ 'q' => 'x' });
        System.assertEquals(200, RestContext.response.statusCode);
        Map<String, Object> data = (Map<String, Object>) out.get('data');
        System.assertEquals('POST', data.get('method'));
        System.assertEquals('42', data.get('first'));
        System.assertEquals('x', data.get('q'));
        System.assertEquals(1, ((Map<String, Object>) data.get('body')).get('a'));
    }

    @IsTest
    static void handlerErrorKeepsStatusAndCode() {
        Map<String, Object> out = call('DELETE', '/services/apexrest/sfkit/v1/SfKitInboundTest.EchoHandler', null, null);
        System.assertEquals(409, RestContext.response.statusCode);
        System.assertEquals('CONFLICT', ((Map<String, Object>) out.get('error')).get('code'));
    }

    @IsTest
    static void onlyHandlersAreExecutable() {
        call('GET', '/services/apexrest/sfkit/v1/SfKitInboundTest.NotAHandler', null, null);
        System.assertEquals(404, RestContext.response.statusCode);
        call('GET', '/services/apexrest/sfkit/v1/DoesNotExist', null, null);
        System.assertEquals(404, RestContext.response.statusCode);
        call('GET', '/services/apexrest/sfkit/v1/', null, null);
        System.assertEquals(404, RestContext.response.statusCode);
        call('GET', '/services/apexrest/sfkit/v1/bad-name!', null, null);
        System.assertEquals(404, RestContext.response.statusCode);
    }

    @IsTest
    static void invalidJsonBodyIs400() {
        call('POST', '/services/apexrest/sfkit/v1/SfKitInboundTest.EchoHandler', '{oops', null);
        System.assertEquals(400, RestContext.response.statusCode);
    }
}
