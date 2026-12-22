@once
    @php
        $browserContext = \App\Logging\RequestFailures::context(request());
        $browserContext['source'] = request()->route('schoolSlug') || request()->attributes->has('current_school')
            ? 'School Panel' : 'Admin Panel';
    @endphp
    <script src="{{ asset('js/browser-failures.js') }}"
            data-url="{{ url('/browser-failure') }}"
            data-csrf="{{ csrf_token() }}"
            data-page="{{ encrypt(json_encode(['browser_context' => $browserContext]), false) }}"></script>
@endonce
