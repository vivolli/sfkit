/**
 * @description Contrato para classes Apex que o PHP pode chamar (PHP -> Apex).
 *
 * Crie uma classe que implemente SfKitHandler e ela fica disponível em:
 *   /services/apexrest/sfkit/v1/<NomeDaClasse>
 *
 * Do PHP:   $sf->apex()->handler('OrderHandler', 'POST', ['accountId' => '001...']);
 *
 * Exemplo:
 *   public with sharing class OrderHandler implements SfKitHandler {
 *       public Object handle(SfKitContext ctx) {
 *           if (ctx.method == 'POST') {
 *               String accountId = (String) ctx.body().get('accountId');
 *               // ... lógica ...
 *               return new Map<String,Object>{ 'ok' => true };
 *           }
 *           throw SfKitException.of(405, 'METHOD_NOT_ALLOWED', 'Use POST');
 *       }
 *   }
 *
 * O que você retornar vira {"data": ...}. Lance SfKitException para devolver erro com status/código.
 * Só classes que implementam esta interface são executáveis — nada mais é exposto.
 */
public interface SfKitHandler {
    Object handle(SfKitContext ctx);
}
