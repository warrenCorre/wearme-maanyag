@extends('layouts.app')

@section('title', 'My Profile - Wear Me Maanyag')
@section('page_title', 'My profile')
@section('page_description', 'View your account details.')

@section('header_actions')
    <div class="flex items-center gap-2">
        <x-button icon="pencil" :href="route('profile.edit')" aria-label="Edit profile">Edit</x-button>
        <x-icon-button class="h-10! w-10! rounded-full! border border-rose-200 bg-surface hover:border-rose-300" icon="settings" label="Settings" :href="route('profile.settings.edit')" />
    </div>
@endsection

@section('content')
    @php
        $details = [
            ['label' => 'Full name', 'value' => $user->name, 'icon' => 'user-check'],
            ['label' => 'Email', 'value' => $user->email, 'icon' => 'mail'],
            ['label' => 'Phone', 'value' => $user->phone ?: '—', 'icon' => 'phone'],
            ['label' => 'Address', 'value' => $user->address ?: '—', 'icon' => 'map-pin'],
        ];
    @endphp

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="reveal min-w-0 overflow-hidden rounded-3xl border border-rose-100 bg-surface shadow-card">
            @include('profile.identity')

            <div class="px-5 pb-5 sm:px-6 sm:pb-6">
                <dl class="mt-6 grid gap-3 border-t border-rose-100 pt-6 md:grid-cols-2 xl:[@media(min-height:700px)]:mt-8 xl:[@media(min-height:700px)]:gap-4 xl:[@media(min-height:700px)]:pt-8">
                    @foreach ($details as $detail)
                        <div class="profile-row flex min-w-0 items-start gap-3 rounded-2xl border border-rose-100 bg-rose-50/40 p-4 xl:[@media(min-height:700px)]:p-5" style="--i: {{ $loop->index }}">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-surface text-rose-600 ring-1 ring-rose-100"><x-icon :name="$detail['icon']" /></span>
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold text-slate-500">{{ $detail['label'] }}</dt>
                                <dd class="mt-1 wrap-anywhere text-sm font-semibold text-slate-900">{{ $detail['value'] }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        @include('profile.aside')
    </div>

    @include('profile.photo-dialog', ['editing' => false])
@endsection
