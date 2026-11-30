/**
 * @description Resposta de uma chamada ao PHP (retorno de SfKit.get/post/put/patch/del).
 *
 * Exemplo:
 *   SfKitResponse r = SfKit.get('/orders', new Map<String,Object>{ 'status' => 'open' });
 *   List<Object> orders = r.asList();          // JSON array
 *   Map<String,Object> one = r.asMap();        // JSON object
 *   MyDto dto = (MyDto) r.as(MyDto.class);     // tipado
 */
public class SfKitResponse {
    public Integer statusCode;
    public String body;
    public Map<String, String> headers = new Map<String, String>();
    /** @description Id de correlação enviado no header X-SfKit-Request-Id (procure o mesmo id nos logs do PHP). */
    public String requestId;

    public Boolean isSuccess() {
        return statusCode != null && statusCode >= 200 && statusCode < 300;
    }

    /** @description JSON desserializado (Map, List ou primitivo). Corpo vazio = null; não-JSON = o texto cru. */
    public Object json() {
        if (String.isBlank(body)) {
            return null;
        }
        try {
            return JSON.deserializeUntyped(body);
        } catch (JSONException e) {
            return body;
        }
    }

    /** @description JSON object como Map (null se o corpo não for um objeto). */
    public Map<String, Object> asMap() {
        Object o = json();
        return (o instanceof Map<String, Object>) ? (Map<String, Object>) o : null;
    }

    /** @description JSON array como List (null se o corpo não for um array). */
    public List<Object> asList() {
        Object o = json();
        return (o instanceof List<Object>) ? (List<Object>) o : null;
    }

    /** @description Desserializa para uma classe Apex: (Pedido) r.as(Pedido.class). */
    public Object as(Type apexType) {
        return JSON.deserialize(body, apexType);
    }
}
