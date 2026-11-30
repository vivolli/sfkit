/**
 * @description Ponte LWC -> Apex -> PHP. É o ÚNICO controller que seus componentes precisam.
 *
 * Você normalmente NÃO usa esta classe direto: use o módulo JavaScript "c/sfkitApi"
 * (php.get / php.post ...), que chama estes métodos e trata os erros por você.
 *
 * SEGURANÇA (em camadas):
 *   1. Só usuários com o Permission Set "SfKit_User" (acesso à classe) chegam aqui.
 *   2. O caminho precisa estar liberado em SfKit_Route__mdt (lista de permissão por rota+método).
 *   3. A rota pode exigir uma Custom Permission específica.
 *   4. A chamada ao PHP é assinada (HMAC) com o Id do usuário e da org.
 *   5. O navegador nunca vê a URL, o segredo nem as credenciais do PHP.
 *
 * ERROS: lançados como AuraHandledException cuja mensagem é um JSON:
 *   {"status":404,"code":"ORDER_NOT_FOUND","message":"Pedido não encontrado"}
 * O módulo sfkitApi converte isso em SfKitError no JavaScript.
 */
public with sharing class SfKitGateway {
    private static final Set<String> METHODS = new Set<String>{ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' };

    /**
     * @description GET com cache do LWC (use com @wire ou imperativo). Para dados que mudam, prefira send().
     * @param path  rota do PHP (ex.: /orders)
     * @param query parâmetros de query
     * @return {status, data, requestId}
     */
    @AuraEnabled(cacheable=true)
    public static Map<String, Object> get(String path, Map<String, Object> query) {
        return exec('GET', path, query, null);
    }

    /**
     * @description Qualquer método, sem cache. Usado por php.post/put/patch/del e php.get sem cache.
     * @param bodyJson corpo já em JSON (string) ou null
     * @return {status, data, requestId}
     */
    @AuraEnabled
    public static Map<String, Object> send(String method, String path, Map<String, Object> query, String bodyJson) {
        return exec(method, path, query, bodyJson);
    }

    private static Map<String, Object> exec(String method, String path, Map<String, Object> query, String bodyJson) {
        try {
            String m = String.isBlank(method) ? 'GET' : method.toUpperCase();
            if (!METHODS.contains(m)) {
                throw SfKitException.of(405, 'METHOD_NOT_SUPPORTED', 'Método não suportado: ' + method);
            }
            SfKit.validatePath(path);

            SfKit_Route__mdt route = SfKitRouteRegistry.find(m, path);
            if (route == null) {
                throw SfKitException.of(403, 'ROUTE_NOT_ALLOWED', 'Rota não liberada em SfKit_Route__mdt: ' + m + ' ' + path);
            }
            if (!SfKitRouteRegistry.isPermitted(route)) {
                throw SfKitException.of(403, 'PERMISSION_DENIED', 'Você não tem permissão para esta operação.');
            }

            SfKitResponse res = SfKit.send(m, path, query, bodyJson);
            return new Map<String, Object>{ 'status' => res.statusCode, 'data' => res.json(), 'requestId' => res.requestId };
        } catch (SfKitException e) {
            throw toAura(e);
        }
    }

    private static AuraHandledException toAura(SfKitException e) {
        String payload = JSON.serialize(
            new Map<String, Object>{ 'status' => e.statusCode, 'code' => e.errorCode, 'message' => e.getMessage() }
        );
        AuraHandledException a = new AuraHandledException(payload);
        a.setMessage(payload);
        return a;
    }
}
