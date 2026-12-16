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

    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-labelledby', 'confirm-dialog-title');
    dialog.setAttribute('aria-describedby', 'confirm-dialog-message');
    dialog.className = 'm-auto w-[min(26rem,calc(100vw-1.5rem))] rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/60';
    dialog.innerHTML = `
        <div class="p-6 text-center">
            <span data-confirm-icon class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-100 text-rose-600">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/></svg>
            </span>
            <h2 id="confirm-dialog-title" class="mt-4 font-display text-lg font-extrabold text-slate-900"></h2>
            <p id="confirm-dialog-message" class="mt-2 text-sm font-medium leading-relaxed text-slate-600"></p>
            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-center">
                <button type="button" data-confirm-cancel class="inline-flex min-h-11 items-center justify-center rounded-full border border-rose-200 bg-surface px-6 text-sm font-bold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700">Cancel</button>
                <button type="button" data-confirm-accept class="inline-flex min-h-11 items-center justify-center rounded-full bg-rose-600 px-6 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 dark:hover:bg-rose-500"></button>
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

let confirmDialog = null;

/**
 * Ask one question in the shared dialog. The answer is true only for the accept button: Cancel, Escape
 * and a click outside all mean no. The browser keeps focus inside and returns it to where it was.
 *
 * @param {{title: string, message: string, accept?: string, cancel?: string}} question
 * @returns {Promise<boolean>}
 */
function askToConfirm(question) {
    confirmDialog ??= buildConfirmDialog();

    const dialog = confirmDialog;
    const accept = dialog.querySelector('[data-confirm-accept]');
    const cancel = dialog.querySelector('[data-confirm-cancel]');

    dialog.querySelector('#confirm-dialog-title').textContent = question.title;
    dialog.querySelector('#confirm-dialog-message').textContent = question.message;
    accept.textContent = question.accept ?? 'Confirm';
    cancel.textContent = question.cancel ?? 'Cancel';

    return new Promise((resolve) => {
        let answer = false;

        accept.onclick = () => {
            answer = true;
            dialog.close();
        };
        cancel.onclick = () => dialog.close();
        dialog.onclick = (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        };
        dialog.onclose = () => resolve(answer);
        dialog.showModal();
        cancel.focus();
    });
}

/** The styled dialog replaces the plain browser confirm() that forms fall back to without this script. */
function refreshConfirmations() {
    if (typeof HTMLDialogElement !== 'undefined') {
        document.querySelectorAll('form[data-confirm]').forEach((form) => form.removeAttribute('onsubmit'));
    }
}

function initConfirmations() {
    if (typeof HTMLDialogElement === 'undefined') {
        return;
    }

    refreshConfirmations();

    document.addEventListener('submit', async (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
            return;
        }

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;

            return;
        }

        event.preventDefault();

        const losesWork = form.hasAttribute('data-confirm-unsaved') && hasUnsavedWork();
        const confirmed = await askToConfirm({
            title: form.dataset.confirmTitle ?? 'Are you sure?',
            message: losesWork ? form.dataset.confirmUnsaved : form.dataset.confirm,
            accept: form.dataset.confirmLabel,
        });

        if (confirmed) {
            form.dataset.confirmed = '1';
            form.requestSubmit();
        }
    }, true);
}

let hasUnsavedWork = () => false;

/**
 * Data-entry forms marked with [data-guard-unsaved] ask before their typed work is lost: links get the
 * styled dialog, while closing or reloading the tab gets the browser's own question.
 */
function initUnsavedGuard() {
    const forms = Array.from(document.querySelectorAll('form[data-guard-unsaved]'));

    if (forms.length === 0) {
        return;
    }

    // The browser may fill in the current password by itself, which is not work to protect.
    const contentOf = (form) => JSON.stringify(Array.from(new FormData(form))
        .filter(([name]) => !['_token', '_method', 'current_password'].includes(name))
        .map(([name, value]) => [name, value instanceof File ? value.name : value]));
    const original = new Map();
    let leaving = false;

    // Taken once the page's own scripts have filled the form. After a rejected save, the typed values are still unsaved.
    window.setTimeout(() => forms.forEach((form) => original.set(form, window.maanyagFormErrors ? null : contentOf(form))), 0);

    hasUnsavedWork = () => !leaving && forms.some((form) => original.has(form) && contentOf(form) !== original.get(form));

    document.addEventListener('click', async (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || link.target === '_blank' || link.hasAttribute('download') || link.getAttribute('href').startsWith('#')
            || typeof HTMLDialogElement === 'undefined' || !hasUnsavedWork()) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        if (await askToConfirm({
            title: 'Leave without saving?',
            message: 'What you entered on this page has not been saved and will be lost.',
            accept: 'Leave page',
            cancel: 'Stay here',
        })) {
            leaving = true;
            window.location.assign(link.href);
        }
    }, true);

    // Saving, or logging out after its own question, is a deliberate way to leave.
    document.addEventListener('submit', (event) => {
        if (!event.defaultPrevented) {
            leaving = true;
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (hasUnsavedWork()) {
            event.preventDefault();
        }
    });

    window.addEventListener('pageshow', () => {
        leaving = false;
    });
}

/** Count figures up from zero on page load; the server-rendered text is the final value. */
function initCountUp() {
    if (window.prefersReducedMotion()) {
        return;
    }

    document.querySelectorAll('[data-count-up]').forEach((element) => {
        const text = element.textContent.trim();
        const match = text.match(/^([^\d-]*)(-?[\d,]+(?:\.(\d+))?)(.*)$/);

        if (!match) {
            return;
        }

        const [, prefix, number, decimals = '', suffix] = match;
        const target = parseFloat(number.replace(/,/g, ''));

        if (!Number.isFinite(target) || target === 0) {
            return;
        }

        const format = (value) => prefix + value.toLocaleString('en-US', { minimumFractionDigits: decimals.length, maximumFractionDigits: decimals.length }) + suffix;
        const duration = 700;
        const started = performance.now();

        const step = (now) => {
            const progress = Math.min(1, (now - started) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);

            element.textContent = progress < 1 ? format(target * eased) : text;

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        element.textContent = format(0);
        requestAnimationFrame(step);
    });
}

/** Wrap each word of an element's text in a span so CSS can reveal them one after another. */
function splitIntoWords(element) {
    let index = 0;

    const wrap = (node) => {
        [...node.childNodes].forEach((child) => {
            if (child.nodeType === Node.ELEMENT_NODE) {
                wrap(child);

                return;
            }

            if (child.nodeType !== Node.TEXT_NODE) {
                return;
            }

            const fragment = document.createDocumentFragment();

            child.textContent.split(/(\s+)/).forEach((part) => {
                if (part.trim() === '') {
                    fragment.append(part);

                    return;
                }

                const word = document.createElement('span');
                word.className = 'maanyag-word';
                word.style.setProperty('--i', index++);
                word.textContent = part;
                fragment.append(word);
            });

            child.replaceWith(fragment);
        });
    };

    wrap(element);
}

/**
 * Maanyag's sidebar card: a new line pops in and is spoken word by word (only when it differs from the
 * last page's line), and on fine pointers one pointer "light" drives a spotlight, a gentle tilt and depth.
 */
function initMaanyagCard() {
    const card = document.querySelector('[data-maanyag-sidebar]');

    if (!card) {
        return;
    }

    const reduceMotion = window.prefersReducedMotion();
    const bubble = card.querySelector('[data-maanyag-nudge]');

    if (bubble) {
        const line = bubble.dataset.maanyagLine ?? '';
        let lastLine = null;

        try {
            lastLine = sessionStorage.getItem('maanyag.sidebar.line');
            sessionStorage.setItem('maanyag.sidebar.line', line);
        } catch {
            lastLine = line;
        }

        if (!reduceMotion && line !== lastLine) {
            splitIntoWords(bubble);
            bubble.classList.add('is-new');
        }
    }

    if (reduceMotion || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        return;
    }

    let frame = null;

    card.addEventListener('pointermove', (event) => {
        const rect = card.getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const y = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));

        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            card.classList.add('is-tracking');
            card.style.setProperty('--mx', `${(x * 100).toFixed(1)}%`);
            card.style.setProperty('--my', `${(y * 100).toFixed(1)}%`);
            card.style.setProperty('--tilt-x', `${((x - 0.5) * 3).toFixed(2)}deg`);
            card.style.setProperty('--tilt-y', `${((0.5 - y) * 3).toFixed(2)}deg`);
            card.style.setProperty('--shift-x', `${((x - 0.5) * 2.5).toFixed(1)}px`);
            card.style.setProperty('--shift-y', `${((y - 0.5) * 1.5).toFixed(1)}px`);
        });
    });

    card.addEventListener('pointerleave', () => {
        cancelAnimationFrame(frame);
        card.classList.remove('is-tracking');
        ['--tilt-x', '--tilt-y', '--shift-x', '--shift-y'].forEach((property) => card.style.removeProperty(property));
    });
}

/**
 * Immediate feedback for navigation: a thin progress line that only appears if the next page takes
 * longer than 150ms, so quick page changes never flash it. The browser clears it when the new page loads.
 */
function initNavigationFeedback() {
    const bar = document.createElement('div');
    bar.className = 'nav-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.append(bar);

    let timer = null;
    const start = (delay = 150) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => bar.classList.add('is-loading'), delay);
    };
    // Other handlers (such as confirmation dialogs) may cancel the event, so decide after they have run.
    const startUnlessHandled = (event) => {
        queueMicrotask(() => {
            if (!event.defaultPrevented) {
                start();
            }
        });
    };
    const reset = () => {
        window.clearTimeout(timer);
        bar.classList.remove('is-loading');
    };

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey
            || event.shiftKey || event.altKey || link.target === '_blank' || link.hasAttribute('download')
            || link.origin !== window.location.origin) {
            return;
        }

        const next = new URL(link.href);

        if (next.pathname === window.location.pathname && next.search === window.location.search) {
            return;
        }

        startUnlessHandled(event);
    });

    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement && !event.target.target) {
            startUnlessHandled(event);
        }
    });

    window.addEventListener('pageshow', reset);

    return { start, reset };
}

/**
 * In-page filters, tabs, search and pagination on opted-in pages ([data-soft-nav]) swap only the page
 * content instead of reloading everything: scroll and focus stay put and the back button still works.
 * Anything unexpected (redirects, other pages, external scripts, errors) falls back to a normal page load.
 * A page can mark the parts that dim while loading ([data-soft-busy]; the whole content otherwise) and
 * keep live elements such as charts across the swap ([data-soft-keep] with an id) so they can animate to
 * the new data instead of being rebuilt.
 */
function initSoftNavigation(feedback) {
    if (!document.querySelector('[data-soft-nav]') || !window.fetch || !window.DOMParser) {
        return;
    }

    const regionSelector = '[data-soft-region]';
    let controller = null;

    const isSameDocumentPath = (url) => url.origin === window.location.origin && url.pathname === window.location.pathname;
    const fallback = (url) => window.location.assign(url.href);

    const focusKeyOf = (element) => {
        if (!(element instanceof HTMLElement)) {
            return null;
        }

        if (element instanceof HTMLAnchorElement) {
            const link = new URL(element.href);

            return { selector: `a[href="${link.pathname}${link.search}"], a[href="${element.href}"]` };
        }

        if (element.id) {
            return { selector: `#${CSS.escape(element.id)}`, caret: true };
        }

        if (element instanceof HTMLInputElement && (element.type === 'radio' || element.type === 'checkbox')) {
            return { selector: `[name="${CSS.escape(element.name)}"][value="${CSS.escape(element.value)}"]` };
        }

        if (element.getAttribute('name')) {
            return { selector: `[name="${CSS.escape(element.getAttribute('name'))}"]`, caret: true };
        }

        return null;
    };

    const restoreFocus = (key) => {
        if (!key) {
            return;
        }

        const target = document.querySelector(`${regionSelector} ${key.selector.split(', ').join(`, ${regionSelector} `)}`);

        if (!target) {
            return;
        }

        target.focus({ preventScroll: true });

        if (key.caret && typeof target.setSelectionRange === 'function' && target.value !== undefined) {
            try {
                const end = target.value.length;
                target.setSelectionRange(end, end);
            } catch {
                // Some input types (e.g. number, date) do not support selection.
            }
        }
    };

    const runInlineScripts = (region) => {
        region.querySelectorAll('script:not([type="application/json"])').forEach((original) => {
            const script = document.createElement('script');
            script.textContent = `(() => {\n${original.textContent}\n})();`;
            original.replaceWith(script);
        });
    };

    const swap = (incoming, title, url, push) => {
        const region = document.querySelector(regionSelector);
        // Only keyboard users get their focus put back; after a mouse click a ring around the pill is just noise.
        const focusKey = region.contains(document.activeElement) && document.activeElement.matches(':focus-visible')
            ? focusKeyOf(document.activeElement) : null;

        const content = document.createDocumentFragment();

        content.append(...Array.from(incoming.childNodes, (node) => document.importNode(node, true)));
        content.querySelectorAll('[data-soft-keep][id]').forEach((node) => {
            const live = region.querySelector(`[data-soft-keep]#${CSS.escape(node.id)}`);

            if (live) {
                node.replaceWith(live);
            }
        });
        region.replaceChildren(content);

        // The address first, so the page's own scripts read the new one.
        if (push) {
            window.history.pushState({ soft: true }, '', url.href);
        }

        runInlineScripts(region);

        // The sidebar logo reloads "this page", which is now the swapped-in address.
        document.querySelectorAll('[data-logo-refresh]').forEach((link) => {
            link.href = window.location.href;
        });
        document.title = title;
        document.documentElement.setAttribute('data-soft-swapped', '');
        initToasts();
        refreshConfirmations();
        restoreFocus(focusKey);
    };

    const load = async (url, { push }) => {
        controller?.abort();
        controller = new AbortController();
        const current = controller;
        const region = document.querySelector(regionSelector);
        const busyParts = region.querySelectorAll('[data-soft-busy]');
        const busy = busyParts.length > 0 ? Array.from(busyParts) : [region];
        const busyTimer = window.setTimeout(() => busy.forEach((part) => part.setAttribute('aria-busy', 'true')), 120);

        // The page-load bar would make an in-place swap feel like a reload, so it waits for slow responses only.
        feedback.start(600);

        try {
            const response = await fetch(url.href, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: current.signal,
            });
            const finalUrl = new URL(response.url);

            if (!response.ok || !(response.headers.get('content-type') ?? '').includes('text/html') || !isSameDocumentPath(finalUrl)) {
                fallback(url);

                return;
            }

            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const incoming = doc.querySelector(regionSelector);

            if (!incoming || !doc.querySelector('[data-soft-nav]') || incoming.querySelector('script[src]')) {
                fallback(url);

                return;
            }

            swap(incoming, doc.title, finalUrl, push);
        } catch (error) {
            if (error?.name !== 'AbortError') {
                fallback(url);
            }
        } finally {
            window.clearTimeout(busyTimer);

            if (current === controller) {
                busy.forEach((part) => part.removeAttribute('aria-busy'));
                feedback.reset();
            }
        }
    };

    /**
     * Filter pills and tabs light up the moment they are clicked, exactly like the Reports tabs,
     * and the page content follows once it arrives. The swap below renders the same final state.
     */
    const activatePill = (link) => {
        const group = link.parentElement;
        const current = group?.querySelector(':scope > a.bg-rose-600');

        if (!current || current === link || !link.classList.contains('transition') || !current.classList.contains('transition')) {
            return;
        }

        const [onClass, offClass] = [current.className, link.className];
        link.className = onClass;
        current.className = offClass;
    };

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-soft')
            || !link.closest(regionSelector)) {
            return;
        }

        const url = new URL(link.href);

        if (!isSameDocumentPath(url) || (url.hash !== '' && url.search === window.location.search)) {
            return;
        }

        event.preventDefault();
        activatePill(link);
        load(url, { push: true });
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.closest(regionSelector)
            || (form.getAttribute('method') ?? 'get').toLowerCase() !== 'get' || form.target || form.hasAttribute('data-no-soft')) {
            return;
        }

        const url = new URL(form.action || window.location.href, window.location.href);

        if (!isSameDocumentPath(url)) {
            return;
        }

        const params = new URLSearchParams(new FormData(form));

        if (event.submitter?.name) {
            params.set(event.submitter.name, event.submitter.value);
        }

        url.search = params.toString();
        event.preventDefault();
        load(url, { push: true });
    });

    window.addEventListener('popstate', () => load(new URL(window.location.href), { push: false }));
}

