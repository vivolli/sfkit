/**
 * Mock de callout reutilizável nos testes do SfKit (e nos seus!).
 *
 *   SfKitMock m = new SfKitMock(200, '{"ok":true}');
 *   Test.setMock(HttpCalloutMock.class, m);
 *   ... chama seu código ...
 *   System.assertEquals('callout:SfKit_PHP/orders', m.captured.getEndpoint());
 */
@IsTest
public class SfKitMock implements HttpCalloutMock {
    /** @description Último HttpRequest enviado (para asserts). */
    public HttpRequest captured;
    private Integer status;
    private String body;

    public SfKitMock(Integer status, String body) {
        this.status = status;
        this.body = body;
    }

    public HttpResponse respond(HttpRequest req) {
        captured = req;
        HttpResponse r = new HttpResponse();
        r.setStatusCode(status);
        r.setBody(body);
        return r;
    }
}
