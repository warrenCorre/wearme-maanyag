/**
 * Progressive enhancement for shared UI: auto-dismissing toasts and a styled
 * confirmation dialog for forms marked with data-confirm. Without JavaScript the
 * toast simply stays on screen and the original onsubmit confirm() still runs.
 */

function initToasts() {
    document.querySelectorAll('[data-toast]').forEach((toast) => {
        let timer = null;
        const remaining = Math.min(12000, 5000 + (toast.textContent ?? '').length * 40);
        const progress = toast.querySelector('[data-toast-progress]');

        const dismiss = () => {
            window.clearTimeout(timer);
            toast.classList.add('toast-out');
            toast.addEventListener('animationend', (event) => {
                if (event.target === toast) {
                    toast.remove();
                }
            }, { once: true });
            window.setTimeout(() => toast.remove(), 400);
        };

        const start = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(dismiss, remaining);

            if (progress) {
                progress.style.animation = 'none';
                void progress.offsetWidth;
                progress.style.animation = `toast-progress ${remaining}ms linear forwards`;
            }
        };

        const pause = () => {
            window.clearTimeout(timer);

            if (progress) {
                progress.style.animationPlayState = 'paused';
            }
        };

        toast.querySelector('[data-toast-close]')?.addEventListener('click', dismiss);
        toast.addEventListener('mouseenter', pause);
        toast.addEventListener('mouseleave', start);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('focusout', start);
        start();
    });
}

function buildConfirmDialog() {
    const dialog = document.createElement('dialog');

    dialog.setAttribute('aria-labelledby', 'confirm-dialog-title');
    dialog.setAttribute('aria-describedby', 'confirm-dialog-message');
    dialog.className = 'm-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-white p-0 shadow-lift backdrop:bg-slate-950/60';
    dialog.innerHTML = `
        <div class="p-6 text-center">
            <span data-confirm-icon class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-100 text-rose-600">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/></svg>
            </span>
            <h2 id="confirm-dialog-title" class="mt-4 font-display text-lg font-extrabold text-slate-900"></h2>
            <p id="confirm-dialog-message" class="mt-2 text-sm font-medium leading-relaxed text-slate-600"></p>
            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-center">
                <button type="button" data-confirm-cancel class="inline-flex min-h-11 items-center justify-center rounded-full border border-rose-200 bg-white px-6 text-sm font-bold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700">Cancel</button>
                <button type="button" data-confirm-accept class="inline-flex min-h-11 items-center justify-center rounded-full bg-rose-600 px-6 text-sm font-bold text-white shadow-card transition hover:bg-rose-700"></button>
            </div>
        </div>`;
    document.body.appendChild(dialog);

    const mascot = document.getElementById('maanyag-confirm-avatar');

    if (mascot) {
        const icon = dialog.querySelector('[data-confirm-icon]');

        icon.className = 'mx-auto flex justify-center';
        icon.replaceChildren(mascot.content.cloneNode(true));
    }

    return dialog;
}

function initConfirmations() {
    const forms = document.querySelectorAll('form[data-confirm]');

    if (forms.length === 0 || typeof HTMLDialogElement === 'undefined') {
        return;
    }

    forms.forEach((form) => form.removeAttribute('onsubmit'));

    const dialog = buildConfirmDialog();
    const title = dialog.querySelector('#confirm-dialog-title');
    const message = dialog.querySelector('#confirm-dialog-message');
    const accept = dialog.querySelector('[data-confirm-accept]');
    const cancel = dialog.querySelector('[data-confirm-cancel]');
    let pending = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
            return;
        }

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;

            return;
        }

        event.preventDefault();
        pending = form;
        title.textContent = form.dataset.confirmTitle ?? 'Are you sure?';
        message.textContent = form.dataset.confirm;
        accept.textContent = form.dataset.confirmLabel ?? 'Confirm';
        dialog.showModal();
        cancel.focus();
    }, true);

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        pending = null;
    });
    accept.addEventListener('click', () => {
        const form = pending;

        dialog.close();

        if (form) {
            form.dataset.confirmed = '1';
            form.requestSubmit();
        }
    });
}

/** Press "/" anywhere (outside a field) to jump to the Ask Maanyag bar. */
function initAskShortcut() {
    document.addEventListener('keydown', (event) => {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        const target = event.target;

        if (target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) {
            return;
        }

        const ask = document.getElementById('ask-maanyag');

        if (ask) {
            event.preventDefault();
            ask.focus();
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initToasts();
    initConfirmations();
    initAskShortcut();
});
