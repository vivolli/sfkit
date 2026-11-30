/**
 * @description Exceção única do SfKit. Carrega o status HTTP e um código de erro estável,
 *              para você tratar sem depender do texto da mensagem.
 *
 * Exemplo:
 *   try {
 *       SfKit.get('/orders/123');
 *   } catch (SfKitException e) {
 *       if (e.errorCode == 'ORDER_NOT_FOUND') { ... }
 *       System.debug(e.statusCode + ' ' + e.getMessage());
 *   }
 *
 * Códigos gerados pelo próprio SfKit (os demais vêm do PHP, via HttpException):
 *   NETWORK_ERROR, INVALID_PATH, METHOD_NOT_SUPPORTED, ROUTE_NOT_ALLOWED, PERMISSION_DENIED,
 *   INVALID_JSON, HANDLER_NOT_FOUND, INTERNAL_ERROR
 */
public class SfKitException extends Exception {
    /** @description Status HTTP (0 = falha de rede/timeout, sem resposta). */
    public Integer statusCode;
    /** @description Código de erro estável (ex.: VALIDATION_ERROR, ROUTE_NOT_ALLOWED). */
    public String errorCode;

    /** @description Atalho para criar a exceção já preenchida. */
    public static SfKitException of(Integer statusCode, String errorCode, String message) {
        SfKitException e = new SfKitException(message);
        e.statusCode = statusCode;
        e.errorCode = errorCode;
        return e;
    }
}
