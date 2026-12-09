/**
 * Progressive enhancement for forms: inline server-side validation messages,
 * and a guard against double submission. Pages work without it.
 */

function bracketName(key) {
    const [first, ...rest] = key.split('.');

    return first + rest.map((part) => `[${part}]`).join('');
}

function findField(name) {
    const escaped = name.replace(/"/g, '\\"');

    return document.querySelector(`[name="${escaped}"]`) ?? document.querySelector(`[name="${escaped}[]"]`);
}

function clearFieldError(field) {
    field.removeAttribute('aria-invalid');

    const messageId = field.getAttribute('data-error-id');

    if (messageId) {
        document.getElementById(messageId)?.remove();
        field.removeAttribute('data-error-id');

        const describedBy = (field.getAttribute('aria-describedby') ?? '').split(' ').filter((id) => id && id !== messageId);
        describedBy.length > 0 ? field.setAttribute('aria-describedby', describedBy.join(' ')) : field.removeAttribute('aria-describedby');
    }
}

function showFieldError(field, message, index) {
    const messageId = `field-error-${index}`;
    const radioGroup = field.type === 'radio' ? field.closest('fieldset') : null;
    const wrapper = radioGroup ?? (field.parentElement && field.parentElement.classList.contains('flex') && field.parentElement.children.length > 1
        ? field.parentElement
        : field);
    const element = document.createElement('p');

    element.id = messageId;
    element.className = 'mt-1.5 flex items-start gap-1.5 text-xs font-semibold text-rose-700';
    element.innerHTML = '<span aria-hidden="true" class="mt-px inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-rose-600 text-[10px] font-bold text-white">!</span><span></span>';
    element.lastElementChild.textContent = message;

    wrapper.insertAdjacentElement('afterend', element);
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('data-error-id', messageId);
    field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), messageId].filter(Boolean).join(' '));
    field.addEventListener('input', () => clearFieldError(field), { once: true });
    field.addEventListener('change', () => clearFieldError(field), { once: true });
}

function showServerErrors(errors) {
    let first = null;

    Object.entries(errors ?? {}).forEach(([key, messages], index) => {
        const field = findField(bracketName(key));

        if (!field || field.type === 'hidden' || !messages?.length) {
            return;
        }

        showFieldError(field, messages[0], index);
        first ??= field;
    });

    first?.focus({ preventScroll: true });
    first?.scrollIntoView({ block: 'center', behavior: 'smooth' });
}

function guardDoubleSubmit() {
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post' || form.hasAttribute('data-assistant-question-form') || form.hasAttribute('data-no-lock')) {
            return;
        }

        window.setTimeout(() => {
            const buttons = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');

            buttons.forEach((button) => {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            });

            window.setTimeout(() => buttons.forEach((button) => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }), 8000);
        }, 0);
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            document.querySelectorAll('[aria-busy="true"]').forEach((button) => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            });
        }
    });
}

guardDoubleSubmit();
document.addEventListener('DOMContentLoaded', () => showServerErrors(window.maanyagFormErrors));
