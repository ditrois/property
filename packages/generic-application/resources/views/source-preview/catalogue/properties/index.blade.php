@extends('layout')
@section('title', 'Daftar properti sintetis')
@section('content')
    <h1>Daftar properti sintetis</h1>
    @forelse ($properties as $listing)
        <article><a href="{{ route('properties.show', $listing['slug']) }}">{{ $listing['title'] }}</a></article>
    @empty
        <p>Tidak ada properti yang cocok.</p>
    @endforelse
@endsection
