import AppShell from '@/Layouts/AppShell';
import FormAlert from '@/Components/Form/FormAlert';
import FormSection from '@/Components/FormSection';
import ListPageHeader from '@/Components/ListPageHeader';
import { Head, Link } from '@inertiajs/react';
import DeleteUserForm from './Partials/DeleteUserForm';
import NotificationPreferencesForm from './Partials/NotificationPreferencesForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';

export default function Edit({ mustVerifyEmail, status, notificationPreferences = [] }) {
    return (
        <AppShell
            header={
                <ListPageHeader
                    title="Meu perfil"
                    showSearch={false}
                />
            }
        >
            <Head title="Meu perfil" />

            <div className="mx-auto max-w-4xl space-y-4">
                {status === 'profile-updated' ? (
                    <FormAlert tone="success">Dados do perfil salvos.</FormAlert>
                ) : null}
                {status === 'notification-preferences-updated' ? (
                    <FormAlert tone="success">Preferências de notificação salvas.</FormAlert>
                ) : null}

                <FormSection title="Dados do perfil" icon="user" description="Nome e e-mail da sua conta." collapsible={false}>
                    <UpdateProfileInformationForm
                        mustVerifyEmail={mustVerifyEmail}
                        status={status}
                        embedded
                    />
                </FormSection>

                <FormSection
                    title="Notificações in-app"
                    icon="bell"
                    description="Silencie avisos desta empresa. Só aparecem eventos liberados pelo seu perfil."
                    collapsible={false}
                >
                    <NotificationPreferencesForm preferences={notificationPreferences} embedded />
                </FormSection>

                <FormSection title="Tokens da API" icon="key" description="Acesso para scripts e integrações." collapsible={false}>
                    <Link
                        href={route('profile.api-tokens.index')}
                        className="inline-flex items-center gap-2 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                    >
                        <i className="fa-solid fa-key" aria-hidden />
                        Gerenciar tokens da API
                    </Link>
                </FormSection>

                <FormSection title="Alterar senha" icon="lock" description="Use uma senha longa e aleatória." collapsible={false}>
                    <UpdatePasswordForm embedded />
                </FormSection>

                <FormSection title="Excluir conta" icon="user-xmark" tone="rose" description="Remoção permanente da conta." collapsible={false}>
                    <DeleteUserForm embedded />
                </FormSection>
            </div>
        </AppShell>
    );
}
