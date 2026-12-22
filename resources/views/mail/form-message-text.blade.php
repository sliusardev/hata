{{-- The plain text of the letter (form-message.blade.php): nothing is escaped, since nothing here is HTML. --}}
{!! $heading !!}

@foreach ($fields as $name => $text)
{!! $name !!}: {!! $text !!}

@endforeach
@if ($pageUrl !== null)
{!! __('hata::inbox.mail.page') !!}: {!! $pageUrl !!}
@endif
@if ($adminUrl !== null)
{!! __('hata::inbox.mail.open') !!}: {!! $adminUrl !!}
@endif
