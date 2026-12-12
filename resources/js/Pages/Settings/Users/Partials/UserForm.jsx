import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormModalHeaderExtra from '@/Components/Form/FormModalHeaderExtra';
import FormSection from '@/Components/FormSection';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import Checkbox from '@/Components/Checkbox';
import PrimaryButton from '@/Components/PrimaryButton';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const FORM_TABS = [
    { id: 'dados', label: 'Dados', icon: 'user' },
    { id: 'acesso', label: 'Acesso', icon: 'building' },
];

const ADMIN_ROLE = 'admin';
const SUPER_ROLE = 'super';

function defaultLocationState(record, role) {
    if (record?.is_master || role === SUPER_ROLE) {
        return { location_access: 'all', branch_ids: [], warehouse_ids: [], location_restricted: false };
    }

    if (record?.location_access) {
        return {
            location_access: record.location_access,
            branch_ids: record.branch_ids ?? [],
            warehouse_ids: record.warehouse_ids ?? [],
            location_restricted: record.location_access === 'restricted',
        };
    }

    if (role === ADMIN_ROLE) {
        return { location_access: 'all', branch_ids: [], warehouse_ids: [], location_restricted: false };
    }

    return { location_access: 'restricted', branch_ids: [], warehouse_ids: [], location_restricted: true };
}

