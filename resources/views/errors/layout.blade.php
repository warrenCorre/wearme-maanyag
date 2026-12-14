@extends('layouts.auth')

@section('title', $title.' - Wear Me Maanyag')

@section('content')
    <div class="text-center">
        <p class="font-display text-5xl font-extrabold text-rose-600">{{ $code }}</p>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">{{ $title }}</h1>
        <p class="mt-2 text-sm font-medium text-slate-500">{{ $message }}</p>
        <x-button class="mt-6" :href="url('/')" icon="arrow-left" aria-label="Back to home">Back</x-button>
    </div>
@endsection
