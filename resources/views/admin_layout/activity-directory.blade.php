@php
    $appIcons = [
        'pickup_pin' => ['icon-purple', 'fa-key'],
        'other' => ['icon-blue', 'fa-list-ul'],
        'contacts' => ['icon-green', 'fa-address-book'],
        'sessions' => ['icon-purple', 'fa-sign-in-alt'],
        'driver_app' => ['icon-yellow', 'fa-user-tie'],
        'parent_app' => ['icon-blue', 'fa-users'],
        'checklist' => ['icon-green', 'fa-clipboard-check'],
        'trip' => ['icon-teal', 'fa-route'],
        'pickup_drop' => ['icon-orange', 'fa-map-marked-alt'],
        'emergency' => ['icon-red', 'fa-exclamation-triangle'],
        'replacement' => ['icon-blue', 'fa-exchange-alt'],
        'child' => ['icon-red', 'fa-child'],
        'pickup_stop' => ['icon-orange', 'fa-map-marker-alt'],
        'leave' => ['icon-yellow', 'fa-calendar-minus'],
        'subscription' => ['icon-purple', 'fa-id-card'],
        'feedback' => ['icon-yellow', 'fa-star'],
        'support' => ['icon-teal', 'fa-headset'],
    ];
    $activityIcons = [
        'vehicle_type' => ['icon-blue', 'fa-car'],
        'vehicle' => ['icon-green', 'fa-cab'],
        'driver' => ['icon-yellow', 'fa-user-tie'],
        'school' => ['icon-yellow', 'fa-school'],
        'route' => ['icon-red', 'fa-route'],
        'package_detail' => ['icon-yellow', 'fa-box'],
        'emergency_type' => ['icon-black', 'fa-list-alt'],
        'emergency_incident' => ['icon-black', 'fa-exclamation'],
        'rating' => ['icon-red', 'fa-star'],
        'stop_pickup' => ['icon-Orange', 'fa-stop-circle'],
        'driver_vehicle_history' => ['icon-green', 'fa-history'],
        'child' => ['icon-red', 'fa-child'],
        'parent' => ['icon-blue', 'fa-users'],
        'subscription_payment' => ['icon-green', 'fa-credit-card'],
    ];
@endphp
<div id="activity-directory" hidden>
    <input type="search" placeholder="Search modules" aria-label="Search activity log modules" autocomplete="off">
    <div class="activity-groups">
        @foreach (\App\Support\LogModules::ACTIVITY as $group => $items)
            @continue($group === 'Mobile apps')
            <section data-directory="modules" aria-label="{{ $group }}">
                @foreach ($items as $item)
                    @php
                        [$color, $icon] = $activityIcons[$item] ?? ['icon-blue', 'fa-history'];
                        $label = \App\Support\LogModules::activityLabel($item);
                    @endphp
                    <a class="menu-item text-decoration-none" href="{{ route('activityLog.module', ['module' => $item]) }}"
                       @if (request()->route('module') === $item) aria-current="page" @endif>
                        <div class="menu-icon {{ $color }}" aria-hidden="true"><i class="fa {{ $icon }}"></i></div>
                        <div class="menu-content">
                            <h6>{{ \App\Support\LogModules::menuLabel($item) }}</h6>
                            <p>View {{ $label }} activity</p>
                        </div>
                    </a>
                @endforeach
            </section>
        @endforeach
        @foreach (\App\Support\LogModules::APP_SECTIONS as $appKey => $sections)
            @php
                $hiddenSections = ['notifications', 'other'];
            @endphp
            @foreach (array_chunk(\Illuminate\Support\Arr::except($sections, $hiddenSections), 4, true) as $chunk)
                <section data-directory="{{ $appKey }}" aria-label="{{ \App\Support\LogModules::menuLabel($appKey) }}" hidden>
                    @foreach ($chunk as $key => $definition)
                        @php
                            [$color, $icon] = $appIcons[$key === 'profile' ? $appKey : $key];
                        @endphp
                        <a class="menu-item text-decoration-none"
                           href="{{ route('activityLog.module', ['module' => $appKey, 'section' => $key]) }}"
                           @if (request()->route('module') === $appKey && request('section', '') === $key) aria-current="page" @endif>
                            <div class="menu-icon {{ $color }}" aria-hidden="true"><i class="fas {{ $icon }}"></i></div>
                            <div class="menu-content">
                                <h6>{{ $definition[0] }}</h6>
                                <p>{{ \App\Support\LogModules::menuLabel($appKey) }}</p>
                            </div>
                        </a>
                    @endforeach
                </section>
            @endforeach
        @endforeach
        <p class="activity-empty" hidden>No matching modules.</p>
    </div>
</div>
<style>
    .activity-submenu .activity-choices { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
    .activity-submenu .activity-choices .menu-item { min-width:0; border:0; text-align:left; background:white; }
    .activity-submenu .activity-choices .menu-item:hover,
    .activity-submenu [data-log-group][aria-expanded=true] { background:#f2f5ff; }
    #activity-toggle strong { font-size:15px; font-weight:600; }
    #activity-toggle .activity-hint { display:block; color:#687694; font-size:13px; margin-top:3px; }
    [data-log-group][aria-expanded=true] .la-angle-down { transform:rotate(180deg); }
    #activity-directory { padding:12px 0 0; border-top:1px solid #e2e6f0; }
    #activity-directory input { width:100%; border:1px solid #cbd3e8; border-radius:8px; padding:10px 12px; font-size:14px; }
    #activity-directory .activity-groups {
        display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));
        gap:18px; max-height:min(450px,max(180px,calc(100dvh - 340px))); overflow-y:auto; overscroll-behavior:contain; margin-top:14px;
    }
    #activity-directory .menu-item { display:flex; align-items:center; min-height:66px; margin-bottom:6px; }
    #activity-directory .menu-icon { flex-shrink:0; }
    [data-log-group] .la-angle-down { margin-left:auto; padding:0 8px; }
    #activity-directory [hidden] { display:none !important; }
    #activity-directory a:hover, #activity-directory a[aria-current] { background:#edf1ff; color:#30376f; }
    @media (max-width: 740px) {
        .activity-submenu .activity-choices { grid-template-columns:1fr; }
        #activity-directory { padding:10px 0; }
    }
</style>
<script>
    (() => {
        const toggles = document.querySelectorAll('.activity-choices [data-log-group]');
        let active;
        const panel = document.getElementById('activity-directory');
        const search = panel.querySelector('input');
        const groups = [...panel.querySelectorAll('section')];
        function filterModules() {
            const query = search.value.trim().toLowerCase();
            for (const group of groups) {
                if (group.dataset.directory !== active.dataset.logGroup) {
                    group.hidden = true;
                    continue;
                }
                const links = [...group.querySelectorAll('a')];
                for (const link of links) link.hidden = !link.querySelector("h6").textContent.toLowerCase().includes(query);
                group.hidden = links.every(link => link.hidden);
            }
            panel.querySelector('.activity-empty').hidden = groups.some(group => !group.hidden);
        }
        toggles.forEach(toggle => toggle.addEventListener('click', () => {
            panel.hidden = active === toggle && !panel.hidden;
            active?.setAttribute('aria-expanded', 'false');
            active = toggle;
            toggle.setAttribute('aria-expanded', String(!panel.hidden));
            search.value = '';
            filterModules();
            if (!panel.hidden) search.focus({ preventScroll: true });
        }));
        search.addEventListener('input', filterModules);
        panel.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                active.click();
                active.focus();
            }
        });
    })();
</script>
