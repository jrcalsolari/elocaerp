import { tourTarget } from '@/tours/selectors';

const itemsGridStep = {
    element: tourTarget('[data-tour-section="itens"]'),
    popover: {
        title: 'Itens do documento',
        description: 'Adicione produtos e serviços. Quantidade × preço atualiza o total automaticamente.',
        side: 'top',
        align: 'start',
    },
};

const shipmentItemsStep = {
    element: tourTarget('[data-tour-section="itens"]'),
    popover: {
        title: 'Itens do envio',
        description: 'Selecione produtos, quantidades e — quando seriado — o bem específico a expedir.',
        side: 'top',
        align: 'start',
    },
};

const rentalPeriodStep = {
    element: tourTarget('[data-tour-section="datas"]'),
    popover: {
        title: 'Período da locação',
        description: 'Emissão, início e fim definem vigência contratual, disponibilidade e faturamento.',
        side: 'bottom',
        align: 'start',
    },
};

const rentalBillingStep = {
    element: tourTarget('[data-tour-section="financeiro"]'),
    popover: {
        title: 'Faturamento recorrente',
        description: 'Vencimentos, periodicidade e forma de pagamento das faturas de locação.',
        side: 'bottom',
        align: 'start',
    },
};

const rentalDeliveryStep = {
    element: tourTarget('[data-tour-section="entrega"]'),
    popover: {
        title: 'Entrega e retirada',
        description: 'Agende entrega ao cliente e retirada no fim do contrato, com endereço completo.',
        side: 'bottom',
        align: 'start',
    },
};

const commercialListIntro = {
    element: tourTarget('[data-tour="tour-filters"]'),
    popover: {
        title: 'Filtros e status',
        description: 'Filtre por situação, período ou parceiro. Chips de status destacam pendências operacionais.',
        side: 'bottom',
        align: 'start',
    },
};

/** Passos extras em modais create/edit/show — mesclados ao tour dinâmico de campos obrigatórios. */
export const FORM_EXTRAS = {
    'commercial.quotations.index': [itemsGridStep],
    'commercial.rentals.index': [itemsGridStep, rentalPeriodStep, rentalBillingStep, rentalDeliveryStep],
    'operation.sales.index': [itemsGridStep],
    'operation.purchases.index': [itemsGridStep],
    'operation.purchase-quotes.index': [itemsGridStep],
    'operation.service-orders.index': [itemsGridStep],
    'operation.returns.index': [itemsGridStep],
    'operation.shipments.index': [shipmentItemsStep],
    'operation.rental-returns.index': [shipmentItemsStep],
};

/** Passos extras na listagem (além do template padrão). */
export const LIST_EXTRAS = {
    'commercial.quotations.index': [commercialListIntro],
    'commercial.rentals.index': [commercialListIntro],
    'operation.sales.index': [commercialListIntro],
    'operation.purchases.index': [commercialListIntro],
    'operation.purchase-quotes.index': [commercialListIntro],
    'operation.service-orders.index': [commercialListIntro],
    'operation.shipments.index': [commercialListIntro],
    'operation.rental-returns.index': [commercialListIntro],
    'operation.inspections.index': [commercialListIntro],
    'operation.commitments.index': [commercialListIntro],
    'operation.tickets.index': [commercialListIntro],
    'operation.returns.index': [commercialListIntro],
};

/** Passos extras no modal de detalhe (show). */
export const SHOW_EXTRAS = {
    'commercial.quotations.index': [
        {
            element: tourTarget('[data-tour="tour-modal-tabs"]'),
            popover: {
                title: 'Abas do documento',
                description: 'Itens, histórico, proposta, conversão e ações comerciais ficam organizados nas abas.',
                side: 'bottom',
                align: 'start',
            },
        },
    ],
    'commercial.rentals.index': [
        {
            element: tourTarget('[data-tour="tour-modal-tabs"]'),
            popover: {
                title: 'Abas da locação',
                description: 'Itens, envios, retornos, faturamento e histórico do contrato.',
                side: 'bottom',
                align: 'start',
            },
        },
    ],
    'operation.tickets.index': [
        {
            element: tourTarget('[data-tour="tour-modal-tabs"]'),
            popover: {
                title: 'Timeline do chamado',
                description: 'Comentários, anexos, SLA e histórico de atendimento nas abas do detalhe.',
                side: 'bottom',
                align: 'start',
            },
        },
    ],
};
