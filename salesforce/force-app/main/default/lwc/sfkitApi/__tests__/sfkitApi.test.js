import { php, SfKitError, toSfKitError } from 'c/sfkitApi';
import sendApex from '@salesforce/apex/SfKitGateway.send';

jest.mock('@salesforce/apex/SfKitGateway.send', () => ({ default: jest.fn() }), { virtual: true });
jest.mock('@salesforce/apex/SfKitGateway.get', () => ({ default: jest.fn() }), { virtual: true });

const apexError = (payload) => ({ body: { message: JSON.stringify(payload) } });

describe('c/sfkitApi', () => {
    beforeEach(() => sendApex.mockReset());

    it('get envia GET e devolve só o campo data', async () => {
        sendApex.mockResolvedValue({ status: 200, data: [{ id: 1 }] });
        const out = await php.get('/orders', { status: 'open', skip: undefined });
        expect(out).toEqual([{ id: 1 }]);
        expect(sendApex).toHaveBeenCalledWith({ method: 'GET', path: '/orders', query: { status: 'open' }, bodyJson: null });
    });

    it('post serializa o corpo em JSON', async () => {
        sendApex.mockResolvedValue({ status: 201, data: { id: 'x' } });
        await php.post('/orders', { total: 10 });
        expect(sendApex.mock.calls[0][0]).toMatchObject({ method: 'POST', bodyJson: '{"total":10}' });
    });

    it('converte erro do Apex em SfKitError', async () => {
        sendApex.mockRejectedValue(apexError({ status: 422, code: 'VALIDATION_ERROR', message: 'faltou accountId' }));
        await expect(php.post('/orders', {})).rejects.toMatchObject({
            name: 'SfKitError',
            status: 422,
            code: 'VALIDATION_ERROR',
            message: 'faltou accountId',
            isValidation: true
        });
    });

    it('erro desconhecido vira SfKitError genérico', () => {
        const e = toSfKitError({ body: { message: 'Script-thrown exception' } });
        expect(e).toBeInstanceOf(SfKitError);
        expect(e.code).toBe('UNEXPECTED');
        expect(e.message).toBe('Script-thrown exception');
    });
});
