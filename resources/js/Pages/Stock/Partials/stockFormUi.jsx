import Icon from '@/Components/Icon';

export function formatQuantity(value) {
    if (value == null || value === '') {
        return null;
    }

    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        return null;
    }

    return amount.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
}

export function findBalance(balances, productId, warehouseId) {
    if (!productId || !warehouseId) {
        return null;
    }

    return (balances ?? []).find((row) => {
        const rowProductId = row.product_id ?? row.product?.id ?? null;
        const rowWarehouseId = row.warehouse_id ?? row.warehouse?.id ?? null;

        return String(rowProductId ?? '') === String(productId)
            && String(rowWarehouseId ?? '') === String(warehouseId);
    }) ?? null;
}

export function balanceSnapshot(row) {
    if (!row) {
        return null;
    }

    const quantity = Number(row.quantity ?? 0);
    const reserved = Number(row.reserved_quantity ?? 0);
    const available = row.available != null
        ? Number(row.available)
        : quantity - reserved;

    return { quantity, reserved, available };
}

export function optionName(options, id) {
    const item = (options ?? []).find((option) => String(option.id) === String(id));

    if (!item) {
        return null;
    }

    return item.sku ? `${item.name} (${item.sku})` : item.name;
}

export function MovementChoice({ value, onChange, options }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            {options.map((option) => {
                const selected = value === option.id;

                return (
                    <button
                        key={option.id}
                        type="button"
                        onClick={() => onChange(option.id)}
                        aria-pressed={selected}
                        className={`flex items-start gap-3 rounded-xl border px-4 py-3 text-left transition ${
                            selected
                                ? option.activeClass
                                : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-gray-600'
                        }`}
                    >
                        <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full ${option.iconClass}`}>
                            <Icon name={option.icon} />
                        </span>
                        <span>
                            <span className="block text-sm font-semibold text-gray-900 dark:text-gray-100">{option.label}</span>
                            <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{option.hint}</span>
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

export function BalanceCards({ items }) {
    return (
        <div className={`grid gap-3 ${items.length > 1 ? 'sm:grid-cols-2' : ''}`}>
            {items.map((item) => (
                <article
                    key={item.label}
                    className={`rounded-xl border px-4 py-3 ${item.className}`}
                >
                    <p className="text-xs font-medium uppercase tracking-wide opacity-70">{item.label}</p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">{formatQuantity(item.value) ?? '—'}</p>
                    {item.detail ? <p className="mt-1 text-xs opacity-80">{item.detail}</p> : null}
                </article>
            ))}
        </div>
    );
}
