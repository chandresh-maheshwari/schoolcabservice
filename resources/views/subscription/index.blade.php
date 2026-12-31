@extends('admin_layout.index')

@section('content')
    <div class="section-breadcrumb">
        <div class="breadcrumb-wrapper pb-0">
            <div class="container">
                <nav aria-label="breadcrumb-nav">
                    <ol class="breadcrumb breadcrumb-style-2 my-20">
                        <li class="breadcrumb-item">
                            <a class="breadcrumbLink" href="{{ request()->route('schoolSlug') ? route('school.dashboard', ['schoolSlug' => request()->route('schoolSlug')]) : route('admin_layout.index') }}">Dashboard</a>
                        </li>
                        <li class="breadcrumb-item breadcrumb-item-style-2 active" aria-current="page">Subscription</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h4 class="about-us-listing-header">Subscription Listing</h4>
            </div>

            <div class="card-body">
                @php
                    $headers = ['Sr No.', 'Child Name', 'Package Name', 'Start Date', 'Expiry Date', 'Status'];
                    if (!$schoolPanel) {
                        array_splice($headers, 1, 0, ['School Name']);
                    }
                    $DatbleVariable = [
                        'TableHader' => '',
                        'TableId' => 'subscriptionTable',
                        'TableCreateRoute' => '',
                        'TableDeleteRoute' => '',
                        'TableRestoreRoute' => '',
                        'TableColumnName' => $headers,
                        'rightActionButton' => ['toolbarSpacer'],
                    ];
                @endphp
                <x-datatable :tablevar="$DatbleVariable" class="w-100" />
            </div>
        </div>
    </div>

    <script src="{{ asset('js/datatables_cherrypik.js') }}?v={{ filemtime(public_path('js/datatables_cherrypik.js')) }}"></script>
    <script>
        $(document).ready(function () {
            DatatableRenderFunction('#subscriptionTable', @json(url()->current()), 'GET',
                true, true, null, location, true, true, true, false, 'subscriptions', 5);
        });
    </script>
@endsection
