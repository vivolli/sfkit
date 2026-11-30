import { LightningElement } from 'lwc';
import { php } from 'c/sfkitApi';

const COLUMNS = [
    { label: 'Número', fieldName: 'number' },
    { label: 'Cliente', fieldName: 'customer' },
    { label: 'Total', fieldName: 'total', type: 'currency' },
    { label: 'Status', fieldName: 'status' }
];

/**
 * EXEMPLO de ponta a ponta: lista e cria pedidos que vivem no PHP.
 * Requer as rotas GET/POST /orders liberadas em SfKit_Route__mdt (já vêm de exemplo) e o
 * servidor PHP de php/examples/public/index.php rodando atrás da Named Credential SfKit_PHP.
 */
export default class SfkitOrders extends LightningElement {
    columns = COLUMNS;
    orders = [];
    error;
    loading = false;

    connectedCallback() {
        this.load();
    }

    async load() {
        this.loading = true;
        this.error = undefined;
        try {
            this.orders = await php.get('/orders', { status: 'open' });
        } catch (e) {
            this.error = e; // SfKitError -> exibido pelo <c-sfkit-error-panel>
        } finally {
            this.loading = false;
        }
    }

    async handleCreate() {
        this.loading = true;
        this.error = undefined;
        try {
            await php.post('/orders', { customer: 'Cliente Demo', total: 199.9 });
            await this.load();
        } catch (e) {
            this.error = e;
            this.loading = false;
        }
    }
}
