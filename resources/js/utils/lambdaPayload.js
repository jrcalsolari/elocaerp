/** Margem abaixo do limite de 6 MB da resposta e do pedido síncrono do Lambda. */
export const LAMBDA_PAYLOAD_LIMIT = 5 * 1024 * 1024;

export function exceedsLambdaPayload(bytes) {
    return Number(bytes) > LAMBDA_PAYLOAD_LIMIT;
}
