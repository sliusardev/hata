@extends('theme::layouts.main')

@section('content')
    <p>THEME blocks: entry</p>
    <h1>{{ $entry->title }}</h1>
    <aside data-test="position-sidebar">@hataBlocks('sidebar')</aside>
@endsection
