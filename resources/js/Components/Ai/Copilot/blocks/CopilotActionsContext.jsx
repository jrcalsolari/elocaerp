import { createContext, useContext } from 'react';

/**
 * Ações que os blocos de resultado podem disparar no copiloto (ex.: "Preparar correção").
 * Fora do painel do copiloto não há provedor e os botões simplesmente não aparecem.
 */
export const CopilotActionsContext = createContext(null);

export function useCopilotActions() {
    return useContext(CopilotActionsContext);
}
