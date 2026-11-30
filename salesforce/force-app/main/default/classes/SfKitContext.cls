/**
 * @description Dados da chamada recebida pelo handler (PHP -> Apex).
 *
 *   ctx.method        'GET' | 'POST' | ...
 *   ctx.pathParts     segmentos depois do nome do handler:  /sfkit/v1/OrderHandler/42/items -> ['42','items']
 *   ctx.params        query string (?status=open)
 *   ctx.body()        corpo JSON como Map
 *   ctx.bodyAs(Type)  corpo JSON como classe Apex
 */
public class SfKitContext {
    public String method;
    public List<String> pathParts = new List<String>();
    public Map<String, String> params = new Map<String, String>();
    public String rawBody;

    private Map<String, Object> parsed;

    /** @description Corpo JSON (objeto) como Map. Corpo vazio = Map vazio. JSON inválido = 400. */
    public Map<String, Object> body() {
        if (parsed == null) {
            if (String.isBlank(rawBody)) {
                parsed = new Map<String, Object>();
            } else {
                try {
                    Object o = JSON.deserializeUntyped(rawBody);
                    if (!(o instanceof Map<String, Object>)) {
                        throw SfKitException.of(400, 'INVALID_JSON', 'O corpo deve ser um objeto JSON.');
                    }
                    parsed = (Map<String, Object>) o;
                } catch (JSONException e) {
                    throw SfKitException.of(400, 'INVALID_JSON', 'Corpo JSON inválido.');
                }
            }
        }
        return parsed;
    }

    /** @description Corpo desserializado para uma classe Apex. */
    public Object bodyAs(Type apexType) {
        return JSON.deserialize(rawBody, apexType);
    }

    /** @description Segmento i do caminho (null se não existir). */
    public String part(Integer i) {
        return i >= 0 && i < pathParts.size() ? pathParts[i] : null;
    }
}
