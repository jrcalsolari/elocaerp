import CommentsPanel from '@/Components/CommentsPanel';
import { useConfirm } from '@/Components/ConfirmDialog';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import SecondaryButton from '@/Components/SecondaryButton';
import {
    RecordShowHero,
    ShowDetailField,
    ShowEmpty,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowTable,
    ShowTimeline,
    themeFromStatus,
} from '@/Components/RecordShow';
import {
    partnerRoleLabels,
    partnerTypeLabels,
    statusBadge,
} from '@/config/constants';
import { partnerPrimaryNameLabel } from '@/config/partnerRoleFields';
import { DEFAULT_WHATSAPP_COUNTRY_CODE } from '@/config/whatsappCountries';
import { formatDate } from '@/utils/datetime';
import { formatPhone } from '@/utils/formErrors';
import { formatMoney } from '@/utils/money';
import { buildWhatsAppUrl, hasWhatsAppNumber } from '@/utils/whatsapp';
import PartnerAddressFieldLocations from '@/Components/Field/PartnerAddressFieldLocations';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

function WhatsAppValue({ partner }) {
    const phone = partner.whatsapp || partner.phone;
    const countryCode = partner.whatsapp_country_code || DEFAULT_WHATSAPP_COUNTRY_CODE;

    if (!phone) {
        return null;
    }

    const href = hasWhatsAppNumber(countryCode, phone) ? buildWhatsAppUrl(countryCode, phone) : null;

    if (!href) {
        return formatPhone(partner.whatsapp || phone);
    }

    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            title="Abrir conversa no WhatsApp"
            className="text-green-600 hover:underline dark:text-green-400"
        >
            {formatPhone(partner.whatsapp || phone)}
        </a>
    );
}

