@extends('layout')
@section('title', $property['title'])
@section('content')
    <h1>{{ $property['title'] }}</h1>
    <svg viewBox="0 0 120 72" role="img" aria-label="Ilustrasi rumah contoh">
        <rect width="120" height="72" rx="8" fill="#e7eff4"/>
        <path d="M32 36 60 17l28 19v24H32z" fill="#397598"/>
        <path d="M54 60V44h12v16z" fill="#e7eff4"/>
    </svg>
    <p>Ini adalah detail listing sintetis.</p>
@endsection
