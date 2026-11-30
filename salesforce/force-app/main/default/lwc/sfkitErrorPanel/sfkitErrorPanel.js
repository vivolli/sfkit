import { LightningElement, api } from 'lwc';

/**
 * Mostra um erro de chamada ao PHP (SfKitError) ou qualquer Error/string.
 *
 *   <c-sfkit-error-panel error={error}></c-sfkit-error-panel>
 *
 * Não renderiza nada quando `error` é vazio — pode deixar sempre no template.
 */
export default class SfkitErrorPanel extends LightningElement {
    /** Erro a exibir (SfKitError, Error, string ou undefined). */
    @api error;

    get hasError() {
        return !!this.error;
    }

    get message() {
        if (!this.error) {
            return '';
        }
        return typeof this.error === 'string' ? this.error : this.error.message || 'Erro inesperado.';
    }

    /** "HTTP 422 · VALIDATION_ERROR" quando disponível. */
    get details() {
        const e = this.error;
        if (!e || typeof e === 'string' || !e.code) {
            return '';
        }
        return e.status ? `HTTP ${e.status} · ${e.code}` : e.code;
    }
}
