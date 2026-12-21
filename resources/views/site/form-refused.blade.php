{{--
    Why a public form did not take a message, for a person whose browser sent it without a script
    (InboxController::refuse()). Receives $error, a code of SubmissionRefused. Not indexed.
--}}
@extends('hata::layouts.site')

@section('content')
    <div data-test="form-refused">
        <h1 class="text-3xl font-semibold leading-tight tracking-tight text-zinc-900 dark:text-white sm:text-4xl">{{ __('hata::inbox.refused.title') }}</h1>
        <p class="mt-4 text-lg leading-relaxed text-zinc-600 dark:text-zinc-300">{{ __("hata::inbox.refused.{$error}") }}</p>
    </div>
@endsection
