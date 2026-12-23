{{-- A sign-in button says what it is doing while the next page loads, and cannot send twice. Inline on purpose: the auth pages do not load the Vite JS bundle. --}}
<script>
    (() => {
        let restore = null;
        const reset = () => {
            restore?.();
            restore = null;
        };

        document.addEventListener('submit', (event) => {
            const button = event.target.querySelector('[data-busy]');

            if (!button) {
                return;
            }

            if (restore) {
                event.preventDefault();
                return;
            }

            const label = button.innerHTML;
            // Browsers that do not say when a visit was stopped give the button back after a while.
            const timer = setTimeout(reset, 20000);
            button.setAttribute('aria-disabled', 'true');
            button.classList.add('is-busy');
            button.textContent = button.dataset.busy;

            restore = () => {
                clearTimeout(timer);
                button.removeAttribute('aria-disabled');
                button.classList.remove('is-busy');
                button.innerHTML = label;
            };
        });

        // Back brings the page back as it was left; the visit was stopped or failed.
        window.addEventListener('pageshow', reset);
        window.navigation?.addEventListener('navigateerror', reset);
        document.addEventListener('keydown', (event) => event.key === 'Escape' && reset());
    })();
</script>
