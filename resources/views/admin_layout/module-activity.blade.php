@extends('admin_layout.index')

@section('content')
    @include('admin_layout.log-styles')
    <section class="scb-logs module-history">
        <div class="card">
            <div class="card-header logs-heading flex-wrap">
                <div class="logs-symbol"><i class="la la-history la-2x" aria-hidden="true"></i></div>
                <div>
                    <h1>{{ $title }} Activity Log</h1>
                    <span>Newest first &middot; All times in IST</span>
                </div>
                @unless (isset(\App\Support\LogModules::APP_ROLES[$module]))
                <div class="logs-actions logs-select">
                    <select aria-label="Switch activity module" data-select2-off="true" class="form-control"
                            onchange="window.location.assign(this.value)">
                        @foreach (\App\Support\LogModules::ACTIVITY as $group => $items)
                            @continue($group === 'Mobile apps')
                            <optgroup label="{{ $group }}">
                                @foreach ($items as $item)
                                    <option value="{{ route('activityLog.module', ['module' => $item, 'per_page' => $perPage] + $filters) }}" @selected($module === $item)>
                                        {{ \App\Support\LogModules::menuLabel($item) }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                @endunless
            </div>
            <div class="card-body">
                @include('admin_layout.log-filters', [
                    'errorLog' => false, 'section' => $section,
                    'filterUrl' => route('activityLog.module', $module),
                    'resetUrl' => route('activityLog.module', ['module' => $module, 'section' => $section]),
                ])
                <div class="dataTables_wrapper">
                    <div class="table-responsive">
                        <table class="table table-condensed table-striped table-bordered jambo_table bulk_action table-hover no-margin dataTable no-footer" width="100%" cellspacing="0" aria-label="{{ $title }} activity">
                            <thead>
                                <tr>
                                    <th>Sr. No.</th>
                                    <th>Action</th>
                                    <th>Message</th>
                                    <th>Performed by</th>
                                    <th>Source</th>
                                    <th>Date &amp; Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($records as $record)
                                    <tr>
                                        <td>{{ $records->firstItem() + $loop->index }}</td>
                                        <td><span class="logs-level logs-blue">{{ \Illuminate\Support\Str::headline($record->action) }}</span></td>
                                        <td class="activity-message">{{ \App\Support\LogModules::activityMessage($record) }}@isset($record->pickup_parent_id)<small class="d-block text-muted">Parent #{{ $record->pickup_parent_id }}</small>@endisset</td>
                                        @php
                                            $actorId = match ($record->performed_by_type) {
                                                'school' => $schoolIds[$record->performed_by] ?? null,
                                                'driver' => $driverIds[$record->performed_by] ?? null,
                                                default => $record->performed_by,
                                            };
                                        @endphp
                                        <td>{{ $record->performed_by_type }}{{ $actorId !== null ? ' #'.$actorId : '' }}</td>
                                        <td>{{ \App\Support\LogModules::activitySource($record->source, $record->performed_by_type) }}</td>
                                        <td>{{ $record->created_at ? \Carbon\Carbon::parse($record->created_at)->setTimezone('Asia/Kolkata')->format(\App\Support\DateFormat::DISPLAY_DATETIME) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-5">No activity recorded for {{ $title }} yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @include('admin_layout.log-pagination', [
                    'logRoute' => 'activityLog.module', 'routeParams' => ['module' => $module],
                    'filters' => $filters + ($section ? ['section' => $section] : []),
                ])
            </div>
        </div>
    </section>
    <style>
        @media (min-width: 1151px) {
            .module-history .logs-filters { grid-template-columns: repeat({{ empty($sources) ? 2 : 3 }},minmax(0,1fr)) auto; }
        }
        .module-history .logs-actions { margin-left: 0; width: 250px; max-width: 100%; }
        @media (min-width: 768px) {
            .module-history .logs-actions { margin-left: 24px; }
        }
        .module-history .logs-actions select { max-width: 100%; }
    </style>
@endsection
