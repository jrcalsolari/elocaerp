import StatusBadge from '@/Components/StatusBadge';
import { Head } from '@inertiajs/react';

export default function CustomerDashboard({ orders }) {
    return (
        <div className="mx-auto max-w-2xl p-6">
            <Head title="Minhas ordens de serviço" />
            <h1 className="text-xl font-semibold mb-4">Suas ordens de serviço</h1>
            <ul className="space-y-4">
                {orders.map((order) => (
                    <li key={order.id} className="rounded border p-4">
                        <p className="font-medium">O.S. {order.number}</p>
                        <StatusBadge entityType="service_order" value={order.status} />
                        <ul className="mt-2 space-y-1 text-sm">
                            {(order.field_visits ?? []).map((v) => (
                                <li key={v.id}>Visita {v.sequence}: <StatusBadge entityType="field_visit" value={v.status} /></li>
                            ))}
                        </ul>
                    </li>
                ))}
            </ul>
        </div>
    );
}
