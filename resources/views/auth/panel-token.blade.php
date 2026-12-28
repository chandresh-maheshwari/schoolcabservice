@if (session()->has('panel_access_token'))
    @if (session()->pull('panel_account_switched'))
        <script>localStorage.setItem('token', @json(\App\Support\PanelJwt::current(request())));</script>
    @endif
    <script src="{{ asset('js/panel-jwt.js') }}?v={{ filemtime(public_path('js/panel-jwt.js')) }}"
            data-refresh="{{ route('api.refreshToken', [], false) }}"
            data-login="{{ route('login', [], false) }}"></script>
@else
    <script>localStorage.removeItem('token');</script>
@endif
