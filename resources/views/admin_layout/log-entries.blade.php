@if ($unavailable)
    <div class="alert alert-warning">Some log files could not be read.</div>
@endif
@php
    $rowNumber = ($page - 1) * $perPage;
@endphp
@forelse (collect($entries)->groupBy('date') as $date => $day)
    <section class="logs-day">
        <h2>
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18"/>
            </svg>
            {{ $date }}
        </h2>
        <div class="dataTables_wrapper table-responsive">
            <table class="table table-condensed table-striped table-bordered jambo_table bulk_action table-hover no-margin dataTable no-footer" width="100%" cellspacing="0" aria-label="Error logs for {{ $date }}">
            <thead><tr>
                <th>Sr. No.</th><th>Level</th><th>Message</th><th>Source</th><th>Time (IST)</th>
                <th class="logs-toggle-column" aria-label="Details"></th>
            </tr></thead>
            <tbody>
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
                    $rowNumber++;
                @endphp
                <tr class="{{ $loop->odd ? 'odd' : 'even' }} {{ $expandable ? 'logs-expandable' : '' }}">
                    <td>{{ $rowNumber }}</td>
                    <td><span class="logs-level logs-{{ $tone }}">{{ $entry['level'] }}</span></td>
                    <td class="logs-message">
                        {{ $entry['message'] }}
                        @if (($entry['occurrences'] ?? 1) > 1)
                            <span class="badge rounded-pill logs-admin">{{ $entry['occurrences'] }} occurrences</span>
                        @endif
                        @if (!empty($entry['module']) || !empty($fields['Exception']))
                            <small>{{ implode(' · ', array_filter([$entry['module'] ?? '', $fields['Exception'] ?? ''])) }}</small>
                        @endif
                    </td>
                    <td class="logs-source">
                        @if ($entry['side'] !== null)
                            <span class="badge rounded-pill {{ str_starts_with($entry['side'], 'Mobile ') ? 'logs-mobile' : 'logs-admin' }}">{{ $entry['side'] }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td>{{ $entry['time'] }}</td>
                    <td class="logs-toggle-column">
                        @if ($expandable)
                            <button type="button" class="logs-toggle" aria-expanded="false" aria-controls="log-detail-{{ $rowNumber }}" aria-label="Toggle details for entry {{ $rowNumber }}"><span class="logs-chevron" aria-hidden="true"></span></button>
                        @endif
                    </td>
                </tr>
                @if ($expandable)
                    <tr id="log-detail-{{ $rowNumber }}" hidden><td colspan="6" class="logs-detail">
                        <div class="logs-body">
                            @if ($fields)
                                <dl>
                                    @foreach ($fields as $label => $value)
                                        <div><dt>{{ $label }}</dt><dd>{{ $label === 'Source' && ($entry['side'] || $value === 'Mobile App') ? ($entry['side'] ?? '—') : $value }}</dd></div>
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
                            @foreach ($entry['additional_traces'] ?? [] as $additionalTrace)
                                <details class="logs-trace">
                                    <summary>Additional stack trace {{ $loop->iteration }}</summary>
                                    <pre>{{ $additionalTrace }}</pre>
                                </details>
                            @endforeach
                            @if ($entry['truncated'])
                                <small>Showing the first 64 KB of this entry.</small>
                            @endif
                        </div>
                    </td></tr>
                @endif
            @endforeach
            </tbody>
            </table>
        </div>
    </section>
@empty
    <div class="logs-table p-4 text-center">{{ empty($filters) ? 'No log entries available.' : 'No entries match these filters.' }}</div>
@endforelse
@include('admin_layout.log-pagination', ['logRoute' => 'activityLog.index', 'routeParams' => []])
