import { patchChildren } from './patch';

/**
 * Progressive enhancement for shared UI: auto-dismissing toasts and a styled
 * confirmation dialog for forms marked with data-confirm. Without JavaScript the
 * toast simply stays on screen and the original onsubmit confirm() still runs.
 */

function initToasts() {
    document.querySelectorAll('[data-toast]:not([data-toast-ready])').forEach((toast) => {
        toast.dataset.toastReady = '';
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

        // data-confirm-choice names a setting that needs the question only when it is turned on or changed.
        const choice = form.dataset.confirmChoice;

        if (choice && ['off', form.dataset.confirmSaved].includes(new FormData(form).get(choice))) {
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
            // Paging a list on this page changes only the list; the form stays as it is.
            || link.matches('[data-soft-nav] nav[role="navigation"] a')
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

            // A download starts like a page change, but this page and its unsaved work stay.
            if (event.target.hasAttribute('data-download')) {
                window.setTimeout(() => { leaving = false; }, 8000);
            }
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

/** The glide on screen now, so a quick second pick starts clean instead of on top of it. */
let runningGlide = [];

/**
 * Glide the highlight from the item that had it to the one just picked; call it once the pick shows. Every item
 * on the way paints only its own part of the highlight, together with its own word in the picked colour, so each
 * letter stays readable while the edge crosses it. Only paint moves: the items keep their classes, so the page
 * patching after a filter still sees them as unchanged.
 */
function glideHighlight(from, to) {
    if (!from || !to || from === to || window.prefersReducedMotion() || typeof to.animate !== 'function') {
        return;
    }

    const [start, end] = [from.getBoundingClientRect(), to.getBoundingClientRect()];

    // Hidden, or wrapped onto another line: a straight glide would look wrong there.
    if (start.width === 0 || end.width === 0 || Math.abs(start.top - end.top) > 4) {
        return;
    }

    runningGlide.forEach((animation) => animation.cancel());
    [from, to].forEach((item) => item.getAnimations().forEach((animation) => animation instanceof CSSTransition && animation.finish()));

    let group = from.parentElement;

    while (!group.contains(to)) {
        group = group.parentElement;
    }

    // The items are the ones app.css gives a highlight layer.
    const items = [...group.querySelectorAll(from.localName)]
        .filter((item) => getComputedStyle(item, '::before').content === '""')
        .map((item) => ({ item, box: item.getBoundingClientRect() }))
        .filter(({ box }) => box.width > 0 && Math.abs(box.top - end.top) <= 4);

    const read = (item) => {
        const { backgroundColor, borderColor, color } = getComputedStyle(item);

        return { backgroundColor, borderColor, color };
    };
    const [picked, plain] = [read(to), read(from)];
    const timing = { duration: 280, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' };
    const radius = Math.min(parseFloat(getComputedStyle(to).borderTopLeftRadius) || 0, end.height / 2);

    runningGlide = items.flatMap(({ item, box }, index) => {
        // The layer covers the item's border too, or a pale ring shows around the highlight. Not clientLeft: that rounds.
        const border = parseFloat(getComputedStyle(item).borderLeftWidth) || 0;
        // Each part also fills half the gap to the next item, so the highlight crosses in one piece (half a pixel
        // over, or a hairline shows where two parts meet).
        const before = index > 0 ? Math.max(0, box.left - items[index - 1].box.right) / 2 : 0;
        const after = index < items.length - 1 ? Math.max(0, items[index + 1].box.left - box.right) / 2 + 0.5 : 0;
        const windowAt = (rect) => `inset(0 ${box.right + after - rect.right}px 0 ${rect.left - box.left + before}px round ${radius}px)`;

        // Icons cannot be copied into the layer: there it slides under them instead.
        const word = item.querySelector(':scope > :not(input)') ? null : item.textContent.trim().replace(/\s+/g, ' ');
        const layer = {
            opacity: 1,
            zIndex: word ? 1 : -1,
            top: `${-border}px`,
            bottom: `${-border}px`,
            left: `${-border - before}px`,
            width: `${before + box.width + after}px`,
            paddingLeft: `${before}px`,
            paddingRight: `${after}px`,
            backgroundColor: picked.backgroundColor,
            color: picked.color,
            borderRadius: '0px',
        };
        const glide = [item.animate([{ ...layer, clipPath: windowAt(start) }, { ...layer, clipPath: windowAt(end) }], { ...timing, pseudoElement: '::before' })];

        if (word) {
            glide.push(item.animate([{ '--glide-word': JSON.stringify(word) }, { '--glide-word': JSON.stringify(word) }], timing));
        }

        if (item === to) {
            // Until the highlight has settled, the picked item itself still looks like the others.
            const waiting = { backgroundColor: plain.backgroundColor, borderColor: plain.borderColor, ...(word ? { color: plain.color } : {}) };
            glide.push(item.animate([waiting, waiting], timing));
            glide.push(item.animate([{ boxShadow: 'none', offset: 0 }, { boxShadow: 'none', offset: 0.7 }, { offset: 1 }], timing));
        }

        return glide;
    });
}

window.glideHighlight = glideHighlight;

/** Short choices built from radio buttons (Settings, the report period, the sale type) glide the same way. */
function initRadioGlide() {
    const highlightOf = (radio) => (radio.classList.contains('peer') ? radio.nextElementSibling : radio.closest('label'));
    const groupOf = (radio) => `${radio.form?.id ?? ''}:${radio.name}`;
    const current = new Map();

    document.querySelectorAll('input[type="radio"].sr-only:checked').forEach((radio) => current.set(groupOf(radio), radio));
    document.addEventListener('change', (event) => {
        const radio = event.target;

        if (radio instanceof HTMLInputElement && radio.type === 'radio' && radio.classList.contains('sr-only')) {
            const previous = current.get(groupOf(radio));
            current.set(groupOf(radio), radio);

            if (previous?.isConnected) {
                glideHighlight(highlightOf(previous), highlightOf(radio));
            }
        }
    }, true);
}

/** Bring the row that was just saved into view, and leave the page alone when it already is. */
function initJustSaved() {
    const row = Array.from(document.querySelectorAll('[data-just-saved]')).find((element) => element.offsetParent !== null);

    row?.scrollIntoView({ block: 'nearest', behavior: window.prefersReducedMotion() ? 'auto' : 'smooth' });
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
        if (event.target instanceof HTMLFormElement && !event.target.target && !event.target.hasAttribute('data-download')) {
            startUnlessHandled(event);
        }
    });

    window.addEventListener('pageshow', reset);

    return { start, reset };
}

/**
 * A page that takes longer than 300ms shows its own outline (components/page-skeletons.blade.php) over the content
 * area, and a menu item lights up the moment it is pressed. The page underneath stays as it is, so everything can
 * be taken back when the visit is stopped, fails, or the person comes back with the Back button.
 */
function initPageSkeleton() {
    const main = document.getElementById('main-content');
    const barTitle = document.querySelector('[data-bar-title]');
    const pages = Array.from(document.querySelectorAll('template[data-page-skeleton]')).flatMap((template) => JSON.parse(template.dataset.pages)
        .map(({ pattern, title }) => ({ template, title, pattern: new RegExp(pattern) })));

    if (!main || pages.length === 0) {
        return;
    }

    let timer = null;
    let layer = null;
    let undoHighlight = null;
    /** The menu item the highlight was moved to, and whether that is only a press so far. */
    let highlighted = null;
    let pressed = null;
    let oldBarTitle = null;

    const reset = () => {
        window.clearTimeout(timer);
        layer?.remove();
        layer = null;
        undoHighlight?.();
        undoHighlight = null;
        highlighted = null;
        pressed = null;

        if (oldBarTitle !== null) {
            barTitle.innerHTML = oldBarTitle;
            oldBarTitle = null;
        }
    };

    const show = ({ template, title }) => {
        const area = main.getBoundingClientRect();
        const bar = document.querySelector('[data-app-bar]')?.getBoundingClientRect();
        const shape = template.dataset.pageSkeleton;
        const isChat = shape === 'chat';

        layer = document.createElement('div');
        layer.className = 'page-skeleton';
        layer.style.insetInlineStart = `${Math.max(0, area.left)}px`;
        layer.style.width = `${area.width}px`;
        layer.style.top = `${Math.max(0, bar?.bottom ?? 0)}px`;

        const page = document.createElement('div');
        page.className = isChat ? 'mx-auto h-full max-w-7xl sm:px-8 sm:py-5 lg:px-6 lg:py-8 xl:px-10' : 'mx-auto max-w-7xl px-4 py-5 sm:px-8 lg:px-6 lg:py-8 xl:px-10';
        // Short laptop screens: the pages that fit the screen start higher (main[data-fit] in app.css).
        page.classList.toggle('is-fit', !isChat && shape !== 'dashboard');
        page.setAttribute('aria-hidden', 'true');
        page.append(template.content.cloneNode(true));
        page.querySelector('[data-skeleton-title]')?.append(title);

        const status = document.createElement('p');
        status.className = 'sr-only';
        status.setAttribute('role', 'status');
        layer.append(page, status);
        document.body.append(layer);
        status.textContent = title === '' ? 'Loading page' : `Loading ${title}`;

        if (barTitle) {
            oldBarTitle = barTitle.innerHTML;
            barTitle.textContent = title;
        }

        // On phones the open menu would cover it.
        if (document.querySelector('[data-sidebar-open]')?.getAttribute('aria-expanded') === 'true') {
            document.querySelector('[data-sidebar-close]')?.click();
        }
    };

    /** Move the highlight of the menu to another item. It slides from where it is seen now, also halfway a slide. */
    const slide = (pill, from, to) => {
        const start = pill.getBoundingClientRect();
        pill.getAnimations().forEach((animation) => animation.cancel());
        const [fromIcon, toIcon] = [from, to].map((item) => item.querySelector(':scope > span:not([data-nav-pill], .rail-label)'));
        [from.className, to.className] = [to.className, from.className];
        [fromIcon.className, toIcon.className] = [toIcon.className, fromIcon.className];
        from.removeAttribute('aria-current');
        to.setAttribute('aria-current', 'page');
        to.prepend(pill);

        if (window.prefersReducedMotion()) {
            return;
        }

        // Most of the way in the first few frames: the page may change any moment, and a slide cut in half stutters.
        const timing = { duration: 180, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' };
        pill.animate([{ translate: `0 ${start.top - pill.getBoundingClientRect().top}px` }, { translate: '0 0' }], timing);
        // Under the other items while it passes them, so it never covers their names.
        to.animate([{ zIndex: -1 }, { zIndex: -1 }], timing);
        to.closest('.sidebar-nav').animate([{ isolation: 'isolate' }, { isolation: 'isolate' }], timing);
    };

    const highlight = (link) => {
        const current = document.querySelector('.sidebar-nav a[aria-current="page"]');
        const pill = current?.querySelector('[data-nav-pill]');

        if (!link.matches('.sidebar-nav a') || link === current || !pill) {
            return;
        }

        slide(pill, current, link);
        highlighted = link;
        undoHighlight = () => slide(pill, link, current);
    };

    // With a mouse the highlight leaves on the press, so it has arrived by the time the page changes.
    document.addEventListener('pointerdown', (event) => {
        const link = event.target instanceof Element ? event.target.closest('.sidebar-nav a[href]') : null;

        if (!link || event.pointerType !== 'mouse' || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        reset();
        highlight(link);
        pressed = highlighted;
    });
    // Let go somewhere else, or dragged away: nothing was chosen. A click comes before the timer.
    ['pointerup', 'pointercancel'].forEach((type) => document.addEventListener(type, () => window.setTimeout(() => pressed && reset())));

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || link.target === '_blank' || link.hasAttribute('download') || link.origin !== window.location.origin) {
            return;
        }

        // Chosen: the press no longer takes itself back.
        pressed = null;
        const next = new URL(link.href);
        const page = pages.find(({ pattern }) => pattern.test(next.pathname));

        if (!page || (next.hash !== '' && next.pathname === window.location.pathname && next.search === window.location.search)) {
            return;
        }

        // After every other handler, which may keep the person here (unsaved work, a filter on this page).
        window.setTimeout(() => {
            const isShown = highlighted === link;

            if (event.defaultPrevented || !isShown) {
                reset();
            }

            if (event.defaultPrevented) {
                return;
            }

            if (!isShown) {
                highlight(link);
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(() => show(page), 300);
        });
    });

    // The browser is about to photograph this page for the change to the next. The slide is completed first: the
    // photo can lag behind what is on screen, and the highlight would hop back before going on.
    window.addEventListener('pageswap', () => {
        document.querySelector('[data-nav-pill]')?.getAnimations().forEach((slide) => slide.finish());
    });
    window.addEventListener('pageshow', reset);
    // The visit was stopped, or turned out to be a file.
    window.navigation?.addEventListener('navigateerror', reset);
    document.addEventListener('keydown', (event) => event.key === 'Escape' && layer && reset());
}

/**
 * In-page filters, tabs, search and pagination on opted-in pages ([data-soft-nav]) change only what is
 * different (see patch.js) instead of reloading everything: the rest of the page, the scroll position and
 * the focus stay put, and the back button still works. Pointing at a filter already starts loading it, and
 * the search box searches while the Owner types.
 * Anything unexpected (redirects, other pages, external scripts, errors) falls back to a normal page load.
 * A page can mark the parts that dim when loading is slow ([data-soft-busy]; what follows the filters otherwise) and
 * keep live elements such as charts across the swap ([data-soft-keep] with an id) so they can animate to
 * the new data instead of being rebuilt.
 */
function initSoftNavigation(feedback) {
    if (!document.querySelector('[data-soft-nav]') || !window.fetch || !window.DOMParser) {
        return;
    }

    const regionSelector = '[data-soft-region]';
    let controller = null;

    // A page whose address ends in the chosen item (/receipt-generation/12) names its base path in data-soft-nav.
    const basePath = document.querySelector('[data-soft-nav]').dataset.softNav;
    const isOnBasePath = (path) => basePath.startsWith('/') && (path === basePath || (path.startsWith(`${basePath}/`) && !path.slice(basePath.length + 1).includes('/')));
    const isSameDocumentPath = (url) => url.origin === window.location.origin
        && (url.pathname === window.location.pathname || (isOnBasePath(url.pathname) && isOnBasePath(window.location.pathname)));
    // Leaving the page interrupts a request that is still running; that must not pull the Owner back here.
    let leftAt = -Infinity;
    window.addEventListener('beforeunload', () => { leftAt = performance.now(); });
    const fallback = (url) => {
        if (performance.now() - leftAt > 3000) {
            window.location.assign(url.href);
        }
    };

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
        // Listeners these scripts added for the previous content go first, so nothing answers twice.
        window.pageListeners?.begin();
        region.querySelectorAll('script:not([type="application/json"], [data-soft-once])').forEach((original) => {
            const script = document.createElement('script');
            script.textContent = `(() => {\n${original.textContent}\n})();`;
            original.replaceWith(script);
        });
        window.pageListeners?.end();
    };

    const swap = (incoming, title, url, history) => {
        const region = document.querySelector(regionSelector);
        // Only keyboard users get their focus put back; after a mouse click a ring around the pill is just noise.
        const focusKey = region.contains(document.activeElement) && document.activeElement.matches(':focus-visible')
            ? focusKeyOf(document.activeElement) : null;

        // The styled confirmation already removed this on the live page, so an unchanged row still compares as equal.
        incoming.querySelectorAll('form[data-confirm]').forEach((form) => form.removeAttribute('onsubmit'));
        region.querySelectorAll('[aria-busy]').forEach((part) => part.removeAttribute('aria-busy'));
        patchChildren(region, incoming, (id) => region.querySelector(`[data-soft-keep]#${CSS.escape(id)}`));

        // While typing, the box is ahead of the page; after a filter or Back it shows what the list was searched by.
        if (history !== 'typing') {
            region.querySelectorAll('form[method="GET"] input[type="search"]').forEach((field) => {
                field.value = field.getAttribute('value') ?? '';
            });
        }

        // The address first, so the page's own scripts read the new one.
        if (history === 'push') {
            window.history.pushState({ soft: true }, '', url.href);
        } else if (history === 'typing') {
            // One step back leaves the search, not every letter of it.
            window.history[window.history.state?.typing ? 'replaceState' : 'pushState']({ soft: true, typing: true }, '', url.href);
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

        if (!region.contains(document.activeElement)) {
            restoreFocus(focusKey);
        }
    };

    /** Pages asked for a moment ago, because the pointer was already on their link. */
    const prepared = new Map();
    const preparedForMs = 8000;

    const request = async (url, signal) => {
        const response = await fetch(url.href, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            signal,
        });

        return { ok: response.ok, url: new URL(response.url), type: response.headers.get('content-type') ?? '', text: await response.text() };
    };

    const prepare = (url) => {
        const known = prepared.get(url.href);

        if (known && performance.now() - known.at < preparedForMs) {
            return;
        }

        const page = request(url);
        // A failed early request is simply made again on the click.
        page.catch(() => prepared.delete(url.href));
        prepared.set(url.href, { at: performance.now(), page });
    };

    const takePrepared = (url) => {
        const known = prepared.get(url.href);
        prepared.delete(url.href);

        return known && performance.now() - known.at < preparedForMs ? known.page : null;
    };

    const slowParts = (region) => {
        const marked = region.querySelectorAll('[data-soft-busy]');

        return Array.from(marked.length > 0 ? marked : region.querySelectorAll('form[method="GET"] ~ *'));
    };

    let typingTimer = null;

    const load = async (url, { history = null } = {}) => {
        window.clearTimeout(typingTimer);
        controller?.abort();
        controller = new AbortController();
        const current = controller;
        const busyTimer = window.setTimeout(() => {
            slowParts(document.querySelector(regionSelector)).forEach((part) => part.setAttribute('aria-busy', 'true'));
        }, 350);

        // The page-load bar would make an in-place change feel like a reload, so it waits for slow responses only.
        feedback.start(800);

        try {
            const page = await (takePrepared(url)?.catch(() => request(url, current.signal)) ?? request(url, current.signal));

            if (current !== controller) {
                return false;
            }

            if (!page.ok || !page.type.includes('text/html') || !isSameDocumentPath(page.url)) {
                fallback(url);

                return false;
            }

            const doc = new DOMParser().parseFromString(page.text, 'text/html');
            const incoming = doc.querySelector(regionSelector);

            if (!incoming || !doc.querySelector('[data-soft-nav]') || incoming.querySelector('script[src]')) {
                fallback(url);

                return false;
            }

            swap(incoming, doc.title, page.url, history);

            return true;
        } catch (error) {
            if (error?.name !== 'AbortError') {
                fallback(url);
            }

            return false;
        } finally {
            window.clearTimeout(busyTimer);

            if (current === controller) {
                document.querySelectorAll(`${regionSelector} [aria-busy]`).forEach((part) => part.removeAttribute('aria-busy'));
                feedback.reset();
            }
        }
    };

    /**
     * Filter pills and tabs light up the moment they are clicked, exactly like the Reports tabs,
     * and the page content follows once it arrives. The swap below renders the same final state.
     */
    const activatePill = (link) => {
        // A smaller link in the same row (Cancelled on Unpaid sales) has its own look, so it waits for the page.
        const pills = [...link.parentElement.querySelectorAll(':scope > a.transition')].filter((pill) => pill.offsetHeight === link.offsetHeight);
        const lit = pills.filter((pill) => pill.classList.contains('bg-rose-600'));
        const unlit = pills.find((pill) => !lit.includes(pill));

        if (lit.length === 0 || !unlit || !pills.includes(link)) {
            return;
        }

        const isLit = lit.includes(link);
        const [onClass, offClass] = [lit[0].className, unlit.className];
        link.className = onClass;

        // A date range on top of another filter lights up beside it: both are on.
        if (link.hasAttribute('data-adds-filter')) {
            return;
        }

        lit.filter((pill) => pill !== link).forEach((pill) => { pill.className = offClass; });

        if (!isLit) {
            glideHighlight(lit[0], link);
        }
    };

    /** The address a link in the content leads to when it only changes this same page, otherwise null. */
    const inPageUrl = (target) => {
        const link = target instanceof Element ? target.closest('a[href]') : null;

        if (!link || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-soft') || !link.closest(regionSelector)) {
            return null;
        }

        const url = new URL(link.href);

        return isSameDocumentPath(url) && !(url.hash !== '' && url.search === window.location.search) ? url : null;
    };

    let hoverTimer = null;
    const prepareFrom = (event, delay) => {
        const url = inPageUrl(event.target);
        window.clearTimeout(hoverTimer);

        if (url && url.href !== window.location.href) {
            hoverTimer = window.setTimeout(() => prepare(url), delay);
        }
    };

    // Resting on a filter, or pressing it, is enough to start loading it.
    document.addEventListener('pointerover', (event) => event.pointerType === 'mouse' && prepareFrom(event, 70));
    document.addEventListener('pointerdown', (event) => event.button === 0 && prepareFrom(event, 0));

    document.addEventListener('click', async (event) => {
        const url = event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            ? null : inPageUrl(event.target);

        if (!url) {
            return;
        }

        const link = event.target.closest('a[href]');
        const pagedList = link.closest('nav[role="navigation"]')?.closest('section');
        event.preventDefault();
        window.clearTimeout(hoverTimer);
        activatePill(link);

        // A new page of a list is read from its top.
        if (await load(url, { history: 'push' }) && pagedList?.isConnected && pagedList.getBoundingClientRect().top < 0) {
            window.scrollTo({ top: window.scrollY + pagedList.getBoundingClientRect().top - 80, behavior: window.prefersReducedMotion() ? 'auto' : 'smooth' });
        }
    });

    const filterUrl = (form, submitter = null) => {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        const params = new URLSearchParams(new FormData(form));

        if (submitter?.name) {
            params.set(submitter.name, submitter.value);
        }

        url.search = params.toString();

        return url;
    };

    const isFilterForm = (form) => form instanceof HTMLFormElement && form.closest(regionSelector)
        && (form.getAttribute('method') ?? 'get').toLowerCase() === 'get' && !form.target && !form.hasAttribute('data-no-soft')
        && isSameDocumentPath(new URL(form.getAttribute('action') || window.location.href, window.location.href));

    // Search while typing; the Search button and Enter still work and do not wait.
    document.addEventListener('input', (event) => {
        const field = event.target;

        if (!(field instanceof HTMLInputElement) || field.type !== 'search' || event.isComposing || !isFilterForm(field.form)) {
            return;
        }

        window.clearTimeout(typingTimer);
        typingTimer = window.setTimeout(() => load(filterUrl(field.form), { history: 'typing' }), 300);
    });

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented || !isFilterForm(event.target)) {
            return;
        }

        event.preventDefault();
        load(filterUrl(event.target, event.submitter), { history: 'push' });
    });

    window.addEventListener('popstate', () => load(new URL(window.location.href)));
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