export function PartnerShowPanel({
    partner,
    duplicates = [],
    activities = [],
    focusDuplicates = false,
    onEdit,
    onOpenPartner,
    canManageFieldLocations = false,
}) {
    const [activeTab, setActiveTab] = useState(focusDuplicates ? 'duplicados' : 'dados');
    const confirm = useConfirm();
    const badge = statusBadge(partner.status);
    const roles = Object.entries(partnerRoleLabels)
        .filter(([key]) => partner[key])
        .map(([, label]) => label);

    useEffect(() => {
        if (focusDuplicates) {
            setActiveTab('duplicados');
        }
    }, [focusDuplicates]);

    const tabs = [
        { id: 'dados', label: 'Dados', icon: 'id-card' },
        { id: 'contatos', label: 'Contatos', icon: 'address-book' },
        { id: 'enderecos', label: 'Endereços', icon: 'location-dot' },
        { id: 'bancos', label: 'Contas bancárias', icon: 'building-columns' },
        { id: 'comentarios', label: 'Comentários', icon: 'comment' },
        { id: 'timeline', label: 'Timeline', icon: 'clock' },
        { id: 'duplicados', label: 'Duplicados', icon: 'clone' },
    ];

    const canConvertToClient = Boolean(partner.is_lead && !partner.is_client);

    const convertLeadToClient = async () => {
        const accepted = await confirm({
            title: 'Tornar cliente?',
            message: 'O mesmo cadastro receberá o papel de cliente. Nenhum registro será duplicado.',
            confirmLabel: 'Tornar cliente',
        });

        if (!accepted) {
            return;
        }

        router.post(route('partners.leads.convert-to-client', partner.id), {}, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                reloadModalProps(
                    { _modal: 'show', _record: partner.id },
                    ['modalProps', 'partners'],
                );
            },
        });
    };

    const mergePartner = async (duplicateId) => {
        const accepted = await confirm({
            title: 'Mesclar parceiro duplicado?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Mesclar',
        });

        if (!accepted) {
            return;
        }

        router.post(route('partners.merge', [partner.id, duplicateId]), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                reloadModalProps({ _modal: 'show', _record: partner.id }, ['modalProps']);
            },
        });
    };

    const displayName = partner.legal_name || partner.trade_name || partner.name;
    const contacts = partner.contacts ?? [];
    const addresses = partner.addresses ?? [];
    const bankAccounts = partner.bank_accounts ?? [];
    const tabsWithCounts = tabs.map((tab) => ({
        ...tab,
        badge: {
            contatos: contacts.length || undefined,
            enderecos: addresses.length || undefined,
            bancos: bankAccounts.length || undefined,
            comentarios: partner.comments?.length || undefined,
            duplicados: duplicates.length || undefined,
        }[tab.id],
    }));

    return (
        <>
            <div className="mb-5">
                <RecordShowHero
                    theme={themeFromStatus(partner.status)}
                    eyebrow={partnerTypeLabels[partner.type] ?? 'Parceiro'}
                    eyebrowIcon={partner.type === 'pj' ? 'building' : 'user'}
                    title={displayName}
                    subtitle={partner.trade_name && partner.trade_name !== displayName ? partner.trade_name : null}
                    meta={[partner.document]}
                    chips={roles}
                    badge={(
                        <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ring-black/5 dark:ring-white/10 ${badge.className}`}>
                            {badge.label}
                        </span>
                    )}
                    facts={[
                        { label: 'E-mail', icon: 'envelope', value: partner.email || '—' },
                        { label: 'Telefone', icon: 'phone', value: partner.phone ? formatPhone(partner.phone) : '—' },
                        { label: 'WhatsApp', icon: 'comment-dots', value: (partner.whatsapp || partner.phone) ? <WhatsAppValue partner={partner} /> : '—' },
                        {
                            label: 'Limite de crédito',
                            icon: 'credit-card',
                            value: partner.credit_limit != null ? formatMoney(partner.credit_limit) : '—',
                        },
                    ]}
                    actions={[
                        { key: 'edit', label: 'Editar', icon: 'pen', variant: 'primary', onClick: () => onEdit?.(partner.id) },
                        canConvertToClient && { key: 'convert', label: 'Tornar cliente', icon: 'user-check', onClick: convertLeadToClient },
                        duplicates.length > 0 && {
                            key: 'duplicates',
                            label: `Ver ${duplicates.length} possível(is) duplicado(s)`,
                            icon: 'clone',
                            onClick: () => setActiveTab('duplicados'),
                        },
                    ]}
                />
            </div>

            <ModuleTabsShell tabs={tabsWithCounts} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'dados' && (
                    <ShowLayout
                        aside={(
                            <ShowSection title="Relacionamento" icon="handshake">
                                <ShowFieldGrid columns={1}>
                                    <ShowDetailField
                                        label="Papéis"
                                        icon="tags"
                                        value={roles.length ? (
                                            <span className="flex flex-wrap gap-1">
                                                {roles.map((role) => (
                                                    <span key={role} className="rounded-md bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                                        {role}
                                                    </span>
                                                ))}
                                            </span>
                                        ) : null}
                                    />
                                    <ShowDetailField label="Origem / canal" icon="signs-post" value={partner.partner_origin?.name} tourField="partner_origin_id" />
                                    <ShowDetailField label="Classificação" icon="ranking-star" value={partner.partner_classification?.name} tourField="partner_classification_id" />
                                    <ShowDetailField
                                        label="Limite de crédito"
                                        icon="credit-card"
                                        value={partner.credit_limit != null ? formatMoney(partner.credit_limit) : null}
                                        tourField="credit_limit"
                                    />
                                </ShowFieldGrid>
                            </ShowSection>
                        )}
                    >
                        <ShowSection title="Identificação" icon="id-card">
                            <ShowFieldGrid columns={2}>
                                <ShowDetailField label="Tipo" value={partnerTypeLabels[partner.type] ?? partner.type} tourField="type" />
                                <ShowDetailField label="Documento" value={partner.document} tourField="document" />
                                <ShowDetailField label={partnerPrimaryNameLabel(partner.type)} value={partner.legal_name || partner.name} tourField="legal_name" />
                                {(partner.type === 'pj' || partner.trade_name) && (
                                    <ShowDetailField label="Nome fantasia" value={partner.trade_name} tourField="trade_name" />
                                )}
                                {partner.type === 'pf' && (
                                    <ShowDetailField
                                        label="Data de nascimento"
                                        value={partner.birth_date ? formatDate(partner.birth_date) : null}
                                        tourField="birth_date"
                                    />
                                )}
                            </ShowFieldGrid>
                        </ShowSection>

                        <ShowSection title="Contato" icon="address-book">
                            <ShowFieldGrid columns={3}>
                                <ShowDetailField label="E-mail" icon="envelope" value={partner.email} tourField="email" />
                                <ShowDetailField label="Telefone" icon="phone" value={partner.phone} tourField="phone" />
                                <ShowDetailField label="WhatsApp" icon="comment-dots" value={(partner.whatsapp || partner.phone) ? <WhatsAppValue partner={partner} /> : null} tourField="whatsapp" />
                            </ShowFieldGrid>
                        </ShowSection>
                    </ShowLayout>
                )}

                {activeTab === 'contatos' && (
                    <ShowSection title="Contatos" icon="address-book" count={contacts.length} flush>
                        <ShowTable
                            rows={contacts}
                            empty="Nenhum contato cadastrado."
                            columns={[
                                { key: 'name', label: 'Nome', render: (contact) => <span className="font-medium">{contact.name}</span> },
                                { key: 'role', label: 'Função', render: (contact) => contact.role || '—' },
                                { key: 'email', label: 'E-mail', render: (contact) => contact.email || '—' },
                                { key: 'phone', label: 'Telefone', render: (contact) => contact.phone || contact.whatsapp || '—' },
                            ]}
                        />
                    </ShowSection>
                )}

                {activeTab === 'enderecos' && (
                    addresses.length > 0 ? (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {addresses.map((address) => (
                                <ShowSection key={address.id} title={address.type || 'Endereço'} icon="location-dot">
                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                        {[address.street, address.number, address.complement].filter(Boolean).join(', ')}
                                    </p>
                                    <p className="text-sm text-gray-600 dark:text-gray-300">
                                        {[address.neighborhood, address.city, address.state].filter(Boolean).join(' — ')}
                                    </p>
                                    <PartnerAddressFieldLocations
                                        address={address}
                                        partnerId={partner.id}
                                        canManage={canManageFieldLocations}
                                    />
                                </ShowSection>
                            ))}
                        </div>
                    ) : (
                        <ShowSection>
                            <ShowEmpty icon="location-dot" title="Nenhum endereço cadastrado" />
                        </ShowSection>
                    )
                )}

                {activeTab === 'bancos' && (
                    bankAccounts.length > 0 ? (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {bankAccounts.map((account) => (
                                <ShowSection key={account.id} title={account.bank_name || account.bank_code || 'Conta bancária'} icon="building-columns">
                                    <ShowFieldGrid columns={2}>
                                        <ShowDetailField label="Agência" value={account.agency} />
                                        <ShowDetailField label="Conta" value={account.account_number} />
                                        {account.pix_key && <ShowDetailField label="Chave PIX" icon="qrcode" value={account.pix_key} span={2} />}
                                    </ShowFieldGrid>
                                </ShowSection>
                            ))}
                        </div>
                    ) : (
                        <ShowSection>
                            <ShowEmpty icon="building-columns" title="Nenhuma conta bancária cadastrada" />
                        </ShowSection>
                    )
                )}

                {activeTab === 'comentarios' && (
                    <CommentsPanel
                        comments={partner.comments ?? []}
                        storeRoute={route('partners.comments.store', partner.id)}
                    />
                )}

                {activeTab === 'timeline' && (
                    <ShowSection title="Linha do tempo" icon="clock">
                        {activities.length > 0 ? (
                            <ShowTimeline
                                items={activities.map((activity) => ({
                                    key: activity.id,
                                    title: activity.description,
                                    time: new Date(activity.created_at).toLocaleString('pt-BR'),
                                    icon: 'clock-rotate-left',
                                }))}
                            />
                        ) : (
                            <ShowEmpty icon="clock" title="Nenhuma atividade registrada" />
                        )}
                    </ShowSection>
                )}

                {activeTab === 'duplicados' && (
                    <ShowSection
                        title="Possíveis duplicados"
                        icon="clone"
                        count={duplicates.length || null}
                        description="Cadastros parecidos com este. Mescle para manter um único registro."
                    >
                        {duplicates.length > 0 ? (
                            <ul className="space-y-3">
                                {duplicates.map((dup) => (
                                    <li key={dup.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900/60 dark:bg-amber-950/30">
                                        <div className="min-w-0">
                                            <p className="font-semibold text-gray-900 dark:text-gray-100">{dup.name}</p>
                                            <p className="text-sm text-gray-600 dark:text-gray-300">
                                                {[dup.document, dup.email, dup.phone].filter(Boolean).join(' · ')}
                                            </p>
                                        </div>
                                        <div className="flex gap-2">
                                            <SecondaryButton type="button" icon="eye" className="rounded-lg !px-3 !py-1.5" onClick={() => onOpenPartner?.(dup.id)}>
                                                Ver
                                            </SecondaryButton>
                                            <SecondaryButton type="button" icon="code-merge" className="rounded-lg !px-3 !py-1.5" onClick={() => mergePartner(dup.id)}>
                                                Mesclar aqui
                                            </SecondaryButton>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <ShowEmpty icon="circle-check" title="Nenhum duplicado detectado" />
                        )}
                    </ShowSection>
                )}
            </ModuleTabsShell>
        </>
    );
}
