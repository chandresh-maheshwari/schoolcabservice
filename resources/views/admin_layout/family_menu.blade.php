@php
    $schoolPanelLink = $isSchoolUser && $schoolSlug;
    $familyLinks = [
        ['child.index', 'Child', 'Child Listing', 'child', 'red'],
        ['parent.index', 'Parent', 'Parent Listing', 'users', 'blue'],
        ['subscriptions.index', 'Subscription', 'Subscription Listing', 'calendar-check-o', 'orange'],
    ];
@endphp
@foreach ($familyLinks as [$linkRoute, $label, $description, $icon, $color])
    @if ($can($linkRoute === 'subscriptions.index' ? 'child.index' : $linkRoute))
        <a href="{{ $schoolPanelLink ? route('school.' . $linkRoute, ['schoolSlug' => $schoolSlug]) : route($linkRoute) }}"
           class="menu-item text-decoration-none">
            <div class="menu-icon icon-{{ $color }}"><i class="fa fa-{{ $icon }}"></i></div>
            <div class="menu-content">
                <h6>{{ $label }}</h6>
                <p>{{ $description }}</p>
            </div>
        </a>
    @endif
@endforeach
