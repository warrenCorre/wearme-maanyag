{{-- Show/hide button and live hints for password fields. Inline on purpose: it works on the auth pages, which do not load the Vite JS bundle. --}}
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

        const addNote = (after) => {
            const note = document.createElement('div');

            note.className = 'mt-2 hidden';
            note.setAttribute('aria-live', 'polite');
            after.insertAdjacentElement('afterend', note);

            return note;
        };

        // Red only once the person has left the field or tried to save, never while they are still typing the first time.
        const whenJudged = (input, judge) => {
            const field = input.closest('[data-password-field]') ?? input;

            field.addEventListener('focusout', (event) => {
                if (input.value !== '' && !field.contains(event.relatedTarget)) {
                    judge();
                }
            });

            // Our own words are on the page, so the browser's bubble is not needed.
            input.addEventListener('invalid', (event) => {
                event.preventDefault();
                judge();

                if (input.form?.querySelector('input:invalid') === input) {
                    input.focus();
                }
            });
        };

        const markInvalid = (input, invalid) => {
            input.classList.toggle('border-rose-500!', invalid);

            if (invalid) {
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }
        };

        // The same rules as Password::defaults(); the server checks them again.
        const rules = {
            length: (value) => [...value].length >= 10,
            letter: (value) => /\p{L}/u.test(value),
            number: (value) => /\p{N}/u.test(value),
        };

        document.querySelectorAll('input[data-password-new]').forEach((input) => {
            const list = document.getElementById(input.getAttribute('aria-describedby'));
            const strength = input.hasAttribute('data-password-strength') ? addNote(list) : null;
            const levels = [
                ['Weak', 'bg-amber-400', 'text-amber-800', 'Add capitals or symbols.'],
                ['Fair', 'bg-amber-400', 'text-amber-800', 'Longer is stronger.'],
                ['Good', 'bg-emerald-400', 'text-emerald-700', 'Longer is even safer.'],
                ['Strong', 'bg-emerald-600', 'text-emerald-800', 'Nice, hard to guess.'],
            ];
            let judged = false;

            const showStrength = (value) => {
                const kinds = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter((pattern) => pattern.test(value)).length;
                const level = Math.min(4, Math.max(1, kinds - 1 + (value.length >= 14 ? 1 : 0)));
                const [label, bar, text, hint] = levels[level - 1];
                const segments = [1, 2, 3, 4].map((step) => `<span class="h-1.5 flex-1 rounded-full ${step <= level ? bar : 'bg-rose-100'}"></span>`).join('');

                strength.innerHTML = `<div class="flex items-center gap-3"><div class="flex flex-1 gap-1">${segments}</div><p class="text-xs font-semibold ${text}">${label} · <span class="font-medium text-slate-500">${hint}</span></p></div>`;
            };

            const check = () => {
                const value = input.value;
                let allMet = true;

                list.querySelectorAll('[data-rule]').forEach((item) => {
                    const met = rules[item.dataset.rule](value);
                    const state = met ? 'met' : (judged ? 'missing' : '');
                    allMet &&= met;

                    if ((item.dataset.state ?? '') !== state) {
                        if (state === '') {
                            delete item.dataset.state;
                        } else {
                            item.dataset.state = state;
                        }

                        item.querySelector('[data-rule-state]').textContent = { met: ', done', missing: ', still needed' }[state] ?? '';
                    }
                });

                input.setCustomValidity(value === '' || allMet ? '' : 'Use 10 or more characters, with a letter and a number.');
                markInvalid(input, judged && !allMet);

                if (strength) {
                    strength.classList.toggle('hidden', !allMet);

                    if (allMet) {
                        showStrength(value);
                    }
                }
            };

            input.addEventListener('input', () => {
                // An emptied field starts over.
                judged &&= input.value !== '';
                check();
            });
            whenJudged(input, () => {
                judged = true;
                check();
            });
        });

        document.querySelectorAll('input[data-password-match]').forEach((input) => {
            const source = document.getElementById(input.dataset.passwordMatch);

            if (!source) {
                return;
            }

            const note = addNote(input.closest('[data-password-field]') ?? input);
            let judged = false;

            const check = () => {
                const matches = input.value === source.value;
                const text = matches ? '✓ Passwords match' : (input.value === '' ? 'Type the same password again' : 'Passwords do not match yet');

                input.setCustomValidity(matches ? '' : 'Type the same password again.');
                markInvalid(input, judged && !matches);

                if (input.value === '' && (!judged || matches)) {
                    note.classList.add('hidden');

                    return;
                }

                note.className = `mt-2 text-xs font-semibold ${matches ? 'text-emerald-700' : (judged ? 'text-rose-700' : 'text-slate-500')}`;

                if (note.textContent !== text) {
                    note.textContent = text;
                }
            };

            input.addEventListener('input', () => {
                judged &&= input.value !== '';
                check();
            });
            source.addEventListener('input', check);
            whenJudged(input, () => {
                judged = true;
                check();
            });
        });
    })();
</script>
