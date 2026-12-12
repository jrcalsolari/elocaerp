import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

const PALETTE_ITEMS = [
    { type: 'text', label: 'Texto', icon: 'font' },
    { type: 'barcode', label: 'Código de barras', icon: 'barcode' },
    { type: 'qr', label: 'QR Code', icon: 'qrcode' },
    { type: 'image', label: 'Imagem', icon: 'image' },
    { type: 'shape', label: 'Linha', icon: 'minus', options: { shape: 'line' } },
    { type: 'shape', label: 'Retângulo', icon: 'square', options: { shape: 'rect' } },
];

export default function LabelElementPalette({ onAdd }) {
    return (
        <div className="space-y-3">
            <h3 className="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Elementos</h3>
            <div className="flex flex-col gap-2">
                {PALETTE_ITEMS.map((item) => (
                    <SecondaryButton
                        key={`${item.type}-${item.label}`}
                        type="button"
                        icon={item.icon}
                        className="justify-start"
                        onClick={() => onAdd(item.type, item.options ?? {})}
                    >
                        {item.label}
                    </SecondaryButton>
                ))}
            </div>
        </div>
    );
}
