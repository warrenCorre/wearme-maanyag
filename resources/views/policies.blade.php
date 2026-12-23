{{-- Readable before signing in, in everyday words. Every line describes what the system really does: change the text when the behaviour changes. --}}
@extends(auth()->user()?->status === 'active' ? 'layouts.app' : 'layouts.auth')

@section('title', 'Policies - Wear Me Maanyag')
@section('page_title', 'Policies')
@section('page_description', 'The rules for using this system, and how it keeps your details safe.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.settings.edit')" aria-label="Back to settings">Back</x-button>
@endsection

@section('content')
    @php
        $isSignedIn = auth()->user()?->status === 'active';
        $policies = [
            'Terms of use' => [
                'This system is only for the Store Owner and Cashiers of Wear Me Maanyag.',
                "Use your own account and don't share your password. The Store Owner can change or turn off a Cashier's account.",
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
        <h1 class="text-center text-3xl font-bold tracking-tight">Policies</h1>
    @endunless

    <article class="{{ $isSignedIn ? '' : 'mt-6' }} space-y-7 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-8">
        @foreach ($policies as $title => $points)
            <section class="{{ $loop->first ? '' : 'border-t border-rose-100 pt-7' }}">
                <h2 class="font-display text-lg font-extrabold sm:text-xl text-slate-900">{{ $title }}</h2>
                <ul class="mt-4 list-disc space-y-3 pl-5 text-sm font-medium leading-relaxed sm:space-y-4 sm:text-base text-slate-600 marker:text-rose-400">
                    @foreach ($points as $point)
                        <li>{{ $point }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <p class="border-t border-rose-100 pt-4 text-xs font-medium text-slate-500">Last updated December 23, 2026</p>
    </article>

    @unless ($isSignedIn)
        <p class="mt-5 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('login') }}">Back to Login</a>
        </p>
    @endunless
@endsection
