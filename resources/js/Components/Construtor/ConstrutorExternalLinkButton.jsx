import { construtorOpenUrl } from '@/utils/construtorOpenUrl';
import SecondaryButton from '@/Components/SecondaryButton';

export default function ConstrutorExternalLinkButton({ label, url }) {
    return (
        <SecondaryButton
            type="button"
            onClick={() => construtorOpenUrl(url)}
        >
            {label}
        </SecondaryButton>
    );
}
