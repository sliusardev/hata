@extends('theme::layouts.main')

@section('content')
    <p>THEME full: home</p>
    <h1>{{ $record?->title }}</h1>
    @isset($promo)
        <p>{{ $promo }}</p>
    @endisset
@endsection
