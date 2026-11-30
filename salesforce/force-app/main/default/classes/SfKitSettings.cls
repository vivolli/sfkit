/**
 * @description Lê a configuração do SfKit (Custom Metadata "SfKit_Setting__mdt", registro "Default").
 *
 * Campos:
 *   Named_Credential__c  nome da Named Credential que aponta para o seu PHP (padrão: SfKit_PHP)
 *   Signing_Secret__c    segredo HMAC compartilhado com o PHP (VerifySignature). Vazio = não assina.
 *   Timeout_Seconds__c   timeout do callout, 1..120 (padrão: 30)
 *
 * Dica de segurança: o mesmo segredo deve estar em SFKIT_SECRET no servidor PHP.
 */
public with sharing class SfKitSettings {
    public static final String DEFAULT_NAMED_CREDENTIAL = 'SfKit_PHP';
    public static final Integer DEFAULT_TIMEOUT_SECONDS = 30;

    /** @description Somente testes: injeta uma configuração em memória. */
    @TestVisible
    private static SfKit_Setting__mdt testOverride;

    private static SfKit_Setting__mdt current() {
        if (testOverride != null) {
            return testOverride;
        }
        return SfKit_Setting__mdt.getInstance('Default');
    }

    /** @description Nome da Named Credential usada nos callouts. */
    public static String namedCredential() {
        SfKit_Setting__mdt s = current();
        return (s != null && String.isNotBlank(s.Named_Credential__c)) ? s.Named_Credential__c.trim() : DEFAULT_NAMED_CREDENTIAL;
    }

    /** @description Segredo HMAC ('' se não configurado). */
    public static String signingSecret() {
        SfKit_Setting__mdt s = current();
        return (s != null && String.isNotBlank(s.Signing_Secret__c)) ? s.Signing_Secret__c : '';
    }

    /** @description Timeout em milissegundos (limite do Apex: 120000). */
    public static Integer timeoutMillis() {
        SfKit_Setting__mdt s = current();
        Integer sec = DEFAULT_TIMEOUT_SECONDS;
        if (s != null && s.Timeout_Seconds__c != null) {
            sec = Math.min(120, Math.max(1, s.Timeout_Seconds__c.intValue()));
        }
        return sec * 1000;
    }
}
