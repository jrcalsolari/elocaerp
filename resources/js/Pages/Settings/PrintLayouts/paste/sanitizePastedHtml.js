const BLOCKED_TAGS = new Set(['script', 'iframe', 'object', 'embed', 'link', 'meta', 'style']);

export function sanitizePastedHtml(html) {
    if (!html) return '';

    const doc = new DOMParser().parseFromString(html, 'text/html');
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_ELEMENT);

    const toRemove = [];
    while (walker.nextNode()) {
        const node = walker.currentNode;
        const tag = node.tagName.toLowerCase();
        if (BLOCKED_TAGS.has(tag)) {
            toRemove.push(node);
            continue;
        }
        [...node.attributes].forEach((attr) => {
            const name = attr.name.toLowerCase();
            if (name.startsWith('on') || attr.value.toLowerCase().includes('javascript:')) {
                node.removeAttribute(attr.name);
            }
        });
    }
    toRemove.forEach((node) => node.remove());

    return doc.body.innerHTML;
}
