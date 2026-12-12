import { publicAsset } from '@/utils/publicAsset';

/**
 * Símbolo oficial do Gestão Hub (ligadura GH). Use `variant="dark"` sobre fundos escuros.
 */
export default function ApplicationLogo({ variant = 'default', className = '', ...props }) {
    const file = variant === 'dark' ? 'gestao-hub-mark-dark.svg' : 'gestao-hub-mark.svg';

    return (
        <img
            {...props}
            src={publicAsset(`/images/branding/${file}`)}
            alt={props['aria-label'] ?? ''}
            className={`object-contain ${className}`}
            aria-hidden={props['aria-label'] ? undefined : true}
        />
    );
}
