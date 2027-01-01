<form class="logs-filters" action="{{ $filterUrl }}" method="get">
    <div class="logs-date"><label>From Date
        <input type="text" placeholder="DD-MM-YYYY" maxlength="10" autocomplete="off" name="from" value="{{ \App\Support\DateFormat::formatDate($filters['from'] ?? null, '') }}">
    </label></div>
    <div class="logs-date"><label>To Date
        <input type="text" placeholder="DD-MM-YYYY" maxlength="10" autocomplete="off" name="to" value="{{ \App\Support\DateFormat::formatDate($filters['to'] ?? null, '') }}">
    </label></div>
    @if ($errorLog)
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
    @endif
    @if (!empty($sources))
    <div class="logs-select" id="source-field">
        <label for="log-source">Source</label>
        <select id="log-source" name="source" data-select2-off="true">
            <option value="">All Sources</option>
            @foreach ($sources as $source)
                <option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $source }}</option>
            @endforeach
        </select>
    </div>
    @endif
    <div class="logs-filter-actions">
        @if ($section)
            <input type="hidden" name="section" value="{{ $section }}">
        @endif
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <button class="logs-button logs-apply" type="submit">Apply Filters</button>
        <a class="logs-button" href="{{ $resetUrl }}">Reset</a>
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
                    dateFormat: 'dd-mm-yy',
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
                        minDate: window.parseDisplayDate(input.min), maxDate: window.parseDisplayDate(input.max)
                    }).datepicker('setDate', window.parseDisplayDate(input.value)).show();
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
            $('.scb-logs .logs-select select').each(function () {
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
