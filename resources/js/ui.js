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

/**
 * Ctrl+K / Cmd+K quick-jump palette for the Store Owner: filter pages and common
 * actions by typing; with no match, send the text to Maanyag instead.
 */
function initCommandPalette() {
    const source = document.getElementById('command-palette-data');

    if (!source || typeof HTMLDialogElement === 'undefined') {
        return;
    }

    const { items, assistant } = JSON.parse(source.textContent);
    const dialog = document.createElement('dialog');

    dialog.className = 'm-auto w-[min(36rem,calc(100vw-2rem))] max-w-none overflow-hidden rounded-3xl border border-rose-100 bg-surface p-0 shadow-pop backdrop:bg-slate-950/40 backdrop:backdrop-blur-sm';
    dialog.setAttribute('aria-label', 'Quick jump');
    dialog.innerHTML = `
        <div class="flex items-center gap-3 border-b border-rose-100 px-5 py-4">
            <svg class="h-5 w-5 shrink-0 text-rose-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            <input data-palette-input class="min-w-0 flex-1 bg-transparent text-base font-medium text-slate-900 placeholder:text-slate-400 focus:outline-none" type="text" placeholder="Jump to a page, an action, or ask Maanyag..." aria-label="Search pages and actions" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="command-palette-list">
            <kbd class="rounded-lg border border-rose-200 bg-rose-50 px-2 py-0.5 text-xs font-bold text-rose-700">Esc</kbd>
        </div>
        <ul id="command-palette-list" data-palette-list class="max-h-[min(24rem,60vh)] overflow-y-auto p-2" role="listbox"></ul>
        <p class="border-t border-rose-100 bg-rose-50/50 px-5 py-2.5 text-xs font-medium text-slate-500">↑ ↓ to move · Enter to open · Ctrl K to toggle</p>`;
    document.body.appendChild(dialog);

    const input = dialog.querySelector('[data-palette-input]');
    const list = dialog.querySelector('[data-palette-list]');
    let results = [];
    let active = 0;

    const render = () => {
        const query = input.value.trim().toLowerCase();

        results = items.filter((item) => query === '' || item.label.toLowerCase().includes(query) || item.group.toLowerCase().includes(query));

        if (query !== '') {
            results.push({ group: 'Maanyag', label: `Ask Maanyag: “${input.value.trim()}”`, url: `${assistant}?draft=${encodeURIComponent(input.value.trim())}` });
        }

        active = Math.min(active, results.length - 1);
        list.replaceChildren();

        let group = null;

        results.forEach((item, index) => {
            if (item.group !== group) {
                group = item.group;
                const heading = document.createElement('li');

                heading.className = 'px-3 pb-1 pt-3 text-[11px] font-bold uppercase tracking-wider text-slate-400';
                heading.setAttribute('role', 'presentation');
                heading.textContent = group;
                list.appendChild(heading);
            }

            const option = document.createElement('li');
            const link = document.createElement('a');

            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', index === active ? 'true' : 'false');
            link.href = item.url;
            link.tabIndex = -1;
            link.className = `flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition ${index === active ? 'bg-rose-600 text-white' : 'text-slate-700 hover:bg-rose-50'}`;
            link.textContent = item.label;
            link.addEventListener('mousemove', () => {
                if (active !== index) {
                    active = index;
                    render();
                }
            });
            option.appendChild(link);
            list.appendChild(option);
        });

        list.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
    };

    const open = () => {
        input.value = '';
        active = 0;
        render();
        dialog.showModal();
        input.focus();
    };

    input.addEventListener('input', () => {
        active = 0;
        render();
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + results.length) % Math.max(results.length, 1);
            render();
        } else if (event.key === 'Enter' && results[active]) {
            event.preventDefault();
            window.location.href = results[active].url;
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            dialog.open ? dialog.close() : open();
        }
    });

    document.querySelectorAll('[data-command-palette-open]').forEach((button) => button.addEventListener('click', open));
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
    const start = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => bar.classList.add('is-loading'), 150);
    };
    // Other handlers (confirmation dialogs, palettes) may cancel the event, so decide after they have run.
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

        region.replaceChildren(...Array.from(incoming.childNodes, (node) => document.importNode(node, true)));

        // The address first, so the page's own scripts read the new one.
        if (push) {
            window.history.pushState({ soft: true }, '', url.href);
        }

        runInlineScripts(region);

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
        const busyTimer = window.setTimeout(() => region.setAttribute('aria-busy', 'true'), 120);

        feedback.start();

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
                region.removeAttribute('aria-busy');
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

document.addEventListener('DOMContentLoaded', () => {
    initSoftNavigation(initNavigationFeedback());
    initToasts();
    initConfirmations();
    initUnsavedGuard();
    initCommandPalette();
    initCountUp();
    initMaanyagCard();
});
