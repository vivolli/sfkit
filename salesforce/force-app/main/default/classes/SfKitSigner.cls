/**
 * @description Assinatura HMAC-SHA256 das chamadas Apex -> PHP.
 *              O PHP valida com SfKit\Server\Middleware\VerifySignature.
 *
 * FORMATO (idêntico ao de php/src/Server/Signature.php — não altere um lado sem o outro):
 *   canonical = timestamp \n userId \n orgId \n METHOD \n path \n query \n body
 *   assinatura = base64( HMAC_SHA256(segredo, canonical) )
 *
 * "path" é o caminho sem query (/orders/1); "query" é a query string sem "?" ('' se não houver).
 */
public with sharing class SfKitSigner {
    /** @description Monta a string que será assinada. Valores nulos viram ''. */
    public static String canonical(String ts, String userId, String orgId, String method, String path, String query, String body) {
        return String.join(
            new List<String>{ nz(ts), nz(userId), nz(orgId), nz(method).toUpperCase(), nz(path), nz(query), nz(body) },
            '\n'
        );
    }

    /** @description base64(HMAC-SHA256(secret, canonical)). */
    public static String sign(String secret, String canonical) {
        Blob mac = Crypto.generateMac('HmacSHA256', Blob.valueOf(canonical), Blob.valueOf(secret));
        return EncodingUtil.base64Encode(mac);
    }

    /** @description Segundos Unix (UTC) atuais. */
    public static Long nowSeconds() {
        return Decimal.valueOf(DateTime.now().getTime()).divide(1000, 0, System.RoundingMode.DOWN).longValue();
    }

    private static String nz(String s) {
        return s == null ? '' : s;
    }
}
