export function natureLabel(nature) {
    const cfops = [nature.cfop_internal, nature.cfop_interstate].filter(Boolean).join(' / ');

    return cfops ? `${nature.name} (CFOP ${cfops})` : nature.name;
}