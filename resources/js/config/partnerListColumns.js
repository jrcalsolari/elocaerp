import { formatPhone } from '@/utils/formErrors';

const dash = (value) => (value != null && String(value).trim() !== '' ? value : '—');

const accountTypeLabels = {
    checking: 'Corrente',
    savings: 'Poupança',
};

/**
 * Colunas opcionais de endereço principal, contato principal e conta bancária principal.
 * Usadas nas listagens de parceiros (geral e por papel).
 */
export function partnerPrimaryRelationColumns() {
    return [
        { key: 'endereco_type', label: 'Endereço — tipo', defaultVisible: false, render: (row) => dash(row.endereco?.type) },
        { key: 'endereco_zip_code', label: 'Endereço — CEP', defaultVisible: false, render: (row) => dash(row.endereco?.zip_code) },
        { key: 'endereco_street', label: 'Endereço — logradouro', defaultVisible: false, render: (row) => dash(row.endereco?.street) },
        { key: 'endereco_number', label: 'Endereço — número', defaultVisible: false, render: (row) => dash(row.endereco?.number) },
        { key: 'endereco_complement', label: 'Endereço — complemento', defaultVisible: false, render: (row) => dash(row.endereco?.complement) },
        { key: 'endereco_neighborhood', label: 'Endereço — bairro', defaultVisible: false, render: (row) => dash(row.endereco?.neighborhood) },
        { key: 'endereco_city', label: 'Endereço — cidade', defaultVisible: false, render: (row) => dash(row.endereco?.city) },
        { key: 'endereco_state', label: 'Endereço — UF', defaultVisible: false, render: (row) => dash(row.endereco?.state) },
        { key: 'endereco_country', label: 'Endereço — país', defaultVisible: false, render: (row) => dash(row.endereco?.country) },
        { key: 'contato_name', label: 'Contato — nome', defaultVisible: false, render: (row) => dash(row.contato?.name) },
        { key: 'contato_role', label: 'Contato — função', defaultVisible: false, render: (row) => dash(row.contato?.role) },
        { key: 'contato_email', label: 'Contato — e-mail', defaultVisible: false, render: (row) => dash(row.contato?.email) },
        {
            key: 'contato_phone',
            label: 'Contato — telefone',
            defaultVisible: false,
            render: (row) => (row.contato?.phone ? formatPhone(row.contato.phone) : '—'),
        },
        {
            key: 'contato_whatsapp',
            label: 'Contato — WhatsApp',
            defaultVisible: false,
            render: (row) => (row.contato?.whatsapp ? formatPhone(row.contato.whatsapp) : '—'),
        },
        { key: 'conta_corrente_bank_code', label: 'Conta — código banco', defaultVisible: false, render: (row) => dash(row.contaCorrente?.bank_code) },
        { key: 'conta_corrente_bank_name', label: 'Conta — banco', defaultVisible: false, render: (row) => dash(row.contaCorrente?.bank_name) },
        { key: 'conta_corrente_agency', label: 'Conta — agência', defaultVisible: false, render: (row) => dash(row.contaCorrente?.agency) },
        { key: 'conta_corrente_account_number', label: 'Conta — número', defaultVisible: false, render: (row) => dash(row.contaCorrente?.account_number) },
        {
            key: 'conta_corrente_account_type',
            label: 'Conta — tipo',
            defaultVisible: false,
            render: (row) => accountTypeLabels[row.contaCorrente?.account_type] ?? dash(row.contaCorrente?.account_type),
        },
        { key: 'conta_corrente_pix_key', label: 'Conta — PIX', defaultVisible: false, render: (row) => dash(row.contaCorrente?.pix_key) },
    ];
}
