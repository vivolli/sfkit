# Quickstart: do zero ao primeiro pedido na tela (≈ 20 min)

Você vai ligar três coisas: **servidor PHP** ⇄ **Salesforce (Apex)** ⇄ **componente LWC**.

## 0. Pré-requisitos
- PHP 8.2+ e Composer · Salesforce CLI (`sf`) · uma org (Developer Edition serve) · um endereço HTTPS público para o PHP
  (para testar local: `ngrok http 8080` ou Cloudflare Tunnel).

## 1. Suba o PHP
```bash
cd php
composer install
SFKIT_SECRET="um-segredo-longo-e-aleatorio" php -S 0.0.0.0:8080 -t examples/public
```
Gere o segredo com: `php -r 'echo bin2hex(random_bytes(32));'`

## 2. Publique o lado Salesforce
```bash
cd salesforce
sf org login web --alias minha-org
sf project deploy start --source-dir force-app --target-org minha-org --test-level RunLocalTests
sf org assign permset --name SfKit_User --target-org minha-org      # quem vai usar a tela
```

## 3. Crie a Named Credential (aponta para o seu PHP)
Setup → **Named Credentials** → aba **External Credentials** → *New*:
1. **External Credential** `SfKit_PHP_Ext`, Authentication Protocol = **No Authentication**.
   (Se a sua org exigir um *Principal*, crie um e dê acesso via Permission Set.)
2. Aba **Named Credentials** → *New*: Name `SfKit_PHP`, URL = `https://SEU-DOMINIO` (**sem** barra no final),
   External Credential = `SfKit_PHP_Ext`.
   - Se o PHP roda sob um prefixo (ex.: `https://site.com/api`), ponha o prefixo na URL e use
     `new App(basePath: '/api')` no PHP.
   - Não precisa de Remote Site Settings nem de Trusted URLs (a chamada sai do Apex, não do navegador).

## 4. Configure o segredo
Setup → **Custom Metadata Types** → *SfKit Setting* → **Manage Records** → `Default`:
- `Signing_Secret__c` = **o mesmo** valor de `SFKIT_SECRET`
- `Named_Credential__c` = `SfKit_PHP` (já é o padrão)

## 5. Libere as rotas
Já vêm de exemplo `/orders` (GET, POST) e `/orders/{id}` (GET, PATCH, DELETE).
Para criar as suas: *SfKit Route* → **Manage Records** → New (veja [ARCHITECTURE.md](ARCHITECTURE.md#lista-de-rotas)).

## 6. Coloque o componente em uma página
Lightning App Builder → página Home/App → arraste **SfKit Orders (exemplo)** → Salvar/Ativar.
Clique em **Novo pedido**: LWC → Apex → PHP grava e a lista atualiza.

## 7. Teste a volta (PHP → Salesforce)
```php
$sf = SfKit\Salesforce::withJwt($consumerKey, $username, file_get_contents('server.key'));
$sf->sobjects()->create('Account', ['Name' => 'Criada pelo PHP']);
```
(Precisa de uma Connected App / External Client App com JWT Bearer — veja `php/README.md`.)

## Algo deu errado?
Veja a tabela de erros em [ARCHITECTURE.md](ARCHITECTURE.md#diagnóstico-de-erros). Dica: o `requestId` aparece
no PHP (`$request->requestId()`) e no retorno do gateway — use para casar logs dos dois lados.
