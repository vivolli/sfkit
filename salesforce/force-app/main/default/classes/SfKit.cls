/**
 * @description Cliente Apex -> PHP. É a "porta de saída" do Salesforce para o seu backend PHP.
 *
 * Como funciona: monta o request, assina (HMAC), envia pela Named Credential configurada em
 * SfKit_Setting__mdt e devolve um SfKitResponse. Se o PHP responder 4xx/5xx, lança SfKitException
 * (com status e código vindos do PHP).
 *
 * USO BÁSICO (em qualquer Apex: trigger, batch, queueable, controller...):
 *
 *   SfKitResponse r = SfKit.get('/orders');
 *   SfKitResponse r = SfKit.get('/orders', new Map<String,Object>{ 'status' => 'open', 'page' => 2 });
 *   SfKitResponse r = SfKit.post('/orders', new Map<String,Object>{ 'accountId' => acc.Id });
 *   SfKitResponse r = SfKit.put('/orders/42', body);
 *   SfKitResponse r = SfKit.patch('/orders/42', body);
 *   SfKitResponse r = SfKit.del('/orders/42');
 *
 * Corpo (body): qualquer objeto serializável em JSON; se for String, é enviado como está.
 * Para NÃO lançar exceção em erro HTTP, use SfKit.sendRaw(...).
 *
 * LIMITES DO SALESFORCE: callouts não podem ocorrer depois de DML pendente na mesma transação
 * e valem para o limite de 100 callouts por transação. De trigger, use Queueable com
 * Database.AllowsCallouts.
 */
public with sharing class SfKit {
    public static SfKitResponse get(String path) {
        return send('GET', path, null, null);
    }

    public static SfKitResponse get(String path, Map<String, Object> query) {
        return send('GET', path, query, null);
    }

    public static SfKitResponse post(String path, Object body) {
        return send('POST', path, null, body);
    }

    public static SfKitResponse put(String path, Object body) {
        return send('PUT', path, null, body);
    }

    public static SfKitResponse patch(String path, Object body) {
        return send('PATCH', path, null, body);
    }

    public static SfKitResponse del(String path) {
        return send('DELETE', path, null, null);
    }

    /**
     * @description Envia e lança SfKitException se o status não for 2xx.
     * @param method GET|POST|PUT|PATCH|DELETE
     * @param path   caminho no PHP, começando com "/" (ex.: /orders/42)
     * @param query  parâmetros de query (valores nulos são ignorados)
     * @param body   corpo (Object -> JSON; String -> cru)
     */
    public static SfKitResponse send(String method, String path, Map<String, Object> query, Object body) {
        SfKitResponse res = sendRaw(method, path, query, body);
        if (!res.isSuccess()) {
            throw toException(res);
        }
        return res;
    }

    /** @description Igual a send(), mas NUNCA lança por status HTTP (só por falha de rede/caminho inválido). */
    public static SfKitResponse sendRaw(String method, String path, Map<String, Object> query, Object body) {
        String p = validatePath(path);
        String qs = buildQuery(query);
        String payload = body == null ? '' : (body instanceof String ? (String) body : JSON.serialize(body));
        String requestId = EncodingUtil.convertToHex(Crypto.generateAesKey(128));

        HttpRequest req = new HttpRequest();
        req.setEndpoint('callout:' + SfKitSettings.namedCredential() + p + (qs == '' ? '' : '?' + qs));
        req.setMethod(method.toUpperCase());
        req.setTimeout(SfKitSettings.timeoutMillis());
        req.setHeader('Accept', 'application/json');
        req.setHeader('X-SfKit-Request-Id', requestId);
        if (payload != '') {
            req.setHeader('Content-Type', 'application/json');
            req.setBody(payload);
        }

        String secret = SfKitSettings.signingSecret();
        if (secret != '') {
            String ts = String.valueOf(SfKitSigner.nowSeconds());
            String userId = UserInfo.getUserId();
            String orgId = UserInfo.getOrganizationId();
            req.setHeader('X-SfKit-Timestamp', ts);
            req.setHeader('X-SfKit-User', userId);
            req.setHeader('X-SfKit-Org', orgId);
            req.setHeader('X-SfKit-Signature', SfKitSigner.sign(secret, SfKitSigner.canonical(ts, userId, orgId, method, p, qs, payload)));
        }

        HttpResponse hr;
        try {
            hr = new Http().send(req);
        } catch (CalloutException e) {
            throw SfKitException.of(0, 'NETWORK_ERROR', 'Falha ao chamar o PHP: ' + e.getMessage());
        }

        SfKitResponse res = new SfKitResponse();
        res.statusCode = hr.getStatusCode();
        res.body = hr.getBody();
        res.requestId = requestId;
        for (String k : hr.getHeaderKeys()) {
            if (k != null) {
                res.headers.put(k, hr.getHeader(k));
            }
        }
        return res;
    }

    /**
     * @description Converte um erro do PHP ({"error":{"code","message"}}) em SfKitException.
     */
    public static SfKitException toException(SfKitResponse res) {
        String code = 'HTTP_' + res.statusCode;
        String message = 'O PHP respondeu HTTP ' + res.statusCode;
        Map<String, Object> m = res.asMap();
        if (m != null && m.get('error') instanceof Map<String, Object>) {
            Map<String, Object> err = (Map<String, Object>) m.get('error');
            if (err.get('code') != null) {
                code = String.valueOf(err.get('code'));
            }
            if (err.get('message') != null) {
                message = String.valueOf(err.get('message'));
            }
        }
        return SfKitException.of(res.statusCode, code, message);
    }

    /**
     * @description Só aceita caminhos simples: começa com "/", letras/números/._~-/ e sem "..".
     *              (impede path traversal e injeção de query/URL).
     */
    public static String validatePath(String path) {
        if (String.isBlank(path) || !Pattern.matches('^/[A-Za-z0-9._~/-]*$', path) || path.contains('..') || path.contains('//')) {
            throw SfKitException.of(400, 'INVALID_PATH', 'Caminho inválido: ' + path);
        }
        return path;
    }

    /** @description Query string determinística (chaves ordenadas, valores url-encoded, nulos ignorados). */
    public static String buildQuery(Map<String, Object> query) {
        if (query == null || query.isEmpty()) {
            return '';
        }
        List<String> keys = new List<String>(query.keySet());
        keys.sort();
        List<String> parts = new List<String>();
        for (String k : keys) {
            Object v = query.get(k);
            if (v != null) {
                parts.add(EncodingUtil.urlEncode(k, 'UTF-8') + '=' + EncodingUtil.urlEncode(String.valueOf(v), 'UTF-8'));
            }
        }
        return String.join(parts, '&');
    }
}
