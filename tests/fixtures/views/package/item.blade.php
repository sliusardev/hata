@extends('hata::layouts.site')

@push('head')
    <link rel="stylesheet" href="/vendor/package/package.css">
@endpush

@section('content')
    <p>package item: {{ $record->name }}</p>
@endsection
