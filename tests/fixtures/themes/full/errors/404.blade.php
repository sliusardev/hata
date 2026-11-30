@extends('theme::layouts.main')

@section('content')
    <p>THEME full: {{ $status }}</p>
    <p data-test="error-message">{{ $message }}</p>
@endsection
