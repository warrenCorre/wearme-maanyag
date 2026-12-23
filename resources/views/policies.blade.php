{{-- Readable before signing in, in everyday words. Every line describes what the system really does: change the text when the behaviour changes. --}}
@extends(auth()->user()?->status === 'active' ? 'layouts.app' : 'layouts.auth')

@section('title', 'Policies - Wear Me Maanyag')
@section('page_title', 'Policies')
@section('wide', true)
@section('page_description', 'The rules for using this system, and how it keeps your details safe.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.settings.edit')" aria-label="Back to settings">Back</x-button>
@endsection

@section('content')
    @php
        $isSignedIn = auth()->user()?->status === 'active';
        $updated = 'Last updated December 23, 2026';
        $policies = [
            'Terms of use' => [
                'This system is only for the Store Owner and Cashiers of Wear Me Maanyag.',
                "Use your own account and don't share your password. The Store Owner can change or turn off a Cashier's account.",
                'The system logs you out after one hour without use. Save your work before you step away.',
                'Record sales, payments and stock as they really happened. The system remembers important changes and who made them.',
                "Use customer details only for deliveries and unpaid balances. Don't copy or share them.",
                'Maanyag can make mistakes, so check important numbers first.',
                'Receipts from this system are store records, not official BIR invoices.',
            ],
            'Privacy' => [
                'We keep your name, email, phone number, address and photo for your account. Your password is saved in a way nobody can read.',
                "To keep your account safe, we note the device and internet connection you log in with, and when you last used it.",
                "When a Cashier's account is removed, their name and past records stay.",
                "We keep a customer's name, contact number and address for deliveries and unpaid balances. The Store Owner can have old ones cleared in Settings.",
                "Maanyag uses an outside AI service to write answers. The Store Owner's questions and store information, like sales and product names, may be sent to it. Please don't type customer details in the chat.",
                'Saved chats with Maanyag are deleted '.\App\Models\AssistantConversation::retentionDays().' days after the last message.',
                'Other companies help us keep the records online and send our emails.',
                'You can update your own details in your profile. For anything else, ask the Store Owner.',
            ],
        ];
    @endphp

    @unless ($isSignedIn)
        <div class="text-center">
            <h1 class="text-3xl font-bold tracking-tight">Policies</h1>
            <p class="mt-2 text-sm font-medium leading-relaxed text-balance text-slate-500 lg:mt-1">You take care of the store, and we take care of your details. These rules keep both safe.</p>
        </div>
    @endunless

    {{-- Side by side on laptops, one after the other on smaller screens. --}}
    <article class="{{ $isSignedIn ? '' : 'mt-6 lg:mt-4' }} rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-8 lg:px-8 lg:py-6">
        <div class="grid gap-7 lg:grid-cols-[3fr_4fr] lg:gap-8">
        @foreach ($policies as $title => $points)
            <section class="{{ $loop->first ? '' : 'border-t border-rose-100 pt-7 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-8' }}">
                <h2 class="font-display text-lg font-extrabold sm:text-xl text-slate-900">{{ $title }}</h2>
                <ul class="mt-4 list-disc space-y-3 pl-5 text-sm font-medium leading-relaxed sm:space-y-4 sm:text-base lg:mt-3 lg:space-y-2 lg:text-sm lg:leading-relaxed text-slate-600 marker:text-rose-400">
                    @foreach ($points as $point)
                        <li>{{ $point }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        </div>

        @if ($isSignedIn)
            <p class="mt-7 border-t border-rose-100 pt-4 text-xs font-medium text-slate-500 lg:mt-5 lg:pt-3">{{ $updated }}</p>
        @endif
    </article>

    @unless ($isSignedIn)
        <p class="mt-5 lg:mt-3 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('login') }}">Back to Login</a>
            <span class="mx-1.5" aria-hidden="true">&middot;</span>{{ $updated }}
        </p>
    @endunless
@endsection
