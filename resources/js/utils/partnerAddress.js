export const LOCATION_SAME_AS_USAGE = 'same_as_usage';
export const LOCATION_SAME_AS_DELIVERY = 'same_as_delivery';

export function formatPartnerAddressLine(address) {
    if (!address) {
        return '';
    }

    const line1 = [address.street, address.number, address.complement].filter(Boolean).join(', ');
    const line2 = [address.neighborhood, address.city, address.state].filter(Boolean).join(' — ');
    const cep = address.zip_code ? `CEP ${address.zip_code}` : '';

    return [line1, line2, cep].filter(Boolean).join('\n');
}

export function formatPartnerAddressLabel(address) {
    if (!address) {
        return 'Endereço';
    }

    const type = address.type || 'Endereço';
    const city = address.city && address.state ? ` — ${address.city}/${address.state}` : '';

    return `${type}${city}${address.is_primary ? ' (principal)' : ''}`;
}

export function findPartnerAddress(addresses, addressId) {
    return (addresses ?? []).find((address) => String(address.id) === String(addressId)) ?? null;
}

export function partnerAddressText(addressId, addresses) {
    return formatPartnerAddressLine(findPartnerAddress(addresses, addressId));
}

export function deliveryAddressText(deliveryAddressId, usageAddressId, addresses) {
    if (deliveryAddressId === LOCATION_SAME_AS_USAGE || !deliveryAddressId) {
        return partnerAddressText(usageAddressId, addresses);
    }

    return partnerAddressText(deliveryAddressId, addresses);
}

export function returnAddressText(returnAddressId, deliveryAddressId, usageAddressId, addresses) {
    if (returnAddressId === LOCATION_SAME_AS_DELIVERY || !returnAddressId) {
        return deliveryAddressText(deliveryAddressId, usageAddressId, addresses);
    }

    return partnerAddressText(returnAddressId, addresses);
}

export function deliveryAddressIbge(deliveryAddressId, usageAddressId, addresses) {
    const effectiveId = deliveryAddressId === LOCATION_SAME_AS_USAGE || !deliveryAddressId
        ? usageAddressId
        : deliveryAddressId;

    return findPartnerAddress(addresses, effectiveId)?.ibge_code ?? '';
}

export function matchPartnerAddressByText(addresses, text) {
    if (!text) {
        return '';
    }

    const normalized = text.trim();
    const match = (addresses ?? []).find((address) => formatPartnerAddressLine(address) === normalized);

    return match?.id ?? '';
}

export function resolveLocationFieldsFromMetadata(metadata = {}, addresses = []) {
    const usageText = metadata.usage_location ?? '';
    const deliveryText = metadata.delivery_address ?? '';
    const returnText = metadata.return_location ?? '';

    const usageId = metadata.usage_partner_address_id
        ?? matchPartnerAddressByText(addresses, usageText);

    let deliveryPartnerAddressId = metadata.delivery_partner_address_id ?? LOCATION_SAME_AS_USAGE;
    if (!metadata.delivery_partner_address_id) {
        const deliveryId = matchPartnerAddressByText(addresses, deliveryText);
        deliveryPartnerAddressId = deliveryText && deliveryText !== usageText && deliveryId
            ? deliveryId
            : LOCATION_SAME_AS_USAGE;
    }

    let returnPartnerAddressId = metadata.return_partner_address_id ?? LOCATION_SAME_AS_DELIVERY;
    if (!metadata.return_partner_address_id) {
        const returnId = matchPartnerAddressByText(addresses, returnText);
        returnPartnerAddressId = returnText && returnText !== deliveryText && returnId
            ? returnId
            : LOCATION_SAME_AS_DELIVERY;
    }

    return {
        usage_partner_address_id: usageId ?? '',
        delivery_partner_address_id: deliveryPartnerAddressId,
        return_partner_address_id: returnPartnerAddressId,
    };
}
