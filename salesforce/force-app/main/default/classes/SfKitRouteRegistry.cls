/**
 * @description Lista de rotas do PHP que o LWC pode chamar (Custom Metadata "SfKit_Route__mdt").
 *
 * POR QUE EXISTE: o SfKitGateway é um proxy genérico exposto ao navegador. Sem lista de permissão,
 * qualquer usuário poderia chamar qualquer rota do seu PHP. Aqui você libera, rota a rota:
 *
 *   Path_Pattern__c        /orders  |  /orders/{id}  |  /reports/*   ("*" no fim = qualquer subcaminho)
 *   Methods__c             GET,POST   (vazio = só GET)
 *   Required_Permission__c (opcional) API name de uma Custom Permission que o usuário precisa ter
 *   Active__c              liga/desliga a rota
 *
 * Rota que não está aqui = bloqueada (ROUTE_NOT_ALLOWED).
 */
public with sharing class SfKitRouteRegistry {
    /** @description Somente testes: injeta rotas em memória. */
    @TestVisible
    private static List<SfKit_Route__mdt> testRoutes;

    /** @description Primeira rota ativa que casa com método+caminho; null se nenhuma. */
    public static SfKit_Route__mdt find(String method, String path) {
        List<SfKit_Route__mdt> routes = testRoutes != null ? testRoutes : SfKit_Route__mdt.getAll().values();
        List<String> segments = split(path);
        for (SfKit_Route__mdt r : routes) {
            if (r.Active__c == true && methodAllowed(r.Methods__c, method) && matches(r.Path_Pattern__c, segments)) {
                return r;
            }
        }
        return null;
    }

    /** @description true se a rota não exige permissão, ou o usuário atual a possui. */
    public static Boolean isPermitted(SfKit_Route__mdt route) {
        return String.isBlank(route.Required_Permission__c) || FeatureManagement.checkPermission(route.Required_Permission__c.trim());
    }

    @TestVisible
    private static Boolean methodAllowed(String configured, String method) {
        String configuredList = String.isBlank(configured) ? 'GET' : configured;
        for (String m : configuredList.split(',')) {
            if (m.trim().equalsIgnoreCase(method)) {
                return true;
            }
        }
        return false;
    }

    @TestVisible
    private static Boolean matches(String pattern, List<String> segments) {
        if (String.isBlank(pattern)) {
            return false;
        }
        List<String> pat = split(pattern);
        for (Integer i = 0; i < pat.size(); i++) {
            if (pat[i] == '*' && i == pat.size() - 1) {
                return segments.size() >= i;
            }
            if (i >= segments.size()) {
                return false;
            }
            Boolean isParam = pat[i].startsWith('{') && pat[i].endsWith('}');
            if (!isParam && pat[i] != segments[i]) {
                return false;
            }
        }
        return pat.size() == segments.size();
    }

    private static List<String> split(String path) {
        List<String> out = new List<String>();
        for (String s : path.split('/')) {
            if (String.isNotBlank(s)) {
                out.add(s);
            }
        }
        return out;
    }
}
