import AuthShell from '@/Components/Auth/AuthShell';

export default function GuestLayout({ title, subtitle, footer, children }) {
    return (
        <AuthShell title={title} subtitle={subtitle} footer={footer}>
            {children}
        </AuthShell>
    );
}
