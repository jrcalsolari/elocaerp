export function isRequired(field, requiredFields = []) {
    if (!field || !Array.isArray(requiredFields)) {
        return false;
    }

    return requiredFields.includes(field);
}
