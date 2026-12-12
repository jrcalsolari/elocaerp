import { getTopmostOverlayRoot, TOUR, tourTarget } from '@/tours/selectors';
import { resolveFieldHelp } from '@/tours/fieldHelp/index';
import { activateTabForGroup } from '@/tours/tabSwitch';

function isElementVisible(element) {
    if (!element) {
        return false;
    }

    const style = window.getComputedStyle(element);
    if (style.display === 'none' || style.visibility === 'hidden') {
        return false;
    }

    const rect = element.getBoundingClientRect();
    return rect.width > 0 && rect.height > 0;
}

function expandSectionForGroup(groupId) {
    const overlay = getTopmostOverlayRoot();
    const scope = overlay ?? document;
    const section = scope.querySelector(`[data-tour-section="${groupId}"]`);

    if (!section) {
        return;
    }

    const content = section.querySelector(':scope > div.border-t');
    if (content && !content.classList.contains('hidden')) {
        return;
    }

    const toggle = section.querySelector(':scope > button');
    toggle?.click();
}

function beforeGroupHighlight(groupId) {
    activateTabForGroup(groupId);
    expandSectionForGroup(groupId);
}

function tourTargetGroup(groupId) {
    return () => {
        const tabId = resolveTabIdForGroup(groupId);
        const overlay = getTopmostOverlayRoot();
        const scope = overlay ?? document;
        const tab = scope.querySelector(`[data-tab-id="${tabId}"]`);
        if (tab && isElementVisible(tab)) {
            return tab;
        }

        const section = scope.querySelector(`[data-tour-section="${groupId}"]`);
        if (section && isElementVisible(section)) {
            return section;
        }

        return null;
    };
}

function step(selector, title, description, { side = 'bottom', align = 'start', onBeforeHighlight = null } = {}) {
    return {
        element: typeof selector === 'function' ? selector : tourTarget(selector),
        popover: { title, description, side, align },
        ...(onBeforeHighlight ? { onBeforeHighlight } : {}),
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

function fieldSelector(fieldKey) {
    return `[data-tour-field="${fieldKey}"]`;
}

function describeField(field, entity) {
    return resolveFieldHelp(entity, field.key)
        ?? field.lockHint
        ?? 'Campo obrigatório para salvar este cadastro.';
}

function groupIntroDescription(groupLabel, fields, entity) {
    const names = fields.map((f) => f.label).join(', ');
    return `Nesta aba, preencha: ${names}. Campos marcados com asterisco (*) são obrigatórios neste tenant.`;
}

function introForOverlay(overlayKind, entityLabel) {
    if (overlayKind === 'edit') {
        return `Estes são os campos obrigatórios configurados para editar ${entityLabel} neste tenant.`;
    }

    if (overlayKind === 'show') {
        return `Campos obrigatórios no cadastro de ${entityLabel} — valores preenchidos neste registro.`;
    }

    return `Estes são os campos obrigatórios configurados para cadastrar ${entityLabel} neste tenant.`;
}

function groupFieldsByTab(fields) {
    const groups = new Map();

    fields.forEach((field) => {
        const groupId = field.group ?? 'dados';
        if (!groups.has(groupId)) {
            groups.set(groupId, {
                groupId,
                groupLabel: field.groupLabel ?? groupId,
                fields: [],
            });
        }

        groups.get(groupId).fields.push(field);
    });

    return Array.from(groups.values());
}

export function buildRequiredFieldsTour({
    overlayKind = 'create',
    requiredFieldMeta = [],
    requiredFieldEntity = null,
    entityLabel = 'registro',
}) {
    if (!requiredFieldMeta?.length || !requiredFieldEntity) {
        return [];
    }

    const steps = [];

    steps.push(
        step(
            TOUR.modalTitle,
            overlayKind === 'show' ? 'Detalhe' : 'Campos obrigatórios',
            introForOverlay(overlayKind, entityLabel),
            { side: 'bottom', align: 'start' },
        ),
    );

    const grouped = groupFieldsByTab(requiredFieldMeta);

    grouped.forEach(({ groupId, groupLabel, fields }) => {
        const beforeTab = () => beforeGroupHighlight(groupId);

        steps.push(
            step(
                tourTargetGroup(groupId),
                groupLabel,
                groupIntroDescription(groupLabel, fields, requiredFieldEntity),
                { side: 'bottom', align: 'start', onBeforeHighlight: beforeTab },
            ),
        );

        fields.forEach((field) => {
            steps.push(
                step(
                    fieldSelector(field.key),
                    field.label,
                    describeField(field, requiredFieldEntity),
                    {
                        side: 'bottom',
                        align: 'start',
                        onBeforeHighlight: beforeTab,
                    },
                ),
            );
        });
    });

    if (overlayKind !== 'show') {
        steps.push(
            step(
                TOUR.modalActions,
                'Salvar ou cancelar',
                'Salvar valida os campos obrigatórios e persiste o registro. Cancelar descarta alterações e fecha o overlay.',
                { side: 'top', align: 'end' },
            ),
        );
    } else {
        steps.push(
            step(
                TOUR.modalTabs,
                'Abas relacionadas',
                'Histórico, comentários, registros vinculados e outras informações do contexto.',
                { side: 'bottom', align: 'start' },
            ),
        );

        steps.push(
            step(
                TOUR.modalActions,
                'Ações',
                'Editar, imprimir ou executar fluxos específicos deste módulo.',
                { side: 'top', align: 'end' },
            ),
        );
    }

    steps.push(
        doneStep(
            overlayKind === 'show'
                ? 'Feche o detalhe para voltar à lista ou abra outro registro.'
                : 'Depois de salvar, o registro aparece na listagem.',
        ),
    );

    return steps;
}
