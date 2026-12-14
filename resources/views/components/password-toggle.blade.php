{{-- Show/hide button for password fields. Inline on purpose: it works on the auth pages, which do not load the Vite JS bundle. --}}
<script>
    (() => {
        const eye = '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
        const eyeOff = '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M1 1l22 22"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/></svg>';

        document.querySelectorAll('input[type="password"]').forEach((input) => {
            if (input.closest('[data-password-field]')) {
                return;
            }

            const wrapper = document.createElement('div');
            const button = document.createElement('button');

            wrapper.className = 'relative';
            wrapper.setAttribute('data-password-field', '');
            input.classList.add('pr-12');
            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);

            button.type = 'button';
            button.className = 'absolute right-1.5 top-0 flex w-10 items-center justify-center rounded-xl text-slate-500 transition hover:text-rose-700';
            button.innerHTML = eye;
            button.setAttribute('aria-label', 'Show password');
            button.setAttribute('aria-pressed', 'false');
            wrapper.appendChild(button);

            // Follow the field, because it can start hidden or change size later.
            const place = () => {
                button.style.top = input.offsetTop + 'px';
                button.style.height = input.offsetHeight + 'px';
            };

            place();
            new ResizeObserver(place).observe(input);

            button.addEventListener('click', () => {
                const show = input.type === 'password';

                input.type = show ? 'text' : 'password';
                button.innerHTML = show ? eyeOff : eye;
                button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                button.setAttribute('aria-pressed', show ? 'true' : 'false');
            });
        });

        const addNote = (input) => {
            const note = document.createElement('div');

            note.className = 'mt-2 hidden';
            note.setAttribute('aria-live', 'polite');
            (input.closest('[data-password-field]') ?? input).insertAdjacentElement('afterend', note);

            return note;
        };

        document.querySelectorAll('input[data-password-strength]').forEach((input) => {
            const note = addNote(input);
            const levels = [
                ['Too short', 'bg-rose-500', 'text-rose-700', 'Use at least 10 characters.'],
                ['Weak', 'bg-rose-500', 'text-rose-700', 'Add numbers, capitals or symbols.'],
                ['Fair', 'bg-amber-400', 'text-amber-800', 'Mix in another kind of character.'],
                ['Good', 'bg-emerald-400', 'text-emerald-700', 'Longer passwords are even safer.'],
                ['Strong', 'bg-emerald-600', 'text-emerald-800', 'Nice, hard to guess.'],
            ];

            input.addEventListener('input', () => {
                const value = input.value;

                if (value === '') {
                    note.classList.add('hidden');

                    return;
                }

                let level = 0;

                if (value.length >= 10) {
                    const kinds = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter((pattern) => pattern.test(value)).length;

                    level = Math.min(4, Math.max(1, kinds - 1 + (value.length >= 14 ? 1 : 0)));
                }

                const [label, bar, text, hint] = levels[level];
                const segments = [1, 2, 3, 4].map((step) => `<span class="h-1.5 flex-1 rounded-full ${step <= Math.max(level, 1) ? bar : 'bg-rose-100'}"></span>`).join('');

                note.innerHTML = `<div class="flex gap-1">${segments}</div><p class="mt-1.5 text-xs font-semibold ${text}"><span data-strength-label></span> · <span class="font-medium text-slate-500" data-strength-hint></span></p>`;
                note.querySelector('[data-strength-label]').textContent = label;
                note.querySelector('[data-strength-hint]').textContent = hint;
                note.classList.remove('hidden');
            });
        });

        document.querySelectorAll('input[data-password-match]').forEach((input) => {
            const source = document.getElementById(input.dataset.passwordMatch);
            const note = addNote(input);

            if (!source) {
                return;
            }

            const check = () => {
                if (input.value === '') {
                    note.classList.add('hidden');

                    return;
                }

                const matches = input.value === source.value;

                note.className = `mt-2 text-xs font-semibold ${matches ? 'text-emerald-700' : 'text-rose-700'}`;
                note.textContent = matches ? '✓ Passwords match' : 'Passwords do not match yet';
            };

            input.addEventListener('input', check);
            source.addEventListener('input', check);
        });
    })();
</script>