export default function UserForm({
    roles,
    organizationTree = [],
    record = null,
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const [activeTab, setActiveTab] = useState('dados');

    const initialRole = record?.role ?? roles[0]?.name ?? roles[0] ?? ADMIN_ROLE;
    const locationDefaults = defaultLocationState(record, initialRole);

    const form = useForm({
        name: record?.name ?? '',
        email: record?.email ?? '',
        role: initialRole,
        ...locationDefaults,
    });

    const isSuperTarget = record?.is_master || form.data.role === SUPER_ROLE;
    const isAdminRole = form.data.role === ADMIN_ROLE;

    useEffect(() => {
        const role = record?.role ?? roles[0]?.name ?? roles[0] ?? ADMIN_ROLE;
        form.setData({
            name: record?.name ?? '',
            email: record?.email ?? '',
            role,
            ...defaultLocationState(record, role),
        });
        form.clearErrors();
    }, [record?.id]);

    useEffect(() => {
        if (isSuperTarget) {
            form.setData((data) => ({
                ...data,
                location_access: 'all',
                location_restricted: false,
                branch_ids: [],
                warehouse_ids: [],
            }));
            return;
        }

        if (isAdminRole && !form.data.location_restricted) {
            form.setData((data) => ({
                ...data,
                location_access: 'all',
                branch_ids: [],
                warehouse_ids: [],
            }));
        } else if (!isAdminRole) {
            form.setData((data) => ({
                ...data,
                location_access: 'restricted',
                location_restricted: true,
            }));
        }
    }, [form.data.role, form.data.location_restricted, isSuperTarget, isAdminRole]);

    const branchSet = useMemo(() => new Set(form.data.branch_ids ?? []), [form.data.branch_ids]);
    const warehouseSet = useMemo(() => new Set(form.data.warehouse_ids ?? []), [form.data.warehouse_ids]);

    const toggleBranch = (branchId, warehouses) => {
        const nextBranches = new Set(form.data.branch_ids ?? []);
        const nextWarehouses = new Set(form.data.warehouse_ids ?? []);

        if (nextBranches.has(branchId)) {
            nextBranches.delete(branchId);
            warehouses.forEach((w) => nextWarehouses.delete(w.id));
        } else {
            nextBranches.add(branchId);
            warehouses.forEach((w) => nextWarehouses.add(w.id));
        }

        form.setData({
            ...form.data,
            branch_ids: [...nextBranches],
            warehouse_ids: [...nextWarehouses],
        });
    };

    const toggleWarehouse = (branchId, warehouseId, warehouses) => {
        const nextBranches = new Set(form.data.branch_ids ?? []);
        const nextWarehouses = new Set(form.data.warehouse_ids ?? []);

        if (nextWarehouses.has(warehouseId)) {
            nextWarehouses.delete(warehouseId);
        } else {
            nextWarehouses.add(warehouseId);
            nextBranches.add(branchId);
        }

        const branchStillHas = warehouses.some((w) => nextWarehouses.has(w.id));
        if (!branchStillHas) {
            nextBranches.delete(branchId);
        }

        form.setData({
            ...form.data,
            branch_ids: [...nextBranches],
            warehouse_ids: [...nextWarehouses],
        });
    };

    const selectAllLocations = () => {
        const branchIds = [];
        const warehouseIds = [];
        organizationTree.forEach((branch) => {
            branchIds.push(branch.id);
            branch.warehouses.forEach((w) => warehouseIds.push(w.id));
        });
        form.setData({ ...form.data, branch_ids: branchIds, warehouse_ids: warehouseIds, location_access: 'restricted' });
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.users.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.users.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const resendPassword = () => {
        router.post(route('settings.users.resend-password', record.id), {}, { preserveScroll: true });
    };

    const showLocationTab = !isSuperTarget;
    const tabs = showLocationTab ? FORM_TABS : FORM_TABS.filter((t) => t.id === 'dados');

    return (
        <form id="user-form" onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <FormModalHeaderExtra>
                <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab} variant="compact" />
            </FormModalHeaderExtra>

            <div className="min-h-0 flex-1 overflow-y-auto py-4">
                {activeTab === 'dados' && (
                    <FormSection title="Identificação" icon="user" collapsible={false}>
                        {!isEdit && (
                            <p className="mb-4 max-w-3xl rounded-lg border border-indigo-100 bg-indigo-50/80 px-4 py-3 text-sm text-indigo-900 dark:border-indigo-900/40 dark:bg-indigo-950/40 dark:text-indigo-100">
                                A senha provisória será enviada por e-mail. No primeiro acesso o usuário precisará definir uma nova senha.
                            </p>
                        )}
                        <FormGrid className="gap-y-5">
                            <FormField label="Nome" required span={6} error={getFieldError(form.errors, 'name')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                                />
                            </FormField>
                            <FormField label="E-mail" required span={6} error={getFieldError(form.errors, 'email')}>
                                <TextInput
                                    type="email"
                                    className="block w-full"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'email'))}
                                />
                            </FormField>
                            <FormField label="Perfil" span={6} error={getFieldError(form.errors, 'role')}>
                                <Select
                                    className="block w-full"
                                    value={form.data.role}
                                    onChange={(e) => form.setData('role', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'role'))}
                                >
                                    {roles.map((role) => {
                                        const name = role?.name ?? role;
                                        const label = role?.label ?? name;

                                        return (
                                            <option key={name} value={name}>
                                                {label}
                                            </option>
                                        );
                                    })}
                                </Select>
                            </FormField>
                            {isEdit && !record?.is_master && (
                                <FormField label="Senha provisória" span={6}>
                                    <PrimaryButton type="button" className="text-sm" onClick={resendPassword}>
                                        Reenviar por e-mail
                                    </PrimaryButton>
                                </FormField>
                            )}
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'acesso' && showLocationTab && (
                    <FormSection
                        title="Filiais e depósitos"
                        icon="building"
                        description="Defina onde este usuário pode operar dentro da empresa."
                        collapsible={false}
                    >
                    <div className="max-w-4xl space-y-4">
                        {isSuperTarget ? (
                            <p className="text-sm text-gray-600 dark:text-gray-300">Usuários Super têm acesso total a todas as filiais e depósitos.</p>
                        ) : (
                            <>
                                {isAdminRole && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={!form.data.location_restricted}
                                            onChange={(e) =>
                                                form.setData('location_restricted', !e.target.checked)
                                            }
                                        />
                                        Acesso a todas as filiais e depósitos
                                    </label>
                                )}

                                {(form.data.location_restricted || !isAdminRole) && (
                                    <>
                                        <div className="flex items-center justify-between gap-4">
                                            <p className="text-sm text-gray-600 dark:text-gray-300">
                                                Selecione filiais e depósitos que este usuário pode acessar.
                                            </p>
                                            <button
                                                type="button"
                                                className="text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                                                onClick={selectAllLocations}
                                            >
                                                Selecionar todos
                                            </button>
                                        </div>
                                        {(getFieldError(form.errors, 'branch_ids') || getFieldError(form.errors, 'warehouse_ids')) && (
                                            <p className="text-sm text-red-600">
                                                {getFieldError(form.errors, 'branch_ids') ||
                                                    getFieldError(form.errors, 'warehouse_ids')}
                                            </p>
                                        )}
                                        <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                                            {organizationTree.map((branch) => (
                                                <li key={branch.id} className="p-4">
                                                    <label className="flex cursor-pointer items-center gap-2 font-medium">
                                                        <Checkbox
                                                            checked={branchSet.has(branch.id)}
                                                            onChange={() => toggleBranch(branch.id, branch.warehouses)}
                                                        />
                                                        {branch.name}
                                                        {branch.is_main ? (
                                                            <span className="text-xs font-normal text-gray-500">(Matriz)</span>
                                                        ) : null}
                                                    </label>
                                                    {branch.warehouses.length > 0 && (
                                                        <ul className="mt-3 space-y-2 pl-6">
                                                            {branch.warehouses.map((warehouse) => (
                                                                <li key={warehouse.id}>
                                                                    <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                                        <Checkbox
                                                                            checked={warehouseSet.has(warehouse.id)}
                                                                            onChange={() =>
                                                                                toggleWarehouse(
                                                                                    branch.id,
                                                                                    warehouse.id,
                                                                                    branch.warehouses,
                                                                                )
                                                                            }
                                                                        />
                                                                        {warehouse.name}
                                                                    </label>
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </>
                        )}
                    </div>
                    </FormSection>
                )}
            </div>

            <FormActions formId="user-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