/**
 * A compact list row on phones can stand in for a button the wide table already has ([data-press-for]
 * names its id), so the same window opens with the same data and nothing is copied.
 */
function initPressFor() {
    document.addEventListener('click', (event) => {
        const row = event.target instanceof Element ? event.target.closest('[data-press-for]') : null;

        if (row) {
            document.getElementById(row.dataset.pressFor)?.click();
        }
    });
}

/**
 * Phone submit bars (x-phone-submit-bar) stand in for a long form's real button: pressing the bar presses
 * that button, so validation, confirmations and the button's own rules all still apply.
 */
function initPhoneSubmitBars() {
    document.querySelectorAll('[data-phone-submit]').forEach((bar) => {
        const realButton = document.querySelector(bar.dataset.phoneSubmit);
        const press = bar.querySelector('[data-phone-submit-press]');

        if (!realButton || !press) {
            bar.remove();

            return;
        }

        const source = bar.dataset.phoneSubmitTotal ? document.querySelector(bar.dataset.phoneSubmitTotal) : null;
        const figure = bar.querySelector('[data-phone-submit-figure]');
        const sync = () => {
            press.disabled = realButton.disabled;

            if (source && figure) {
                figure.textContent = source.textContent.trim();
            }
        };

        sync();
        new MutationObserver(sync).observe(realButton, { attributes: true, attributeFilter: ['disabled'] });

        if (source) {
            new MutationObserver(sync).observe(source, { childList: true, characterData: true, subtree: true });
        }

        press.addEventListener('click', () => realButton.click());

        // Step aside while the real button is on screen, so the same action never shows twice.
        new IntersectionObserver(([entry]) => {
            bar.classList.toggle('is-away', entry.isIntersecting);
        }).observe(realButton);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initPressFor();
    initPhoneSubmitBars();
    initSoftNavigation(initNavigationFeedback());
    initToasts();
    initConfirmations();
    initUnsavedGuard();
    initCountUp();
    initMaanyagCard();
});
