@extends('theme::layouts.main')

@section('content')
    <h1>{{ $entry->title }}</h1>
    <main data-test="builder">@hataBuilder($entry, 'content')</main>
@endsection
