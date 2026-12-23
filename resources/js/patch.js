/**
 * Update a part of the page to match a freshly loaded copy while keeping every element that did not change,
 * so headings, figures, photos and the box being typed in stay exactly where they are.
 */

/** These are replaced as a whole: a half-changed row could show another product's photo for a moment. */
const REPLACED_WHOLE = new Set(['TR', 'LI', 'IMG', 'SVG', 'CANVAS', 'DIALOG', 'SCRIPT', 'STYLE', 'TEMPLATE', 'SELECT', 'TEXTAREA']);

const isElement = (node) => node.nodeType === Node.ELEMENT_NODE;

const canBecome = (current, next) => {
    if (current.nodeType !== next.nodeType || current.nodeName !== next.nodeName) {
        return false;
    }

    return !isElement(current) || (current.id === next.id && !REPLACED_WHOLE.has(current.nodeName.toUpperCase()));
};

const patchAttributes = (current, next) => {
    const valueChanged = current.getAttribute('value') !== next.getAttribute('value') || current.hasAttribute('checked') !== next.hasAttribute('checked');

    Array.from(current.attributes).forEach(({ name }) => {
        if (!next.hasAttribute(name)) {
            current.removeAttribute(name);
        }
    });
    Array.from(next.attributes).forEach(({ name, value }) => {
        if (current.getAttribute(name) !== value) {
            current.setAttribute(name, value);
        }
    });

    if (!(current instanceof HTMLInputElement) || current === document.activeElement) {
        return;
    }

    // Filters show what the new page was filtered by; anything typed in another form is left alone.
    if (valueChanged || (current.form?.getAttribute('method') ?? '').toLowerCase() === 'get') {
        if (current.type === 'radio' || current.type === 'checkbox') {
            current.checked = next.hasAttribute('checked');
        } else if (current.type !== 'file') {
            current.value = next.getAttribute('value') ?? '';
        }
    }
};

/** A new element may contain a live part, such as a chart, that has to survive the change. */
const adopt = (next, keepLive) => {
    const node = document.importNode(next, true);

    if (isElement(node)) {
        node.querySelectorAll('[data-soft-keep][id]').forEach((copy) => {
            const live = keepLive(copy.id);

            if (live) {
                copy.replaceWith(live);
            }
        });
    }

    return node;
};

const patchNode = (current, next, keepLive) => {
    if (!isElement(current)) {
        current.data = next.data;

        return;
    }

    if (current.hasAttribute('data-soft-keep') && current.id) {
        return;
    }

    patchAttributes(current, next);
    patchChildren(current, next, keepLive);
};

export function patchChildren(current, next, keepLive) {
    const available = new Set(current.childNodes);
    const matches = new Map();

    // Unchanged parts first, wherever they moved to.
    next.childNodes.forEach((node) => {
        for (const candidate of available) {
            if (candidate.isEqualNode(node)) {
                matches.set(node, candidate);
                available.delete(candidate);
                break;
            }
        }
    });

    next.childNodes.forEach((node) => {
        if (matches.has(node)) {
            return;
        }

        for (const candidate of available) {
            if (canBecome(candidate, node)) {
                available.delete(candidate);
                patchNode(candidate, node, keepLive);
                matches.set(node, candidate);
                break;
            }
        }
    });

    // Before placing anything: a leftover in between would make the parts that stay move past it, and moving an
    // element stops what is animating in it (the highlight of a filter).
    available.forEach((leftover) => {
        // A message that is still on screen finishes its own time.
        if (!(isElement(leftover) && leftover.hasAttribute('data-toast-region'))) {
            leftover.remove();
        }
    });

    let position = current.firstChild;

    next.childNodes.forEach((node) => {
        const wanted = matches.get(node) ?? adopt(node, keepLive);

        if (wanted === position) {
            position = position.nextSibling;
        } else {
            current.insertBefore(wanted, position);
        }
    });
}
