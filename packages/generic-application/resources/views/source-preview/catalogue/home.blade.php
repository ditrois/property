@extends('layout')
@section('content')
    <h1>Katalog properti sintetis</h1>
    <section aria-label="Properti pilihan">
        @forelse ($propertyPilihan as $listing)
            <article><a href="{{ route('properties.show', $listing['slug']) }}">{{ $listing['title'] }}</a></article>
        @empty
            <p>Belum ada contoh properti.</p>
        @endforelse
    </section>
@endsection
