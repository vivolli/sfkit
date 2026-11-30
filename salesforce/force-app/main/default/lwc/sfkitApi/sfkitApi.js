/**
 * sfkitApi — "fetch" do LWC para o seu backend PHP.
 *
 * Por baixo: LWC -> Apex (SfKitGateway) -> PHP. Você só escreve JavaScript:
 *
 *   import { php } from 'c/sfkitApi';
 *
 *   const orders = await php.get('/orders', { status: 'open' });   // GET  /orders?status=open
 *   const created = await php.post('/orders', { accountId });      // POST /orders  (corpo JSON)
 *   await php.patch(`/orders/${id}`, { status: 'paid' });          // PATCH
 *   await php.put(`/orders/${id}`, order);                         // PUT
 *   await php.delete(`/orders/${id}`);                             // DELETE
 *
 * Todas devolvem o JSON do PHP já desserializado (o campo "data" do gateway).
 *
 * ERROS: qualquer falha lança SfKitError (nunca o objeto cru do Apex):
 *
 *   try { await php.post('/orders', {}); }
 *   catch (e) {                       // e instanceof SfKitError
 *       e.message;                    // texto pronto para mostrar ao usuário
 *       e.status;                     // 422, 404, 403...  (0 = sem resposta do PHP)
 *       e.code;                       // 'VALIDATION_ERROR', 'ROUTE_NOT_ALLOWED'...
 *   }
 *
 * CACHE E @wire:
 *   php.getCached(path, query)   GET com cache do LWC (dados que mudam pouco).
 *   phpGet                       adaptador para @wire:
 *        @wire(phpGet, { path: '/orders', query: '$query' }) orders;
 *
 * PRÉ-REQUISITOS (ver docs/QUICKSTART.md): rota liberada em SfKit_Route__mdt e Permission Set SfKit_User.
 */
import sendApex from '@salesforce/apex/SfKitGateway.send';
import getApex from '@salesforce/apex/SfKitGateway.get';

/** Adaptador @wire (GET cacheável). Parâmetros: { path, query }. */
export { getApex as phpGet };

/** Erro padronizado de qualquer chamada ao PHP. */
export class SfKitError extends Error {
    constructor({ status = 0, code = 'ERROR', message = 'Erro inesperado.' } = {}) {
        super(message);
        this.name = 'SfKitError';
        this.status = status;
        this.code = code;
    }

    get isNotFound() {
        return this.status === 404;
    }

    get isValidation() {
        return this.status === 422 || this.code === 'VALIDATION_ERROR';
    }

    get isForbidden() {
        return this.status === 403;
    }
}

/**
 * Converte o erro do Apex (AuraHandledException com JSON na mensagem) em SfKitError.
 * Exportado para uso em testes e em casos avançados.
 */
export function toSfKitError(err) {
    if (err instanceof SfKitError) {
        return err;
    }
    const raw = (err && err.body && err.body.message) || (err && err.message) || '';
    try {
        const p = JSON.parse(raw);
        if (p && typeof p === 'object' && p.code) {
            return new SfKitError(p);
        }
    } catch (e) {
        // mensagem não era JSON do SfKit: cai no erro genérico abaixo
    }
    return new SfKitError({ status: (err && err.status) || 0, code: 'UNEXPECTED', message: raw || 'Erro inesperado.' });
}

/** Remove chaves undefined/null (o Apex ignora nulos, mas evita ruído). */
function cleanQuery(query) {
    if (!query) {
        return null;
    }
    const out = {};
    Object.keys(query).forEach((k) => {
        if (query[k] !== undefined && query[k] !== null) {
            out[k] = query[k];
        }
    });
    return out;
}

async function request(method, path, { query, body } = {}) {
    try {
        const res = await sendApex({
            method,
            path,
            query: cleanQuery(query),
            bodyJson: body === undefined ? null : JSON.stringify(body)
        });
        return res.data;
    } catch (e) {
        throw toSfKitError(e);
    }
}

/** Cliente HTTP do PHP. */
export const php = {
    /** GET sem cache. */
    get: (path, query) => request('GET', path, { query }),

    /** GET com cache do LWC (use refreshApex se precisar invalidar). */
    getCached: async (path, query) => {
        try {
            const res = await getApex({ path, query: cleanQuery(query) });
            return res.data;
        } catch (e) {
            throw toSfKitError(e);
        }
    },

    post: (path, body, query) => request('POST', path, { body, query }),
    put: (path, body, query) => request('PUT', path, { body, query }),
    patch: (path, body, query) => request('PATCH', path, { body, query }),
    delete: (path, query) => request('DELETE', path, { query })
};
