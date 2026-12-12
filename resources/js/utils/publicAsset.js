/**
 * Estáticos em `public/` publicados no deploy pelo construct `website.assets` (S3 + CloudFront),
 * não pela Lambda — ver `serverless.yml` (`/images/*`, `/flags/*`, `/build/*`, etc.).
 *
 * O prefixo vem de `publicAssetBase` (host da requisição / tenant), definido no Inertia em `app.jsx`.
 */

let assetBase = '';

export function setPublicAssetBase(base) {
    assetBase = typeof base === 'string' ? base.replace(/\/$/, '') : '';
}

export function publicAsset(path) {
    const normalized = path.startsWith('/') ? path : `/${path}`;

    return assetBase ? `${assetBase}${normalized}` : normalized;
}