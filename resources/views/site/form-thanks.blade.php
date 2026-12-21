{{--
    After a message sent through a public form (InboxController::thanks()), when the theme has no forms/thanks view and
    the form no address of its own to go to. Receives $form. Not indexed.
--}}
@extends('hata::layouts.site')

@section('content')
    <div data-test="form-thanks">
        <h1 class="text-3xl font-semibold leading-tight tracking-tight text-zinc-900 dark:text-white sm:text-4xl">{{ __('hata::inbox.thanks.title') }}</h1>
        <p class="mt-4 text-lg leading-relaxed text-zinc-600 dark:text-zinc-300">{{ __('hata::inbox.thanks.text') }}</p>
        <p class="mt-6"><a href="{{ home_url() }}" class="underline">{{ __('hata::inbox.thanks.home') }}</a></p>
    </div>
@endsection
