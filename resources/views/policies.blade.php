{{-- Readable before signing in. Every line describes what the system really does: change the text when the behaviour changes. --}}
@extends(auth()->user()?->status === 'active' ? 'layouts.app' : 'layouts.auth')

@section('title', 'Policies - Wear Me Maanyag')
@section('page_title', 'Policies')
@section('page_description', 'For everyone who uses this store system.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="route('profile.settings.edit')" aria-label="Back to settings">Back</x-button>
@endsection

@section('content')
    @php
        $isSignedIn = auth()->user()?->status === 'active';
        $policies = [
            'Terms of use' => [
                'Who can use it' => 'Only the Store Owner and Cashiers of Wear Me Maanyag.',
                'Your account' => "Use your own account and don't share your password. The Store Owner can change or deactivate a Cashier's account.",
                'Honest records' => 'Record sales, payments and stock changes as they really happened. The system keeps a record of important actions and who did them.',
                'Customer details' => "Use them only for deliveries and unpaid balances. Don't copy or share them.",
                'Maanyag' => 'Maanyag can make mistakes. Check important figures before you act on them.',
                'Receipts' => 'Receipts from this system are store records, not BIR invoices.',
            ],
            'Privacy' => [
                'Your account' => "We keep your name, email, phone number, address, photo and role. Your password is stored scrambled, so nobody can read it. If a Cashier's account is removed, it stays with their past records.",
                'Your logins' => 'We keep your browser, device, network address and last active time while you are logged in, to protect your account.',
                'Customers' => 'We keep the name, contact number and address needed for deliveries and unpaid balances. The Store Owner can have old ones cleared in Settings.',
                'Maanyag' => "The Store Owner's questions, store figures and product names may be sent to Google's Gemini to write an answer. The system tries to remove customer details first but may miss some, so don't type them in the chat. Saved chats are deleted ".\App\Models\AssistantConversation::retentionDays().' days after the last message.',
                'Other services' => 'Our web host stores the records, and our email provider sends password links, codes and notices.',
                'Your details' => "Update your own details in your profile. Ask the Store Owner about anything you can't see or change.",
            ],
        ];
    @endphp

    @unless ($isSignedIn)
        <div class="text-center">
            <h1 class="text-3xl font-bold tracking-tight">Policies</h1>
            <p class="mt-2 text-sm font-medium leading-relaxed text-slate-500">For everyone who uses this store system.</p>
        </div>
    @endunless

    <div class="{{ $isSignedIn ? 'grid items-start gap-5 xl:grid-cols-2' : 'mt-6 space-y-5' }}">
        @foreach ($policies as $title => $points)
            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6" aria-labelledby="{{ \Illuminate\Support\Str::slug($title) }}">
                <h2 class="font-display text-lg font-extrabold text-slate-900" id="{{ \Illuminate\Support\Str::slug($title) }}">{{ $title }}</h2>
                <dl class="mt-2 divide-y divide-rose-100">
                    @foreach ($points as $label => $text)
                        <div class="py-3 last:pb-0">
                            <dt class="text-sm font-bold text-slate-900">{{ $label }}</dt>
                            <dd class="mt-1 text-sm font-medium leading-relaxed text-slate-600">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>

    <p class="mt-5 text-center text-xs font-medium text-slate-500">Last updated December 23, 2026</p>

    @unless ($isSignedIn)
        <p class="mt-4 text-center text-sm font-medium text-slate-500">
            <a class="font-bold text-rose-600 transition hover:underline" href="{{ route('login') }}">Back to Login</a>
        </p>
    @endunless
@endsection
