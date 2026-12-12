export function isPurchaseConfirmed(status) {
    return status === 'approved';
}

export function isPurchaseDeletable(status) {
    return !['approved', 'cancelled'].includes(status);
}

export function isPurchaseCancellable(status) {
    return isPurchaseConfirmed(status);
}
