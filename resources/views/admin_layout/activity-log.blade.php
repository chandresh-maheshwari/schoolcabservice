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
                @include('admin_layout.log-filters', [
                    'errorLog' => true, 'section' => null,
                    'filterUrl' => route('activityLog.index'), 'resetUrl' => route('activityLog.index'),
                ])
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
