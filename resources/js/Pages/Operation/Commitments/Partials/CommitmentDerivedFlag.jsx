// QA2-COM-023: a reserva continua "Ativo" no banco, mas não ocupa mais a disponibilidade — a listagem avisa por quê.
export default function CommitmentDerivedFlag({ row }) {
    const flag = row.released_by_origin
        ? { label: 'Locação encerrada', title: 'O contrato de origem foi concluído ou cancelado: esta reserva não ocupa mais a disponibilidade.' }
        : row.expired_without_shipment
            ? { label: 'Vencida sem envio', title: 'O período da locação terminou e nada foi enviado: a reserva não segura mais os itens. Reprograme ou cancele a locação.' }
            : null;

    if (!flag) {
        return null;
    }

    return (
        <span
            className="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
            title={flag.title}
        >
            {flag.label}
        </span>
    );
}