/**
 * Logs out a page nobody uses, for the shared store computer. The server ends an idle session after the same time
 * (config/session.php), so this only warns first and leaves a clean Login page behind. Moving, typing and scrolling
 * count, in any tab of the system; while the question is open, only an answer does.
 */
function initIdleLogout() {
    const dialog = document.querySelector('dialog[data-idle-logout]');

    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    const limit = Number(dialog.dataset.limit) * 1000;
    const warnFor = Math.min(120000, limit / 2);
    const touchEvery = Math.min(60000, limit / 4);
    const time = dialog.querySelector('[data-idle-time]');
    const title = document.title;
    let lastActive = Date.now();
    let lastTouch = Date.now();
    let touchTimer = null;
    let leaving = false;

    const remember = () => {
        lastActive = Date.now();

        try {
            localStorage.setItem('wm.active', String(lastActive));
        } catch {
            // Without storage each tab keeps its own time.
        }
    };
    const idleFor = () => {
        let shared = 0;

        try {
            shared = Number(localStorage.getItem('wm.active')) || 0;
        } catch {
            shared = 0;
        }

        return Date.now() - Math.max(lastActive, Math.min(shared, Date.now()));
    };

    const leave = async (timedOut) => {
        if (leaving) {
            return;
        }

        leaving = true;
        hasUnsavedWork = () => false;

        try {
            await fetch(dialog.dataset.logout, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': dialog.dataset.token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: AbortSignal.timeout(5000),
            });
        } catch {
            // Offline or already ended: the server ends the session by itself.
        }

        window.location.replace(dialog.dataset.login + (timedOut ? '?timeout=1' : ''));
    };

    const touch = async () => {
        window.clearTimeout(touchTimer);
        touchTimer = null;
        lastTouch = Date.now();

        try {
            const response = await fetch(dialog.dataset.touch, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });

            if (response.status === 401) {
                leave(true);
            }
        } catch {
            // Offline for a moment; the next activity tries again.
        }
    };

    const check = () => {
        const left = limit - idleFor();

        if (left <= 0) {
            leave(true);
        } else if (left <= warnFor) {
            const seconds = Math.ceil(left / 1000);
            time.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

            if (!dialog.open) {
                dialog.showModal();
                document.title = 'Still there?';
            }
        } else if (dialog.open) {
            dialog.close();
        }
    };

    const stay = () => {
        remember();
        dialog.close();
        touch();
    };

    const active = () => {
        if (leaving || dialog.open || Date.now() - lastActive < 1000) {
            return;
        }

        // A laptop that was asleep past the limit wakes up here first.
        if (idleFor() >= limit - warnFor) {
            check();
            return;
        }

        remember();
        touchTimer ??= window.setTimeout(touch, Math.max(0, lastTouch + touchEvery - Date.now()));
    };

    remember();
    // "input" is for words that arrive without a key press, such as voice typing.
    ['pointerdown', 'pointermove', 'keydown', 'input', 'wheel', 'touchmove'].forEach((type) => document.addEventListener(type, active, { capture: true, passive: true }));
    dialog.querySelector('[data-idle-stay]').addEventListener('click', stay);
    dialog.querySelector('[data-idle-leave]').addEventListener('click', () => leave(false));
    dialog.addEventListener('close', () => { document.title = title; });
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        stay();
    });

    // Saving a form refreshes the session by itself; a touch at the same moment could lose its message.
    document.addEventListener('submit', () => {
        window.clearTimeout(touchTimer);
        touchTimer = null;
        lastTouch = Date.now();
    });

    window.setInterval(check, 1000);
    window.addEventListener('focus', check);
    window.addEventListener('pageshow', check);
    document.addEventListener('visibilitychange', check);
}

document.addEventListener('DOMContentLoaded', () => {
    initIdleLogout();
    initPressFor();
    initPhoneSubmitBars();
    initSoftNavigation(initNavigationFeedback());
    initPageSkeleton();
    initToasts();
    initConfirmations();
    initUnsavedGuard();
    initCountUp();
    initRadioGlide();
    initJustSaved();
    initMaanyagCard();
});
