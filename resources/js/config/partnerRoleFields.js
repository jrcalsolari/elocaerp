/** Helpers para schema de campos por papel de parceiro (espelha PartnerRoleFieldSchema PHP). */

const hiddenWhenNotShown = [
    'document',
    'foreign_document',
    'identity_document',
    'birth_date',
    'icms_taxpayer_type',
    'state_registration',
    'municipal_registration',
    'phone_2',
    'credit_limit',
    'allow_credit_exceed',
    'commercial_responsible_id',
    'bank_accounts',
];

export function showsPartnerField(schema, field) {
    if (!schema?.fields) {
        return true;
    }

    if (schema.fields.includes('*')) {
        return true;
    }

    return schema.fields.includes(field);
}

/** Abas avançadas só no edit, salvo se um obrigatório do tour cair nelas. */
export const deferredPartnerCreateTabs = ['financeiro', 'fiscal', 'foto', 'anexos'];

export function requiredPartnerTabIds(requiredFieldMeta = []) {
    return [...new Set(
        (requiredFieldMeta || [])
            .filter((field) => field?.group && field.required !== false)
            .map((field) => field.group),
    )];
}

export function partnerTabsForSchema(allTabs, schema, options = {}) {
    const { partnerId = null, requiredFieldMeta = [] } = options;
    const allowed = schema?.tabs
        ? allTabs.filter((tab) => schema.tabs.includes(tab.id))
        : allTabs;

    if (partnerId) {
        return allowed;
    }

    const requiredTabs = new Set(requiredPartnerTabIds(requiredFieldMeta));

    if (schema?.createTabs) {
        const keep = new Set([...schema.createTabs, ...requiredTabs]);

        return allowed.filter((tab) => keep.has(tab.id));
    }

    return allowed.filter((tab) => (
        !deferredPartnerCreateTabs.includes(tab.id) || requiredTabs.has(tab.id)
    ));
}

export function mergePartnerTabs(allTabs, schema, relatedTabs = [], partnerId = null, requiredFieldMeta = []) {
    const base = partnerTabsForSchema(allTabs, schema, { partnerId, requiredFieldMeta })
        .map((tab) => ({ ...tab, section: 'cadastro' }));

    if (!partnerId || !relatedTabs.length) {
        return base;
    }

    const related = relatedTabs
        .filter((tab) => schema?.tabs?.includes(tab.id))
        .map((tab) => ({ ...tab, section: 'historico' }));

    return [...base, ...related];
}

export function partnerTypeOptions(schema, partnerTypeLabels) {
    const entries = Object.entries(partnerTypeLabels);

    if (!schema?.allowedTypes) {
        return entries;
    }

    return entries.filter(([value]) => schema.allowedTypes.includes(value));
}

export function isPartnerTypeLocked(schema) {
    return schema?.allowedTypes?.length === 1;
}

export function defaultPartnerType(schema, partner = null) {
    if (partner?.type) {
        return partner.type;
    }

    if (schema?.defaultType) {
        return schema.defaultType;
    }

    return 'pj';
}

/** Label do campo principal (legal_name) conforme tipo de parceiro. */
export function omitHiddenPartnerRoleFields(data, schema) {
    if (!schema?.fields || schema.fields.includes('*')) {
        return data;
    }

    const next = { ...data };

    hiddenWhenNotShown.forEach((field) => {
        if (!showsPartnerField(schema, field)) {
            delete next[field];
        }
    });

    return next;
}

const highlightablePartnerFields = [
    'legal_name', 'trade_name', 'document', 'foreign_document', 'identity_document', 'birth_date',
    'email', 'phone', 'phone_2', 'whatsapp', 'whatsapp_country_code', 'website',
    'partner_origin_id', 'partner_classification_id',
    'contacts', 'addresses', 'bank_accounts',
    'credit_limit', 'allow_credit_exceed', 'commercial_responsible_id',
    'public_notes', 'internal_notes', 'custom_fields',
    'state_registration', 'municipal_registration', 'icms_taxpayer_type',
];

/** Raízes de erro que o formulário consegue destacar (FormField visível). */
export function partnerHighlightableErrorRoots(schema, showFn = (field) => showsPartnerField(schema, field)) {
    const roots = new Set(['legal_name', 'name', 'type', 'status']);

    highlightablePartnerFields.forEach((field) => {
        if (showFn(field)) {
            roots.add(field);
        }
    });

    return [...roots];
}

export function partnerPrimaryNameLabel(type) {
    if (type === 'pj') {
        return 'Razão social';
    }

    if (type === 'pf') {
        return 'Nome completo';
    }

    return 'Nome';
}
