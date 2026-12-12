import { TOUR, tourTarget } from '@/tours/selectors';

function step(selector, title, description, { side = 'bottom', align = 'start' } = {}) {
    return {
        element: tourTarget(selector),
        popover: { title, description, side, align },
    };
}

function doneStep(description = 'Use o botão de tour à direita sempre que quiser rever esta tela.') {
    return {
        popover: {
            title: 'Pronto!',
            description,
            side: 'bottom',
            align: 'center',
        },
    };
}

export function listTour({ intro, entityPlural = 'registros', extras = [] }) {
    const steps = [];

    const toolbarDescription = intro
        ?? `Consulte, filtre e gerencie ${entityPlural} nesta listagem.`;

    steps.push(
        step(
            TOUR.listToolbar,
            'Esta tela',
            `${toolbarDescription} A barra destacada concentra busca, filtros, colunas, exportação e o botão de novo registro.`,
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.tableHead,
            'Listagem',
            'Registros em tabela: ordene pelas colunas, abra o detalhe clicando na linha e use os ícones de ação quando disponíveis.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.rowActions,
            'Ações da linha',
            'Edite, exclua ou execute operações específicas de cada registro.',
            { side: 'left', align: 'center' },
        ),
        step(
            TOUR.pagination,
            'Paginação',
            'Navegue entre páginas e ajuste quantos itens ver por vez.',
            { side: 'top', align: 'start' },
        ),
    );

    extras.forEach((extra) => steps.push(extra));
    steps.push(doneStep());

    return steps;
}

export function formModalTour({ intro, entity = 'registro', extras = [] }) {
    const steps = [];

    steps.push(
        step(
            TOUR.modalTitle,
            'Formulário',
            intro ?? `Cadastre ou altere o ${entity}. O cabeçalho identifica o contexto e permite fechar o overlay.`,
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.modalTabs,
            'Abas do cadastro',
            'Organizam dados, contatos, endereços e informações complementares.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.modalActions,
            'Salvar ou cancelar',
            'Salvar persiste as alterações. Cancelar descarta e fecha o overlay.',
            { side: 'top', align: 'end' },
        ),
    );

    extras.forEach((extra) => steps.push(extra));
    steps.push(doneStep('Depois de salvar, o registro aparece na listagem.'));

    return steps;
}

export function showModalTour({ intro, entity = 'registro', extras = [] }) {
    const steps = [];

    steps.push(
        step(
            TOUR.modalTitle,
            'Detalhe',
            intro ?? `Visualize o ${entity} completo, histórico e ações disponíveis.`,
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.modalTabs,
            'Abas relacionadas',
            'Histórico, anexos, registros vinculados e outras informações do contexto.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.modalActions,
            'Ações',
            'Editar, imprimir, cancelar ou executar fluxos específicos deste módulo.',
            { side: 'top', align: 'end' },
        ),
    );

    extras.forEach((extra) => steps.push(extra));
    steps.push(doneStep('Feche o detalhe para voltar à lista ou abra outro registro.'));

    return steps;
}

export function lookupTour({ entity = 'item' }) {
    return listTour({
        intro: `Catálogo auxiliar de ${entity}s usado em cadastros e documentos do sistema.`,
        entityPlural: `${entity}s`,
    });
}

export function confirmTour() {
    return [
        step(
            TOUR.confirm,
            'Confirmação',
            'Ações sensíveis pedem confirmação. Leia a mensagem antes de confirmar ou cancelar.',
            { side: 'bottom', align: 'center' },
        ),
    ];
}

export function cockpitTour() {
    return [
        step(
            TOUR.commandPalette,
            'Busca rápida',
            'Pressione Ctrl+K (ou ⌘K) para abrir telas, clientes e produtos sem sair do cockpit.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            TOUR.tabs,
            'Abas de workspace',
            'Cada módulo abre numa aba. O cockpit permanece aberto e não fecha.',
            { side: 'bottom', align: 'start' },
        ),
        {
            popover: {
                title: 'Overlay na lista',
                description: 'Criar, editar e ver um registro abre overlay sobre a listagem — a URL da lista não muda.',
                side: 'bottom',
                align: 'center',
            },
        },
        step(
            TOUR.cockpitWidgets,
            'Chips e indicadores',
            'Cards e chips filtram ou abrem o detalhe. Clique para ver o que está vencido, em aberto ou em risco.',
            { side: 'bottom', align: 'start' },
        ),
    ];
}

export function screenOnlyTour({ intro, anchors = [] }) {
    const steps = intro
        ? [step(TOUR.screen, 'Esta tela', intro, { side: 'bottom', align: 'start' })]
        : [];

    anchors.forEach(({ selector, title, description, side, align }) => {
        steps.push(step(selector, title, description, { side, align }));
    });

    steps.push(doneStep());

    return steps;
}
