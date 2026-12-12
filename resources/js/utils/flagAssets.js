/** Bandeiras self-hosted em `public/flags` (países ISO-2 e UFs). */

import { publicAsset } from '@/utils/publicAsset';

function twoLetterCode(value) {
    const code = String(value ?? '').trim().toUpperCase();

    return /^[A-Z]{2}$/.test(code) ? code : '';
}

export function countryFlagUrl(iso) {
    const code = twoLetterCode(iso).toLowerCase();

    return code ? publicAsset(`/flags/countries/${code}.png`) : null;
}

export function ufFlagUrl(uf) {
    const code = twoLetterCode(uf).toLowerCase();

    return code ? publicAsset(`/flags/uf/${code}.png`) : null;
}
