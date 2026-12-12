import ActionMenu from '@/Components/ActionMenu';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

/**
 * Ação de uma tela de detalhe.
 *
 * @typedef {object} ShowAction
 * @property {string} key
 * @property {string} label
 * @property {string} [icon]
 * @property {Function} [onClick]
 * @property {string} [route] Abre outra tela como aba do workspace (só no menu).
 * @property {'primary'|'secondary'|'danger'} [variant] Padrão: secondary.
 * @property {boolean} [pin] Fica sempre visível como botão.
 * @property {boolean} [menu] Vai sempre para o menu "Mais ações".
 * @property {string} [section] Seção no menu (ex.: "Mudar situação", "Documentos").
 * @property {boolean} [disabled]
 * @property {string} [hint]
 * @property {string} [tour] Valor de data-tour do botão visível.
 * @property {import('react').ReactNode} [element] Componente pronto (ex.: botão de IA): sempre visível, antes dos demais.
 */

/**
 * Separa as ações em botões visíveis e menu, seguindo a mesma regra das listagens:
 * uma ação principal, no máximo `maxSecondary` secundárias e o restante em "Mais ações".
 * Ações destrutivas sempre vão para o fim do menu.
 *
 * @param {ShowAction[]} actions
 * @param {number} maxSecondary
 */
export function splitShowActions(actions, maxSecondary = 2) {
    const list = (actions ?? []).filter(Boolean);
    const primary = list.find((action) => action.variant === 'primary' && !action.menu && !action.element) ?? null;
    const elements = list.filter((action) => action.element);
    const visible = [];
    const menu = [];

    list.forEach((action) => {
        if (action === primary || action.element) {
            return;
        }

        const isDanger = action.variant === 'danger';
        const canShow = !action.menu && !action.route && (action.pin || (!isDanger && visible.length < maxSecondary));

        if (canShow) {
            visible.push(action);

            return;
        }

        menu.push({ ...action, danger: isDanger || action.danger });
    });

    return { primary, elements, visible, menu };
}

export default function ShowActionBar({ actions = [], maxSecondary = 2 }) {
    const { primary, elements, visible, menu } = splitShowActions(actions, maxSecondary);

    if (!primary && elements.length === 0 && visible.length === 0 && menu.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            {primary && (
                <PrimaryButton
                    type="button"
                    icon={primary.icon}
                    onClick={primary.onClick}
                    disabled={primary.disabled}
                    title={primary.disabled ? primary.hint : undefined}
                    data-tour={primary.tour}
                >
                    {primary.label}
                </PrimaryButton>
            )}
            {elements.map((action) => (
                <span key={action.key} className="contents">{action.element}</span>
            ))}
            {visible.map((action) => (
                <SecondaryButton
                    key={action.key}
                    type="button"
                    icon={action.icon}
                    onClick={action.onClick}
                    disabled={action.disabled}
                    title={action.disabled ? action.hint : undefined}
                    className={`rounded-lg ${action.variant === 'danger' ? '!text-red-600 dark:!text-red-400' : ''}`}
                    data-tour={action.tour}
                >
                    {action.label}
                </SecondaryButton>
            ))}
            {menu.length > 0 && <ActionMenu items={menu} triggerClassName="rounded-lg" />}
        </div>
    );
}
