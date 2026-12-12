import FormModalLayout from '@/Layouts/FormModalLayout';
import AssetShowPanel from '@/Pages/Assets/Partials/AssetShowPanel';
import { Head } from '@inertiajs/react';

export default function Show({ product, asset, transitions }) {
    return (
        <>
            <Head title={`${asset.serial_number} — ${product.name}`} />
            <FormModalLayout
                title={asset.serial_number}
                subtitle={`${product.name} · Patrimônio ${asset.asset_tag || '—'}`}
                cancelHref={route('products.assets.index', product.id)}
                tourOverlay="show"
            >
                <AssetShowPanel product={product} record={asset} transitions={transitions} />
            </FormModalLayout>
        </>
    );
}
