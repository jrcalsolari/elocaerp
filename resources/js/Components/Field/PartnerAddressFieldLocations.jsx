import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

function sectorsForAddress(address) {
    return address.location_sectors ?? address.locationSectors ?? [];
}

function environmentsForSector(sector) {
    return sector.environments ?? [];
}

export default function PartnerAddressFieldLocations({
    address,
    partnerId = null,
    canManage = false,
}) {
    const sectors = sectorsForAddress(address);
    const sectorForm = useForm({ name: '' });
    const [environmentNames, setEnvironmentNames] = useState({});

    if (!address?.id) {
        return null;
    }

    const reloadPartner = () => {
        if (partnerId) {
            reloadModalProps({ _modal: 'show', _record: partnerId }, ['modalProps']);
        } else {
            router.reload({ only: ['partner'], preserveScroll: true });
        }
    };

    const geocode = () => {
        router.post(route('field.partner-addresses.geocode', address.id), {}, {
            preserveScroll: true,
            onSuccess: reloadPartner,
        });
    };

    const submitSector = (event) => {
        event.preventDefault();
        sectorForm.post(route('field.partner-addresses.sectors.store', address.id), {
            preserveScroll: true,
            onSuccess: () => {
                sectorForm.reset();
                reloadPartner();
            },
        });
    };

    const submitEnvironment = (sectorId, event) => {
        event.preventDefault();
        const name = (environmentNames[sectorId] ?? '').trim();
        if (!name) {
            return;
        }

        router.post(route('field.location-sectors.environments.store', sectorId), { name }, {
            preserveScroll: true,
            onSuccess: () => {
                setEnvironmentNames((current) => ({ ...current, [sectorId]: '' }));
                reloadPartner();
            },
        });
    };

    const coordText = address.latitude != null && address.longitude != null
        ? `${Number(address.latitude).toFixed(5)}, ${Number(address.longitude).toFixed(5)}`
        : 'Sem coordenadas';

    return (
        <div className="mt-3 rounded-md border border-dashed border-indigo-200 bg-indigo-50/40 p-3 dark:border-indigo-900 dark:bg-indigo-950/20">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-xs font-semibold uppercase tracking-wide text-indigo-800 dark:text-indigo-200">
                    Campo — localização
                </p>
                <span className="text-xs text-gray-600 dark:text-gray-400">{coordText}</span>
            </div>

            {canManage && (
                <div className="mt-2">
                    <SecondaryButton type="button" onClick={geocode}>
                        Geocodificar endereço
                    </SecondaryButton>
                </div>
            )}

            {sectors.length > 0 ? (
                <ul className="mt-3 space-y-2">
                    {sectors.map((sector) => (
                        <li key={sector.id} className="rounded border border-gray-200 bg-white p-2 dark:border-gray-700 dark:bg-gray-900">
                            <p className="text-sm font-medium text-gray-900 dark:text-gray-100">{sector.name}</p>
                            <ul className="mt-1 list-inside list-disc text-sm text-gray-600 dark:text-gray-300">
                                {environmentsForSector(sector).map((env) => (
                                    <li key={env.id}>{env.name}</li>
                                ))}
                            </ul>
                            {canManage && (
                                <form
                                    className="mt-2 flex flex-wrap items-center gap-2"
                                    onSubmit={(event) => submitEnvironment(sector.id, event)}
                                >
                                    <TextInput
                                        className="block min-w-[12rem] flex-1"
                                        value={environmentNames[sector.id] ?? ''}
                                        onChange={(e) => setEnvironmentNames((current) => ({
                                            ...current,
                                            [sector.id]: e.target.value,
                                        }))}
                                        placeholder="Novo ambiente"
                                    />
                                    <SecondaryButton type="submit">Adicionar ambiente</SecondaryButton>
                                </form>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="mt-2 text-sm text-gray-500">Nenhum setor cadastrado neste endereço.</p>
            )}

            {canManage && (
                <form className="mt-3 flex flex-wrap items-end gap-2" onSubmit={submitSector}>
                    <div className="min-w-[12rem] flex-1">
                        <label className="text-xs font-medium text-gray-600 dark:text-gray-400">Novo setor</label>
                        <TextInput
                            className="mt-1 block w-full"
                            value={sectorForm.data.name}
                            onChange={(e) => sectorForm.setData('name', e.target.value)}
                            placeholder="Ex.: Produção, TI"
                        />
                        {sectorForm.errors.name && (
                            <p className="mt-1 text-xs text-red-600">{sectorForm.errors.name}</p>
                        )}
                    </div>
                    <PrimaryButton type="submit" disabled={sectorForm.processing}>
                        Adicionar setor
                    </PrimaryButton>
                </form>
            )}
        </div>
    );
}
