@extends('theme::layouts.main')

@section('content')
    <p>THEME full: list</p>
    <h1>{{ $type->pluralModelLabel() }}</h1>
@endsection
