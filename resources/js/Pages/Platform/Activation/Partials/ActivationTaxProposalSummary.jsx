export default function ActivationTaxProposalSummary({ proposal }) {
    const payload = proposal?.payload ?? {};

    if (proposal?.kind === 'tax_group_create') {
        return (
            <p className="mt-1 text-xs text-gray-600 dark:text-gray-300">
                Novo grupo: <span className="font-medium">{payload.name ?? '—'}</span>
            </p>
        );
    }

    if (proposal?.kind === 'tax_group_rules') {
        const icms = payload.icms;

        return (
            <p className="mt-1 text-xs text-gray-600 dark:text-gray-300">
                Grupo {payload.tax_group_name ?? payload.tax_group_id ?? '—'}
                {icms?.cst != null && (
                    <>
                        {' '}
                        · ICMS CST {icms.cst}
                        {icms.rate_percent != null ? ` · ${icms.rate_percent}%` : ''}
                    </>
                )}
            </p>
        );
    }

    if (proposal?.kind === 'product_tax_group') {
        return (
            <p className="mt-1 text-xs text-gray-600 dark:text-gray-300">
                {payload.product_name ?? payload.product_id} → {payload.tax_group_name ?? 'grupo tributário'}
            </p>
        );
    }

    if (proposal?.kind === 'fiscal_finding') {
        return (
            <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">
                {payload.message ?? payload.title ?? 'Achado informativo'}
            </p>
        );
    }

    return null;
}