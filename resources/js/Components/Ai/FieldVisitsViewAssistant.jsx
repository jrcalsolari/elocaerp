import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = {
    'field.dispatch.calendar': ['Quais visitas estão sem técnico esta semana?', 'Quantas visitas cada situação tem neste mês?', 'Há visitas atrasadas?'],
    'field.dispatch.timeline': ['Quem está com a agenda mais cheia hoje?', 'Quais visitas de hoje estão impedidas?', 'Visitas com SLA de chegada vencendo hoje'],
    'field.dispatch.map': ['Quais visitas de hoje ainda não começaram?', 'Visitas em deslocamento agora', 'Há visitas sem técnico responsável?'],
    'field.control-panel.index': ['Resuma a operação de campo de hoje', 'Quais visitas estão atrasadas?', 'Quantas visitas foram concluídas esta semana?'],
    'field.routes.history': ['Quais visitas o técnico concluiu ontem?', 'Visitas concluídas nesta semana por situação'],
};

/**
 * Copiloto das visões de campo (agenda, linha do tempo, mapa, painel): mesmo agente da listagem de visitas,
 * só consulta; a visão é recarregada quando uma resposta pede.
 */
export default function FieldVisitsViewAssistant({ route, reloadOnly = [] }) {
    return (
        <SpecListAssistant
            route={route}
            entityType="field_visit"
            title="Assistente de campo"
            subtitle="Visitas, técnicos, atrasos e SLA desta visão"
            suggestions={SUGGESTIONS[route] ?? SUGGESTIONS['field.dispatch.calendar']}
            emptyHint="Pergunte sobre visitas, técnicos, atrasos ou SLA; eu consulto os dados reais da operação."
            onReloadList={() => router.reload({ only: reloadOnly, preserveScroll: true })}
        />
    );
}
