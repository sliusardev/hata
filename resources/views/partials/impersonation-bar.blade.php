{{-- On every page while signed in as another user. Its own styles: a theme's page has none of the admin's. --}}
<div data-hata-impersonation style="position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483000;display:flex;gap:12px;align-items:center;max-width:calc(100vw - 32px);box-sizing:border-box;padding:8px 8px 8px 16px;border-radius:999px;background:#18181b;color:#fff;font:14px/1.4 system-ui,sans-serif;box-shadow:0 8px 24px rgb(0 0 0 / .3)">
    <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ __('hata::impersonation.as', ['name' => $user?->name]) }}</span>
    <form method="POST" action="{{ route('impersonation.leave') }}" style="margin:0">
        @csrf
        <button type="submit" style="white-space:nowrap;padding:6px 14px;border:0;border-radius:999px;background:#fff;color:#18181b;font:600 14px/1.4 system-ui,sans-serif;cursor:pointer">{{ __('hata::impersonation.leave') }}</button>
    </form>
</div>
