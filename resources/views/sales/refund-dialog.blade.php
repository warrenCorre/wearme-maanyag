{{-- One window for every sale in the list. Its button carries what the sale still holds and what already came back. --}}
<dialog class="sheet-dialog m-auto w-full max-w-lg rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/70" data-refund-modal aria-labelledby="refund-modal-title">
    <form class="sheet-dialog__panel max-h-[92dvh] overflow-y-auto p-5 sm:p-6" method="POST" data-refund-form>
        @csrf
        <input type="hidden" name="expected_total" data-refund-expected>
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-xl font-bold" id="refund-modal-title">Refund</h2>
                <p class="mt-1 text-sm font-bold break-words text-rose-700" data-refund-label></p>
            </div>
            <x-button variant="outline" size="sm" data-refund-close aria-label="Close refund window">Close</x-button>
        </div>

        <section class="mt-4 rounded-2xl bg-rose-50/60 px-4 py-3" data-refund-history hidden>
            <h3 class="text-sm font-bold text-slate-900">Already refunded</h3>
            <ul class="mt-1 divide-y divide-rose-100 text-sm" data-refund-history-list></ul>
        </section>

        <div data-refund-fields>
            <fieldset class="mt-4">
                <legend class="text-sm font-bold text-slate-700">What came back?</legend>
                <div class="mt-2 space-y-2" data-refund-items></div>
            </fieldset>

            <fieldset class="mt-4">
                <legend class="text-sm font-bold text-slate-700">Reason</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\SaleRefund::REASONS as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-rose-200 px-4 py-2.5 text-sm font-bold text-slate-700 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50">
                            <input class="accent-rose-600" type="radio" name="reason" value="{{ $value }}" required>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="mt-4">
                <legend class="text-sm font-bold text-slate-700">Put back in stock?</legend>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    @foreach (['1' => ['Yes', 'It can be sold again'], '0' => ['No', 'It is damaged or gone']] as $value => [$label, $hint])
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-rose-200 px-4 py-2.5 text-sm font-bold text-slate-700 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50">
                            <input class="mt-0.5 accent-rose-600" type="radio" name="restock" value="{{ $value }}" required>
                            <span>{{ $label }}<span class="block text-xs font-medium text-slate-500">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="mt-5 flex items-baseline justify-between gap-4 border-t border-rose-100 pt-4">
                <span class="text-sm font-bold text-slate-700">Money to return</span>
                <span class="font-display text-2xl font-extrabold tabular-nums text-rose-700" data-refund-total aria-live="polite">₱0.00</span>
            </div>
            <p class="mt-1 text-xs font-medium text-slate-500">You give the money back yourself. A refund can't be undone.</p>
            <div class="mt-4 flex justify-end">
                <x-button type="submit" icon="restore" data-refund-submit disabled>Refund</x-button>
            </div>
        </div>
    </form>
</dialog>

<template data-refund-row>
    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-rose-200 px-4 py-2.5 text-sm text-slate-700 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50">
        <span class="min-w-0 flex-1"><span class="block font-bold break-words text-slate-900" data-name></span><span class="block text-xs font-medium text-slate-500" data-detail></span></span>
        <span class="shrink-0" data-control></span>
    </label>
</template>

<script>
    // Runs again whenever the list is replaced in place; the page clears the previous run's listeners first.
    (() => {
        const part = (name) => document.querySelector(`[data-refund-${name}]`);
        const peso = (cents) => '₱' + (cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const inputs = () => [...part('items').querySelectorAll('input')];
        const counted = (input) => (input.type === 'checkbox' ? Number(input.checked) : Math.max(0, Math.trunc(Number(input.value) || 0)));

        const refresh = () => {
            const cents = inputs().reduce((sum, input) => sum + counted(input) * Number(input.dataset.cents), 0);
            part('total').textContent = peso(cents);
            part('submit').disabled = cents === 0;
        };

        const row = (item) => {
            const label = part('row').content.firstElementChild.cloneNode(true);
            const input = document.createElement('input');
            input.name = `items[${item.id}]`;
            input.dataset.cents = item.cents;
            if (item.quantity === 1) {
                input.type = 'checkbox';
                input.value = '1';
                input.className = 'h-5 w-5 accent-rose-600';
            } else {
                input.type = 'number';
                input.min = '0';
                input.max = item.quantity;
                input.step = '1';
                input.value = '0';
                input.inputMode = 'numeric';
                input.className = 'w-20 rounded-lg border border-rose-200 bg-surface px-3 py-1.5 text-center text-sm font-bold text-slate-900';
                input.setAttribute('aria-label', `How many ${item.name} came back, up to ${item.quantity}`);
            }
            label.querySelector('[data-name]').textContent = item.name;
            label.querySelector('[data-detail]').textContent = item.quantity === 1 ? peso(item.cents) : `${peso(item.cents)} each · ${item.quantity} sold`;
            label.querySelector('[data-control]').append(input);

            return label;
        };

        const open = (button) => {
            const sale = JSON.parse(button.dataset.refundOpen);
            const form = part('form');
            button.closest('[popover]')?.hidePopover();
            form.reset();
            form.action = sale.url;
            part('expected').value = sale.total;
            part('label').textContent = `${sale.number} · ₱${Number(sale.total).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            part('items').replaceChildren(...sale.items.map(row));
            part('fields').hidden = sale.items.length === 0;
            part('history').hidden = sale.refunds.length === 0;
            part('history-list').replaceChildren(...sale.refunds.map((refund) => {
                const entry = document.createElement('li');
                entry.className = 'py-2';
                [[refund.title, 'font-bold text-slate-800'], [refund.items, 'text-slate-600'], [refund.detail, 'text-xs font-medium text-slate-500']].forEach(([text, style]) => {
                    const line = document.createElement('p');
                    line.className = `break-words ${style}`;
                    line.textContent = text;
                    entry.append(line);
                });

                return entry;
            }));
            refresh();
            part('modal').showModal();
        };

        document.addEventListener('click', (event) => {
            const button = event.target.closest?.('[data-refund-open]');
            if (button) {
                open(button);
            } else if (event.target.closest?.('[data-refund-close]') || event.target === part('modal')) {
                part('modal').close();
            }
        });
        document.addEventListener('input', (event) => {
            if (event.target.closest?.('[data-refund-items]')) {
                refresh();
            }
        });
    })();
</script>
