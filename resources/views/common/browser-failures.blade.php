@once
    @php
        $browserContext = \App\Logging\RequestFailures::context(request());
        $browserContext['source'] = request()->route('schoolSlug') || request()->attributes->has('current_school')
            ? 'School Panel' : 'Admin Panel';
    @endphp
    {{-- Register before page scripts without a blocking network request. --}}
    <script data-url="{{ url('/browser-failure') }}"
            data-csrf="{{ csrf_token() }}"
            data-page="{{ encrypt(json_encode(['browser_context' => $browserContext]), false) }}">
        {!! file_get_contents(public_path('js/browser-failures.js')) !!}
    </script>
@endonce
