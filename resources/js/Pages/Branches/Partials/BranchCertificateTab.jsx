import DangerButton from '@/Components/DangerButton';
import FileDropzone from '@/Components/FileDropzone';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { useConfirm } from '@/Components/ConfirmDialog';
import { getFieldError } from '@/utils/formErrors';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const formatDate = (value) =>
    value ? new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR') : '—';

export default function BranchCertificateTab({
    branchId,
    certificateInfo = null,
    bindActions = null,
}) {
    const confirm = useConfirm();
    const [selectedFile, setSelectedFile] = useState(null);

    const form = useForm({
        certificate: null,
        certificate_password: '',
    });

    const saveCertificate = ({ reload = true } = {}) => new Promise((resolve) => {
        if (!branchId || !selectedFile) {
            resolve(true);

            return;
        }

        if (!form.data.certificate_password) {
            form.setError('certificate_password', 'Informe a senha do certificado.');
            resolve(false);

            return;
        }

        let succeeded = false;

        form.transform((data) => ({
            ...data,
            certificate: selectedFile,
        }));

        form.post(route('branches.certificate.store', branchId), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            only: ['flash', 'errors'],
            onSuccess: () => {
                succeeded = true;
                form.reset();
                setSelectedFile(null);
            },
            onFinish: () => {
                queueMicrotask(() => {
                    if (succeeded && reload) {
                        reloadModalProps({ _modal: 'edit', _record: branchId }, ['modalProps']);
                    }

                    resolve(succeeded);
                });
            },
        });
    });

    if (bindActions) {
        bindActions({
            hasPending: () => selectedFile !== null,
            save: saveCertificate,
        });
    }

    if (!branchId) {
        return (
            <FormAlert tone="amber">
                Salve a filial primeiro para configurar o certificado A1.
            </FormAlert>
        );
    }

    const info = certificateInfo ?? { configured: false };
    const configured = info.configured && !info.invalid;

    const removeCertificate = async () => {
        const accepted = await confirm({
            title: 'Remover certificado A1?',
            message: 'A filial não poderá transmitir documentos fiscais até configurar um novo certificado.',
            confirmLabel: 'Remover',
            tone: 'danger',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('branches.certificate.destroy', branchId), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            onSuccess: () => {
                reloadModalProps({ _modal: 'edit', _record: branchId }, ['modalProps']);
            },
        });
    };

    return (
        <div className="space-y-4">
            {configured && (
                <FormSection
                    title="Certificado atual"
                    icon="shield-check"
                    tone="emerald"
                    description="Certificado A1 configurado para transmissão SEFAZ/ADN."
                    collapsible={false}
                >
                    <dl className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <dt className="text-xs uppercase tracking-wide text-gray-500">CNPJ do certificado</dt>
                            <dd className="font-mono text-sm">{info.cnpj ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs uppercase tracking-wide text-gray-500">Validade</dt>
                            <dd className={`text-sm ${info.expires_soon ? 'font-semibold text-amber-600' : ''}`}>
                                {formatDate(info.valid_until)}
                                {info.expires_soon && ' · vence em breve'}
                            </dd>
                        </div>
                    </dl>
                    <div className="mt-4">
                        <DangerButton type="button" onClick={removeCertificate}>
                            Remover certificado
                        </DangerButton>
                    </div>
                </FormSection>
            )}

            {info.configured && info.invalid && (
                <FormAlert tone="danger">
                    Certificado presente, mas inválido ou vencido. Envie um novo arquivo .pfx/.p12.
                </FormAlert>
            )}

            <div>
                <FormSection
                    title={configured ? 'Substituir certificado' : 'Certificado A1'}
                    icon="file-certificate"
                    tone="amber"
                    description="Arquivo .pfx ou .p12 da filial. O CNPJ deve coincidir com o CNPJ cadastrado."
                    collapsible={false}
                >
                    {Object.keys(form.errors).length > 0 && (
                        <FormAlert className="mb-4">Corrija os campos destacados abaixo.</FormAlert>
                    )}

                    <FormGrid>
                        <div className="col-span-12">
                            <FileDropzone
                                accept=".pfx,.p12"
                                multiple={false}
                                disabled={form.processing}
                                uploading={form.processing}
                                error={getFieldError(form.errors, 'certificate')}
                                hint={selectedFile ? selectedFile.name : 'Arraste o .pfx/.p12 ou clique para selecionar'}
                                onFiles={(files) => {
                                    const file = files[0] ?? null;
                                    setSelectedFile(file);
                                    form.setData('certificate', file);
                                }}
                            />
                        </div>
                        <FormField
                            label="Senha do certificado"
                            span={6}
                            error={getFieldError(form.errors, 'certificate_password')}
                            hint="Não é exibida após salvar"
                        >
                            <TextInput
                                type="password"
                                className="block w-full"
                                value={form.data.certificate_password}
                                onChange={(event) => form.setData('certificate_password', event.target.value)}
                                autoComplete="new-password"
                                hasError={Boolean(getFieldError(form.errors, 'certificate_password'))}
                            />
                        </FormField>
                    </FormGrid>

                    <div className="mt-4">
                        <PrimaryButton
                            type="button"
                            disabled={form.processing || !selectedFile}
                            onClick={() => saveCertificate({ reload: true })}
                        >
                            {form.processing ? 'Enviando...' : configured ? 'Substituir certificado' : 'Salvar certificado'}
                        </PrimaryButton>
                    </div>
                </FormSection>
            </div>
        </div>
    );
}
