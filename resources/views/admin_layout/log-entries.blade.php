@if ($unavailable)
    <div class="alert alert-warning">Some log files could not be read.</div>
@endif
@forelse (collect($entries)->groupBy('date') as $date => $day)
    <section class="logs-day">
        <h2>
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18"/>
            </svg>
            {{ $date }}
        </h2>
        <div class="logs-table">
            <div class="logs-grid logs-columns" aria-hidden="true">
                <span>Level</span><span>Message</span><span>Source</span><span>Time (IST)</span>
            </div>
            @foreach ($day as $entry)
                @php
                    $tone = match ($entry['level']) {
                        'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY' => 'red',
                        'WARNING' => 'amber',
                        default => 'blue',
                    };
                    $sections = preg_split('/^Stack Trace:\h*\R?/m', $entry['details'], 2);
                    $trace = trim($sections[1] ?? '');
                    $fields = [];
                    $extra = [];
                    foreach (preg_split('/\R/', trim($sections[0]), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                        if (preg_match('/^([A-Za-z][\w ]{0,38}):\h*(.*)$/', $line, $pair) && !isset($fields[$pair[1]])) {
                            $fields[$pair[1]] = $pair[2];
                        } else {
                            $extra[] = $line;
                        }
                    }
                    $expandable = $entry['details'] !== '' || $entry['truncated'];
                @endphp
                @if ($expandable)
                    <details class="logs-row">
                        <summary class="logs-grid">
                @else
                    <div class="logs-row logs-grid">
                @endif
                    <span class="logs-level logs-{{ $tone }}">{{ $entry['level'] }}</span>
                    <span class="logs-message">
                        {{ $entry['message'] }}
                        @if (!empty($entry['module']) || !empty($fields['Exception']))
                            <small>{{ implode(' · ', array_filter([$entry['module'] ?? '', $fields['Exception'] ?? ''])) }}</small>
                        @endif
                    </span>
                    <span class="logs-source">
                        @if ($entry['side'] !== null)
                            <span class="badge rounded-pill {{ str_starts_with($entry['side'], 'Mobile ') ? 'logs-mobile' : 'logs-admin' }}">{{ $entry['side'] }}</span>
                        @endif
                    </span>
                    <span class="logs-time">{{ $entry['time'] }}</span>
                @if ($expandable)
                            <span class="logs-chevron" aria-hidden="true"></span>
                        </summary>
                        <div class="logs-body">
                            @if ($fields)
                                <dl>
                                    @foreach ($fields as $label => $value)
                                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            @if ($extra)
                                <pre>{{ implode("\n", $extra) }}</pre>
                            @endif
                            @if ($trace !== '')
                                <details class="logs-trace">
                                    <summary>Stack trace</summary>
                                    <pre tabindex="0">{{ $trace }}</pre>
                                </details>
                            @endif
                            @if ($entry['truncated'])
                                <small>Showing the first 64 KB of this entry.</small>
                            @endif
                        </div>
                    </details>
                @else
                    </div>
                @endif
            @endforeach
        </div>
    </section>
@empty
    <div class="logs-table p-4 text-center">{{ empty($filters) ? 'No log entries available.' : 'No entries match these filters.' }}</div>
@endforelse
@include('admin_layout.log-pagination', ['logRoute' => 'activityLog.index', 'routeParams' => []])
