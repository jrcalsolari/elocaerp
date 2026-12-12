import ListSummaryChips from '@/Components/ListSummaryChips';

const cards = [
    { key: 'available', label: 'Livres', tone: 'green' },
    { key: 'partial', label: 'Com compromisso', tone: 'amber' },
    { key: 'unavailable', label: 'Indisponíveis', tone: 'red' },
    { key: 'at_risk', label: 'Em risco', tone: 'rose' },
    { key: 'untracked', label: 'Sem controle', tone: 'gray' },
];

export default function AvailabilitySummaryCards({ summary = {} }) {
    const items = cards.map((card) => ({
        key: card.key,
        label: card.label,
        tone: card.tone,
        value: summary[card.key] ?? 0,
    }));

    return <ListSummaryChips items={items} />;
}
