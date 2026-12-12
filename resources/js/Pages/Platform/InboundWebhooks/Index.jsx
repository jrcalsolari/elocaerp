import InboundWebhooksWorkspace from '@/Components/Integrations/Inbound/InboundWebhooksWorkspace';
import ListPageHeader from '@/Components/ListPageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import AppShell from '@/Layouts/AppShell';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Plataforma › Webhooks de entrada: URLs seguras (HMAC) que recebem eventos de outros sistemas e criam ou
 * atualizam registros do ERP por de/para e ações condicionais.
 */
export default function Index({ webhooks, catalog, deliveries = null, delivery = null }) {
    const [showCreate, setShowCreate] = useState(false);

    return (
        <AppShell
            header={
                <ListPageHeader
                    showSearch={false}
                    leading={
                        <p className="text-sm text-gray-600 dark:text-gray-400">
                            Receba eventos de outros sistemas e transforme em clientes, vendas, títulos e mais.
                        </p>
                    }
                    actions={
                        <PrimaryButton type="button" icon="plus" onClick={() => setShowCreate(true)}>
                            Novo webhook
                        </PrimaryButton>
                    }
                />
            }
        >
            <Head title="Webhooks de entrada" />
            <InboundWebhooksWorkspace
                webhooks={webhooks}
                catalog={catalog}
                deliveries={deliveries}
                delivery={delivery}
                showCreate={showCreate}
                onShowCreateChange={setShowCreate}
            />
        </AppShell>
    );
}
