/**
 * @description Porta de entrada PHP -> Apex: /services/apexrest/sfkit/v1/<Handler>[/sub/caminhos]
 *
 * Despacha para a classe <Handler> SE ela implementar SfKitHandler. Respostas:
 *   sucesso  200  {"data": <retorno do handler>}
 *   erro     4xx/5xx  {"error":{"code","message"}}
 *
 * Autenticação: é a REST API normal do Salesforce (o PHP usa o token OAuth do SfKit\Salesforce).
 * O usuário de integração precisa de acesso às classes (Permission Set) — como em qualquer Apex REST.
 */
@RestResource(urlMapping='/sfkit/v1/*')
global with sharing class SfKitInbound {
    @HttpGet
    global static void doGet() {
        dispatch('GET');
    }

    @HttpPost
    global static void doPost() {
        dispatch('POST');
    }

    @HttpPut
    global static void doPut() {
        dispatch('PUT');
    }

    @HttpPatch
    global static void doPatch() {
        dispatch('PATCH');
    }

    @HttpDelete
    global static void doDelete() {
        dispatch('DELETE');
    }

    private static void dispatch(String method) {
        RestRequest req = RestContext.request;
        RestResponse res = RestContext.response;
        res.addHeader('Content-Type', 'application/json');
        try {
            List<String> parts = new List<String>();
            for (String s : req.requestURI.substringAfter('/sfkit/v1/').split('/')) {
                if (String.isNotBlank(s)) {
                    parts.add(s);
                }
            }
            if (parts.isEmpty() || !Pattern.matches('^[A-Za-z][A-Za-z0-9_.]*$', parts[0])) {
                throw SfKitException.of(404, 'HANDLER_NOT_FOUND', 'Informe o handler: /sfkit/v1/<NomeDaClasse>');
            }
            SfKitHandler handler = resolve(parts[0]);

            SfKitContext ctx = new SfKitContext();
            ctx.method = method;
            ctx.pathParts = parts.size() > 1 ? slice(parts, 1) : new List<String>();
            ctx.params = req.params;
            ctx.rawBody = req.requestBody == null ? '' : req.requestBody.toString();

            respond(res, 200, new Map<String, Object>{ 'data' => handler.handle(ctx) });
        } catch (SfKitException e) {
            fail(res, e.statusCode == null ? 400 : e.statusCode, e.errorCode == null ? 'ERROR' : e.errorCode, e.getMessage());
        } catch (Exception e) {
            fail(res, 500, 'INTERNAL_ERROR', e.getMessage());
        }
    }

    private static SfKitHandler resolve(String name) {
        Type t = Type.forName(name);
        Object instance = t == null ? null : t.newInstance();
        if (!(instance instanceof SfKitHandler)) {
            throw SfKitException.of(404, 'HANDLER_NOT_FOUND', 'Handler não encontrado (a classe precisa implementar SfKitHandler): ' + name);
        }
        return (SfKitHandler) instance;
    }

    private static List<String> slice(List<String> src, Integer start) {
        List<String> out = new List<String>();
        for (Integer i = start; i < src.size(); i++) {
            out.add(src[i]);
        }
        return out;
    }

    private static void fail(RestResponse res, Integer status, String code, String message) {
        respond(res, status, new Map<String, Object>{ 'error' => new Map<String, Object>{ 'code' => code, 'message' => message } });
    }

    private static void respond(RestResponse res, Integer status, Object payload) {
        res.statusCode = status;
        res.responseBody = Blob.valueOf(JSON.serialize(payload));
    }
}
