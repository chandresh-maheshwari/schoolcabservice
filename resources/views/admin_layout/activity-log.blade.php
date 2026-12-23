@extends('admin_layout.index')

@section('content')
    @include('admin_layout.log-styles')
    <section class="scb-logs" aria-labelledby="logs-title">
        <div class="card">
            <div class="card-header logs-heading flex-wrap">
                <div class="logs-symbol" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">
                        <rect x="2" y="3" width="20" height="18" rx="4"/><path d="M2 8h20M6 5.5h.1M9 5.5h.1M5 15h3l2-4 3 7 2-5 1 2h3"/>
                    </svg>
                </div>
                <div>
                    <h1 id="logs-title">Error Logs</h1>
                    <span>Newest first &middot; All times in IST</span>
                </div>
                <div class="logs-actions">
                    @if ($page === 1)
                        <span id="logs-status">Auto-refresh every minute</span>
                    @endif
                    <a href="{{ route('activityLog.index', $filters + ['page' => $page, 'per_page' => $perPage]) }}" class="logs-button">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10a8 8 0 1 0-.5 6M20 4v6h-6"/></svg>
                        Refresh
                    </a>
                </div>
            </div>
            <div class="card-body">
                <form class="logs-filters" action="{{ route('activityLog.index') }}" method="get">
                    <div class="logs-date"><label>From Date
                        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                    </label></div>
                    <div class="logs-date"><label>To Date
                        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                    </label></div>
                    <div class="logs-select" id="module-field">
                        <label for="log-module">Module</label>
                        <select id="log-module" name="module" data-select2-off="true">
                            <option value="">All Modules</option>
                            @foreach ($modules as $module)
                                <option value="{{ $module }}" @selected(strcasecmp($filters['module'] ?? '', $module) === 0)>{{ $module }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="logs-select" id="level-field">
                        <label for="log-level">Error Type</label>
                        <select id="log-level" name="level" data-select2-off="true">
                            <option value="">All Types</option>
                            @foreach ($levels as $level)
                                <option value="{{ $level }}" @selected(($filters['level'] ?? '') === $level)>{{ $level }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="logs-select" id="source-field">
                        <label for="log-source">Source</label>
                        <select id="log-source" name="source" data-select2-off="true">
                            <option value="">All Sources</option>
                            @foreach ($sources as $source)
                                <option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $source }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="logs-filter-actions">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <button class="logs-button logs-apply" type="submit">Apply Filters</button>
                        <a class="logs-button" href="{{ route('activityLog.index') }}">Reset</a>
                    </div>
                </form>
                @if ($errors->any())
                    <div class="alert alert-warning" role="alert">{{ $errors->first() }}</div>
                @endif
                <script>
                    (() => {
                        const { from, to } = document.querySelector('.logs-filters').elements;
                        const syncDates = () => { to.min = from.value; from.max = to.value; };
                        from.addEventListener('change', syncDates);
                        to.addEventListener('change', syncDates);
                        syncDates();
                        // Initialize once, outside the global dropdown helper.
                        document.addEventListener('DOMContentLoaded', () => {
                            const $ = window.jQuery;
                            // Keep the calendar anchored inside the scrolling panel.
                            if ($?.datepicker) [from, to].forEach(input => {
                                const field = input.closest('.logs-date');
                                const calendar = $('<div class="logs-calendar">').hide().appendTo(field);
                                calendar.datepicker({
                                    dateFormat: 'yy-mm-dd',
                                    onSelect(value) {
                                        input.value = value;
                                        input.dispatchEvent(new Event('change', { bubbles: true }));
                                        calendar.hide();
                                        input.focus({ preventScroll: true });
                                    }
                                });
                                input.classList.add('logs-calendar-input');
                                const open = event => {
                                    event.preventDefault();
                                    calendar.datepicker('option', {
                                        minDate: input.min || null, maxDate: input.max || null
                                    }).datepicker('setDate', input.value || null).show();
                                };
                                input.addEventListener('click', open);
                                input.addEventListener('keydown', event => {
                                    if (event.altKey && event.key === 'ArrowDown') open(event);
                                    if (event.key === 'Escape') calendar.hide();
                                });
                                const closeOutside = event => {
                                    if (!field.contains(event.target)) calendar.hide();
                                };
                                document.addEventListener('pointerdown', closeOutside, true);
                                document.addEventListener('focusin', closeOutside);
                            });
                            if (!$?.fn?.select2) return;
                            $('.logs-select select').each(function () {
                                const field = $(this).closest('.logs-select');
                                const select = $(this);
                                select.select2({
                                    width: '100%',
                                    dropdownParent: field,
                                    dropdownAutoWidth: false,
                                    minimumResultsForSearch: 0
                                });
                                this.hidden = true;
                                // A field-local dropdown moves with its parent. Release Select2's
                                // ancestor lock and allow native wheel chaining at list boundaries.
                                select.on('select2:open', () => queueMicrotask(() => {
                                    select.parents().off('scroll.select2.' + select.data('select2').id);
                                    field.find('.select2-results__options').off('mousewheel');
                                }));
                                field.find('label').on('click', event => {
                                    event.preventDefault();
                                    select.select2('open');
                                });
                            });
                        }, { once: true });
                    })();
                </script>
                <div id="log-entries">
                    @include('admin_layout.log-entries')
                </div>
            </div>
        </div>
    </section>
    <script>
        (() => {
            const list = document.getElementById('log-entries');
            const status = document.getElementById('logs-status');
            const hasOpenRow = () => list.querySelector('.logs-toggle[aria-expanded="true"]');
            list.addEventListener('click', event => {
                const button = event.target.closest('.logs-expandable')?.querySelector('.logs-toggle');
                if (!button || (event.detail && window.getSelection()?.toString())) return;
                const detail = document.getElementById(button.getAttribute('aria-controls'));
                detail.hidden = !detail.hidden;
                button.setAttribute('aria-expanded', String(!detail.hidden));
                if (status) status.textContent = hasOpenRow() ? 'Auto-refresh paused' : 'Auto-refresh every minute';
            });
            @if ($page === 1)
                const paused = () => document.hidden || hasOpenRow() ||
                    (list.contains(document.activeElement) && document.activeElement.matches(':focus-visible')) ||
                    window.getSelection()?.toString();

                async function refreshLogs() {
                    try {
                        if (paused()) return;
                        const response = await fetch(window.location.href, {
                            headers: { 'X-Log-Entries': '1' },
                            cache: 'no-store',
                            redirect: 'error',
                            signal: AbortSignal.timeout(15000)
                        });
                        if (!response.ok || response.headers.get('X-Log-Entries') !== '1') throw new Error();
                        const html = await response.text();
                        if (!paused()) {
                            list.innerHTML = html;
                            status.textContent = 'Auto-refresh every minute';
                        }
                    } catch {
                        status.textContent = 'Refresh failed. Retrying in a minute.';
                    } finally {
                        window.setTimeout(refreshLogs, 60000);
                    }
                }

                window.setTimeout(refreshLogs, 60000);
            @endif
        })();
    </script>
@endsection
