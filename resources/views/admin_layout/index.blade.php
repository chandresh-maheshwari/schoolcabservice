{{-- @extends('admin_layout.header')


@section('content') --}}
@include('admin_layout.header')

<body>
    <style>
        :root {
            --admin-navbar-height: 64px;
        }

        html, body {
            height: 100%;
        }

        body {
            min-height: 100vh;
        }

        .container-scroller {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .container-fluid.page-body-wrapper {
            flex: 1 0 auto;
            display: flex;
            flex-direction: column;
            min-height: calc(100vh - var(--admin-navbar-height));
        }

        .main-panel {
            flex: 1 0 auto;
            display: flex;
            flex-direction: column;
            min-height: calc(100vh - var(--admin-navbar-height));
        }

        .content-wrapper {
            flex: 1 0 auto;
            min-height: 0;
        }

        .footer {
            margin-top: auto;
        }

        .app-picker-field {
            position: relative;
        }

        .app-picker-field .form-control {
            padding-right: 44px;
        }

        .app-picker-trigger {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);
            width: 30px;
            height: 30px;
            border: 0;
            border-radius: 6px;
            background: transparent;
            color: #6c757d;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 3;
        }

        .app-picker-trigger:hover,
        .app-picker-trigger:focus {
            background: #f3f5ff;
            color: #2f3b8f;
            outline: none;
        }
    </style>
    <div class="container-scroller">
    @include('admin_layout.navbar')
    <!-- partial -->
    <div class="container-fluid page-body-wrapper">
        <div class="main-panel">
            <div class="content-wrapper pb-0">

                @yield('content')

            </div>
            <!-- content-wrapper ends -->
            <!-- partial:partials/_footer.html -->
            @include('admin_layout.footer')
            <!-- partial -->
        </div>
        <!-- main-panel ends -->
    </div>
 </div>
    <link rel="stylesheet" href="{{ asset('assets/css/cherrypik-custom-css/custom.css') }}?v={{ filemtime(public_path('assets/css/cherrypik-custom-css/custom.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/vendors/jquery-ui/jquery-ui.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendors/bootstrap-datepicker/bootstrap-datetimepicker.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/datepicker.css') }}">

    {{-- <script src="{{ asset('assets/vendors/js/vendor.bundle.base.js') }}"></script> --}}
  <!-- Core JS Files -->

   <!-- <script src="{{ asset('assets/js/core/bootstrap.bundle.min.js') }}"></script> -->
  {{-- <script src="{{ asset('assets/js/plugins/perfect-scrollbar.jquery.min.js') }}"></script> --}}
    {{-- <script src="{{ asset('assets/js/plugins/chartjs.min.js') }}"></script> --}}
  <script src="{{ asset('assets/js/plugins/bootstrap-notify.js') }}"></script>
  {{-- <script src="{{ asset('assets/js/now-ui-dashboard.min.js?v=1.5.0') }}" type="text/javascript"></script> --}}
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
  {{-- <script src="{{ asset('js/datatables.js') }}"></script> --}}
  <script src="https://cdn.jsdelivr.net/npm/moment@2.29.1/moment.min.js"></script>
  <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js"></script>
<!-- Plugin js for this page -->
<script src="{{ asset('assets/vendors/jquery-bar-rating/jquery.barrating.min.js') }}"></script>
<script src="{{ asset('assets/vendors/chart.js/Chart.min.js') }}"></script>
<script src="{{ asset('assets/js/adminJs/jquery.cookie.js') }}" type="text/javascript"></script>

    {{-- <link rel="stylesheet" href="{{ asset('assets/vendors/select2/select2.min.js')}}" /> --}}

<!-- End plugin js for this page -->
<script src="{{ asset('assets/js/adminJs/notify.js') }}"></script>
<!-- inject:js -->
<script src="{{ asset('assets/js/adminJs/off-canvas.js') }}"></script>
<script src="{{ asset('assets/js/adminJs/hoverable-collapse.js') }}"></script>
<script src="{{ asset('assets/js/adminJs/misc.js') }}"></script>
<script src="{{ asset('assets/js/adminJs/settings.js') }}?v={{ filemtime(public_path('assets/js/adminJs/settings.js')) }}"></script>
<script src="{{ asset('assets/js/adminJs/todolist.js') }}"></script>
<script src="{{ asset('js/common_js.js') }}?v={{ filemtime(public_path('js/common_js.js')) }}"></script>
<script src="{{ asset('assets/vendors/jquery-ui/jquery-ui.js') }}"></script>
<script src="{{ asset('assets/vendors/bootstrap-datepicker/bootstrap-datetimepicker.min.js') }}"></script>
<!-- endinject -->

<!-- Custom js for this page -->




    <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>


  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <script>
    window.parseDisplayDate = function (value) {
        const raw = String(value || '').trim();
        if (!raw) return null;

        let match = raw.match(/^(\d{2})\/(\d{2})\/(\d{2}|\d{4})$/);
        if (match) {
            const yearValue = match[3];
            const year = yearValue.length === 2 ? (2000 + parseInt(yearValue, 10)) : parseInt(yearValue, 10);
            const date = new Date(year, parseInt(match[2], 10) - 1, parseInt(match[1], 10));
            return Number.isNaN(date.getTime()) ? null : date;
        }

        match = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (match) {
            const date = new Date(parseInt(match[1], 10), parseInt(match[2], 10) - 1, parseInt(match[3], 10));
            return Number.isNaN(date.getTime()) ? null : date;
        }

        return null;
    };

    window.parseDisplayDateTime = function (value) {
        const raw = String(value || '').trim();
        if (!raw) return null;

        let match = raw.match(/^(\d{2})\/(\d{2})\/(\d{2}|\d{4})\s+(\d{1,2}):(\d{2})(?:\s*(AM|PM|am|pm))?$/);
        if (match) {
            const yearValue = match[3];
            const year = yearValue.length === 2 ? (2000 + parseInt(yearValue, 10)) : parseInt(yearValue, 10);
            let hours = parseInt(match[4], 10);
            const minutes = parseInt(match[5], 10);
            const meridian = String(match[6] || '').toUpperCase();

            if (meridian === 'AM' || meridian === 'PM') {
                if (hours === 12) {
                    hours = meridian === 'AM' ? 0 : 12;
                } else if (meridian === 'PM') {
                    hours += 12;
                }
            }

            const date = new Date(year, parseInt(match[2], 10) - 1, parseInt(match[1], 10), hours, minutes);
            return Number.isNaN(date.getTime()) ? null : date;
        }

        match = raw.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/);
        if (match) {
            const date = new Date(parseInt(match[1], 10), parseInt(match[2], 10) - 1, parseInt(match[3], 10), parseInt(match[4], 10), parseInt(match[5], 10));
            return Number.isNaN(date.getTime()) ? null : date;
        }

        return null;
    };

    window.startOfToday = function () {
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        return today;
    };

    window.getTodayDisplayDate = function () {
        const today = new Date();
        const day = String(today.getDate()).padStart(2, '0');
        const month = String(today.getMonth() + 1).padStart(2, '0');
        const year = String(today.getFullYear());
        return `${day}/${month}/${year}`;
    };

    window.isDisplayDateBeforeToday = function (value) {
        const parsedDate = window.parseDisplayDate(value);
        if (!parsedDate) {
            return false;
        }

        const normalizedDate = new Date(parsedDate);
        normalizedDate.setHours(0, 0, 0, 0);

        return normalizedDate < window.startOfToday();
    };

    window.isDisplayDateAfterToday = function (value) {
        const parsedDate = window.parseDisplayDate(value);
        if (!parsedDate) {
            return false;
        }

        const normalizedDate = new Date(parsedDate);
        normalizedDate.setHours(0, 0, 0, 0);

        return normalizedDate > window.startOfToday();
    };

    window.normalizeAadhaarDigits = function (value) {
        return String(value || '').replace(/\D/g, '').slice(0, 12);
    };

    window.formatAadhaarValue = function (value) {
        const digits = window.normalizeAadhaarDigits(value);
        const parts = [];

        if (digits.length > 0) {
            parts.push(digits.slice(0, Math.min(4, digits.length)));
        }
        if (digits.length > 4) {
            parts.push(digits.slice(4, Math.min(8, digits.length)));
        }
        if (digits.length > 8) {
            parts.push(digits.slice(8, Math.min(12, digits.length)));
        }

        return parts.join(' ');
    };

    window.isValidAadhaarNumber = function (value) {
        return window.normalizeAadhaarDigits(value).length === 12;
    };

    window.getSelectedFileSignature = function (inputSelector) {
        const input = document.querySelector(inputSelector);
        const file = input && input.files && input.files[0] ? input.files[0] : null;
        if (!file) {
            return '';
        }

        return [
            String(file.name || '').toLowerCase(),
            String(file.size || ''),
            String(file.lastModified || ''),
            String(file.type || '').toLowerCase()
        ].join('|');
    };

    window.areSelectedFilesSame = function (firstInputSelector, secondInputSelector) {
        const first = window.getSelectedFileSignature(firstInputSelector);
        const second = window.getSelectedFileSignature(secondInputSelector);
        return first !== '' && second !== '' && first === second;
    };

    window.showDocumentValidationMessage = function (message) {
        if (window.driverFormErrors) return window.driverFormErrors.documentError(message);
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({
                icon: 'error',
                title: 'Invalid file',
                text: message
            });
            return;
        }

        alert(message);
    };

    window.clearDocumentFileUi = function (input) {
        input.dispatchEvent(new Event('document-upload-cleared', { bubbles: true }));
        const emptyName = input.dataset.backResetByFront === 'true' ? '' : 'No image';
        const relatedNames = {
            rc_back_image: 'rcBackImageName',
            adher_card_back_image: 'adherBackImageName',
            license_back_image: 'licenseBackImageName',
            child_adhaar_card_back_image: 'childAdherBackImageName',
            father_adhaar_card_back_image: 'fatherAdherBackImageName',
            mother_adhaar_card_back_image: 'motherAdherBackImageName'
        };

        const exactName = relatedNames[input.id];
        if (exactName && document.getElementById(exactName)) {
            document.getElementById(exactName).textContent = emptyName;
        }

        if (input.id && input.id.endsWith('_child_adhaar_card_back_image')) {
            const modalPrefix = input.id.slice(0, -'_child_adhaar_card_back_image'.length);
            const modalName = document.getElementById(modalPrefix + '_imageNameBack');
            if (modalName) {
                modalName.textContent = emptyName;
            }
        }

        const preview = document.querySelector('[data-document-preview-for="' + input.id + '"]');
        if (preview) {
            preview.remove();
        }
        const uploadGroup = input.closest('.form-group, .add-child-upload-card');
        if (uploadGroup) {
            uploadGroup.querySelectorAll('span[id*="imageName" i], .add-child-file-name').forEach(name => { name.textContent = emptyName; });
        }
        const savedPreview = document.querySelector('[data-saved-document-preview-for="' + input.id + '"]');
        if (savedPreview) {
            const resetByFront = input.dataset.backResetByFront === 'true';
            savedPreview.hidden = resetByFront;
            if (resetByFront) savedPreview.style.setProperty('display', 'none', 'important');
        }
        if (input.dataset.backResetByFront === 'true') {
            const group = input.closest('.form-group, .add-child-upload-card');
            if (group) {
                group.querySelectorAll('img').forEach(image => {
                    image.removeAttribute('src');
                    image.style.display = 'none';
                });
                group.querySelectorAll('.dlt_btn_div').forEach(preview => preview.style.setProperty('display', 'none', 'important'));
                group.querySelectorAll('.add-child-file-name, span[id*="ImageName"], span[id*="imageName"]').forEach(name => { name.textContent = ''; });
            }
        }
    };

    window.hasRequiredDocumentUpload = function (inputId) {
        const input = document.getElementById(inputId);
        if (!input) return false;
        if (input.files && input.files.length) return true;
        if (input.dataset.backResetByFront === 'true') return false;
        const preview = document.querySelector('[data-saved-document-preview-for="' + inputId + '"]');
        const image = preview && preview.querySelector('img');
        return !!(preview && !preview.hidden && image && image.getAttribute('src') && image.getClientRects().length);
    };

    window.showSelectedDocumentPreview = function (input) {
        const file = input && input.files && input.files[0] ? input.files[0] : null;
        const oldPreview = document.querySelector('[data-document-preview-for="' + input.id + '"]');
        if (oldPreview) {
            oldPreview.remove();
        }

        if (!file) {
            return;
        }

        const savedPreview = document.querySelector('[data-saved-document-preview-for="' + input.id + '"]');
        if (savedPreview) {
            savedPreview.hidden = true;
        }

        const existingPreview = document.getElementById(input.id.replace(/_back_image$/, '_back_preview'));
        if (existingPreview) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'dlt_btn_div mt-2';
        wrapper.dataset.documentPreviewFor = input.id;

        const isPdf = /\.pdf$/i.test(file.name) || file.type === 'application/pdf';
        if (isPdf) {
            const label = document.createElement('span');
            label.className = 'text-muted';
            label.textContent = 'PDF selected';
            wrapper.appendChild(label);
        } else {
            const image = document.createElement('img');
            image.alt = 'Image Preview';
            image.style.maxWidth = '100px';
            image.style.maxHeight = '100px';
            image.style.display = 'inline-block';
            image.src = URL.createObjectURL(file);
            image.onload = function () {
                URL.revokeObjectURL(image.src);
            };
            wrapper.appendChild(image);
        }

        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'btn btn-sm';
        removeButton.style.marginLeft = '10px';
        removeButton.style.display = 'inline-block';
        removeButton.innerHTML = '<i class="fas fa-trash fa-2x" style="color: #000;"></i>';
        removeButton.addEventListener('click', function () {
            input.value = '';
            window.clearDocumentFileUi(input);
        });
        wrapper.appendChild(removeButton);

        const anchor = input.nextElementSibling || input;
        anchor.insertAdjacentElement('afterend', wrapper);
    };

    window.initBackDocumentPreviews = function (scope) {
        const root = scope || document;
        const selector = [
            '#rc_back_image',
            '#adher_card_back_image',
            '#license_back_image',
            '#child_adhaar_card_back_image',
            '#father_adhaar_card_back_image',
            '#mother_adhaar_card_back_image',
            'input[type="file"][id$="_back_image"]',
            'input[type="file"][id$="_child_adhaar_card_back_image"]'
        ].join(',');

        root.querySelectorAll(selector).forEach(function (input) {
            if (input.dataset.backPreviewBound === 'true') {
                return;
            }
            input.dataset.backPreviewBound = 'true';
            input.addEventListener('change', function () {
                window.showSelectedDocumentPreview(input);
            });
            input.addEventListener('document-file-cleared', function () {
                window.clearDocumentFileUi(input);
            });
        });
    };

    window.cssEscapeId = function (id) {
        if (window.CSS && typeof window.CSS.escape === 'function') {
            return window.CSS.escape(id);
        }

        return String(id || '').replace(/([ #;?%&,.+*~':"!^$[\]()=>|/@])/g, '\\$1');
    };

    window.findFrontDocumentInput = function (backInput) {
        if (!backInput || !backInput.id) {
            return null;
        }

        const id = backInput.id;
        const candidates = [];
        if (id === 'adher_card_back_image') {
            candidates.push('adher_card_iamge', 'adher_card_image');
        }

        if (id.endsWith('_back_image')) {
            candidates.push(id.replace(/_back_image$/, '_image'));
        }
        if (id.includes('_card_back_image')) {
            candidates.push(id.replace('_card_back_image', '_card_image'));
        }
        if (id.includes('_adhaar_card_back_image')) {
            candidates.push(id.replace('_adhaar_card_back_image', '_adhaar_card_image'));
        }
        if (id.includes('_adher_card_back_image')) {
            candidates.push(id.replace('_adher_card_back_image', '_adher_card_iamge'));
            candidates.push(id.replace('_adher_card_back_image', '_adher_card_image'));
        }

        const fileScope = backInput.form || document;
        for (const candidate of candidates.filter(Boolean)) {
            const input = Array.from(fileScope.querySelectorAll('input[type="file"]')).find(file => file.id === candidate);
            if (input && input.type === 'file') {
                return input;
            }
        }

        return null;
    };

    document.addEventListener('change', function (event) {
        const front = event.target;
        if (!front || front.type !== 'file' || !front.files || !front.files.length) return;
        const root = front.form || document;
        root.querySelectorAll('input[type="file"][id$="_back_image"]').forEach(function (back) {
            if (window.findFrontDocumentInput(back) !== front) return;
            back.value = '';
            back.dataset.backResetByFront = 'true';
            Object.keys(back.dataset).forEach(key => {
                if (/^(?:scanned|aadhaar|documentValidation)/.test(key)) delete back.dataset[key];
            });
            window.clearDocumentFileUi(back);
            back.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }, true);

    // Browsers do not emit change when the same front file is selected again.
    // Start the picker empty, retaining the existing selection on cancellation.
    const documentFrontPickerFiles = new WeakMap();
    document.addEventListener('click', function (event) {
        const front = event.target;
        if (!front || front.type !== 'file' || !front.files || !front.files.length) return;
        const root = front.form || document;
        const hasBack = Array.from(root.querySelectorAll('input[type="file"][id$="_back_image"]'))
            .some(back => window.findFrontDocumentInput(back) === front);
        if (!hasBack) return;
        documentFrontPickerFiles.set(front, Array.from(front.files));
        front.value = '';
    }, true);
    document.addEventListener('cancel', function (event) {
        const front = event.target;
        const files = documentFrontPickerFiles.get(front);
        if (!files) return;
        const transfer = new DataTransfer();
        files.forEach(file => transfer.items.add(file));
        front.files = transfer.files;
        documentFrontPickerFiles.delete(front);
    }, true);
    document.addEventListener('change', function (event) {
        documentFrontPickerFiles.delete(event.target);
    }, true);

    window.bindDifferentDocumentFiles = function (firstInputSelector, secondInputSelector, message) {
        const firstInput = document.querySelector(firstInputSelector);
        const secondInput = document.querySelector(secondInputSelector);

        if (!firstInput || !secondInput || firstInput.dataset.sameFileBound === 'true' || secondInput.dataset.sameFileBound === 'true') {
            return;
        }

        firstInput.dataset.sameFileBound = 'true';
        secondInput.dataset.sameFileBound = 'true';

        const validate = function (changedInput) {
            if (!window.areSelectedFilesSame(firstInputSelector, secondInputSelector)) {
                return;
            }

            changedInput.value = '';
            window.clearDocumentFileUi(changedInput);
            changedInput.dispatchEvent(new Event('document-file-cleared', { bubbles: true }));
            window.showDocumentValidationMessage(message);
        };

        firstInput.addEventListener('change', function () {
            validate(firstInput);
        });
        secondInput.addEventListener('change', function () {
            validate(secondInput);
        });
    };

    window.initDocumentSideFileValidation = function (scope) {
        const root = scope || document;
        const pairs = [
            ['#rc_image', '#rc_back_image', 'RC front and back images cannot be the same. Please upload the correct back side image.'],
            ['#adher_card_iamge', '#adher_card_back_image', 'Aadhaar front and back images cannot be the same. Please upload the correct back side image.'],
            ['#child_adhaar_card_image', '#child_adhaar_card_back_image', 'Child Aadhaar front and back images cannot be the same. Please upload the correct back side image.'],
            ['#father_adhaar_card_image', '#father_adhaar_card_back_image', 'Father Aadhaar front and back images cannot be the same. Please upload the correct back side image.'],
            ['#mother_adhaar_card_image', '#mother_adhaar_card_back_image', 'Mother Aadhaar front and back images cannot be the same. Please upload the correct back side image.'],
            ['#father_adhaar_card_image', '#mother_adhaar_card_image', 'Father and Mother Aadhaar front images cannot be the same. Upload Aadhaar documents for different people.'],
            ['#father_adhaar_card_back_image', '#mother_adhaar_card_back_image', 'Father and Mother Aadhaar back images cannot be the same. Upload Aadhaar documents for different people.']
        ];

        pairs.forEach(function (pair) {
            if (root.querySelector(pair[0]) && root.querySelector(pair[1])) {
                window.bindDifferentDocumentFiles(pair[0], pair[1], pair[2]);
            }
        });

        root.querySelectorAll('input[type="file"][id$="_back_image"]').forEach(function (backInput) {
            const frontInput = window.findFrontDocumentInput(backInput);
            if (frontInput) {
                window.bindDifferentDocumentFiles(
                    '#' + window.cssEscapeId(frontInput.id),
                    '#' + window.cssEscapeId(backInput.id),
                    'Front and back images cannot be the same. Please upload the correct back side image.'
                );
            }
        });

        root.querySelectorAll('input[type="file"][id$="_child_adhaar_card_image"]').forEach(function (frontInput) {
            const prefix = frontInput.id.slice(0, -'_child_adhaar_card_image'.length);
            const backSelector = '#' + prefix + '_child_adhaar_card_back_image';
            if (root.querySelector(backSelector)) {
                window.bindDifferentDocumentFiles('#' + frontInput.id, backSelector, 'Child Aadhaar front and back images cannot be the same. Please upload the correct back side image.');
            }
        });
    };

    window.validateAadhaarDocumentPairs = function (scope) {
        const root = scope || document;
        const backInputs = root.querySelectorAll('input[type="file"][id*="adhaar"][id$="_back_image"], input[type="file"][id*="adher"][id$="_back_image"], input[type="file"][id$="_child_adhaar_card_back_image"]');

        for (const backInput of backInputs) {
            const frontInput = window.findFrontDocumentInput(backInput);
            if (!frontInput) {
                continue;
            }

            const frontNumber = window.normalizeAadhaarDigits(frontInput.dataset.scannedAadhaarNumber || '');
            const backNumber = window.normalizeAadhaarDigits(backInput.dataset.scannedAadhaarNumber || '');

            const frontSelected = frontInput.files && frontInput.files.length;
            const backSelected = backInput.files && backInput.files.length;
            const fieldId = String(frontInput.id || '').toLowerCase();
            const owner = fieldId.includes('father') ? 'Father'
                : fieldId.includes('mother') ? 'Mother'
                : fieldId.includes('child') ? 'Child' : 'Driver';
            const label = owner + ' Aadhaar';
            for (const [selected, input, side, number] of [
                [frontSelected, frontInput, 'front', frontNumber],
                [backSelected, backInput, 'back', backNumber]
            ]) {
                if (!selected || (input.dataset.aadhaarVerified === 'true' && input.dataset.aadhaarSide === side)) continue;
                const message = input.dataset.aadhaarReading === 'true'
                    ? label + ' ' + side + ' image is still being read. Please wait until verification finishes.'
                    : !number
                        ? label + ' number could not be verified from the ' + side + ' image. Read that image again or select a clearer image showing the complete 12-digit number.'
                        : label + ' ' + side + ' side could not be verified. Please select the correct ' + side + ' image.';
                window.showDocumentValidationMessage(message);
                return false;
            }

            if (frontSelected && backSelected && (!frontNumber || !backNumber || frontNumber !== backNumber)) {
                window.showDocumentValidationMessage(label + ' front and back image numbers do not match. Please upload both sides of the same ' + owner.toLowerCase() + ' Aadhaar card.');
                return false;
            }
        }

        return true;
    };

    window.validateMatchingDocumentPairs = function (scope) {
        const root = scope || document;
        const pairs = [
            ['#license_image', '#license_back_image', 'Driving licence'],
            ['#rc_image', '#rc_back_image', 'RC book']
        ];

        for (const [frontSelector, backSelector, label] of pairs) {
            const frontInput = root.querySelector(frontSelector);
            const backInput = root.querySelector(backSelector);
            if (!frontInput || !backInput) continue;

            const frontSelected = frontInput.files && frontInput.files.length;
            const backSelected = backInput.files && backInput.files.length;
            // On edit, an old saved front/back file cannot be OCR-read again
            // from the browser. Enforce the comparison whenever both sides
            // are being uploaded in this request.
            if (!frontSelected || !backSelected) continue;

            if (frontSelector === '#rc_image' && window.DriverDocumentParser) {
                let frontIdentity = null, backIdentity = null;
                try {
                    frontIdentity = JSON.parse(frontInput.dataset.scannedRcIdentity || 'null');
                    backIdentity = JSON.parse(backInput.dataset.scannedRcIdentity || 'null');
                } catch (error) {}
                const pair = window.DriverDocumentParser.matchRcIdentity(frontIdentity, backIdentity);
                if (!pair.valid) {
                    window.showDocumentValidationMessage(pair.reason === 'mismatch'
                        ? 'RC front and back belong to different vehicles. Upload the matching RC back side.'
                        : 'RC images must show a readable matching registration, chassis or engine number before saving.');
                    return false;
                }
                continue;
            }

            const frontNumber = window.normalizeVehicleDocumentNumber(frontInput.dataset.scannedDocumentNumber || '');
            const backNumber = window.normalizeVehicleDocumentNumber(backInput.dataset.scannedDocumentNumber || '');
            if (frontSelector === '#license_image') {
                if (frontNumber && backNumber && frontNumber !== backNumber) {
                    window.showDocumentValidationMessage(label + ' front and back numbers do not match. Upload both sides of the same document.');
                    return false;
                }
                // Some licence backs do not print the number, and OCR may
                // only recover the holder name. Same-person validation below
                // still requires Aadhaar and licence names to match.
                continue;
            }
            if (!frontNumber || !backNumber) {
                window.showDocumentValidationMessage(label + ' number could not be read from both front and back files. Upload clear images that show the same document number.');
                return false;
            }
            if (frontNumber !== backNumber) {
                window.showDocumentValidationMessage(label + ' front and back numbers do not match. Upload both sides of the same document.');
                return false;
            }
        }
        return true;
    };

    window.normalizeVehicleDocumentNumber = function (value) {
        return String(value || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    };

    window.validateVehicleDocumentMatch = function (scope) {
        const root = scope || document;
        const rcInput = root.querySelector('#rc_image');
        const insuranceInput = root.querySelector('#insurance_image');
        const vehicleField = root.querySelector('#vehicle_number');
        if (!rcInput || !insuranceInput || !vehicleField) return true;

        const enteredVehicleNumber = window.normalizeVehicleDocumentNumber(vehicleField.value);
        const rcField = root.querySelector('#rc_number');
        const enteredRcNumber = window.normalizeVehicleDocumentNumber(rcField && rcField.value);
        if (enteredVehicleNumber && enteredRcNumber && enteredVehicleNumber !== enteredRcNumber) {
            window.showDocumentValidationMessage('RC Number must match the Vehicle Number. Please enter the registration number printed on the RC book.');
            return false;
        }
        const documents = [
            {input: rcInput, label: 'RC'},
            {input: insuranceInput, label: 'Insurance'}
        ];

        for (const document of documents) {
            if (!document.input.files || !document.input.files.length) continue;
            const scannedVehicleNumber = window.normalizeVehicleDocumentNumber(document.input.dataset.scannedVehicleNumber);
            if (!scannedVehicleNumber) {
                window.showDocumentValidationMessage(document.label + ' document vehicle number could not be read. Upload a clear document showing the registration number.');
                return false;
            }
            if (enteredVehicleNumber && scannedVehicleNumber !== enteredVehicleNumber) {
                window.showDocumentValidationMessage(document.label + ' document vehicle number does not match the Vehicle Number field. Please upload documents for the same vehicle.');
                return false;
            }
        }

        const rcNumber = window.normalizeVehicleDocumentNumber(rcInput.dataset.scannedVehicleNumber);
        const insuranceNumber = window.normalizeVehicleDocumentNumber(insuranceInput.dataset.scannedVehicleNumber);
        if (rcNumber && insuranceNumber && rcNumber !== insuranceNumber) {
            window.showDocumentValidationMessage('RC and insurance documents belong to different vehicles. Upload documents with the same vehicle registration number.');
            return false;
        }
        return true;
    };

    window.normalizeDocumentPersonName = function (value, preserveOrder = false) {
        const ignored = new Set(['MR', 'MRS', 'MS', 'MISS', 'DR', 'SHRI', 'SMT']);
        return String(value || '')
            .toUpperCase()
            .replace(/[^A-Z\s]/g, ' ')
            .split(/\s+/)
            .filter(part => part && !ignored.has(part))
            .sort((left, right) => preserveOrder ? 0 : left.localeCompare(right))
            .join(' ');
    };

    window.documentPersonNamesMatch = function (first, second) {
        let left = window.normalizeDocumentPersonName(first).split(' ').filter(Boolean);
        let right = window.normalizeDocumentPersonName(second).split(' ').filter(Boolean);
        if (!left.length || !right.length) return false;
        if (left.length !== right.length) {
            // OCR may join a printed first/surname into one word. Keep
            // their printed order when checking this whitespace difference.
            if (left.length !== 1 && right.length !== 1) return false;
            const a = window.normalizeDocumentPersonName(first, true).replace(/ /g, '');
            const b = window.normalizeDocumentPersonName(second, true).replace(/ /g, '');
            if (Math.min(a.length, b.length) < 8) return false;
            const separated = left.length > 1 ? left : right;
            const collapsed = left.length === 1 ? a : b;
            if (separated.some(token => token.length < 5 && !collapsed.includes(token))) return false;
            left = [a]; right = [b];
        }
        let differences = 0;
        for (let index = 0; index < left.length; index++) {
            let a = left[index], b = right[index];
            if (a === b) continue;
            // Allow one OCR/spelling character in a longer name token;
            // short names, initials and additional/missing names stay strict.
            if (++differences > 1 || Math.min(a.length, b.length) < 5 || Math.abs(a.length - b.length) > 1) return false;
            if (a.length > b.length) [a, b] = [b, a];
            let i = 0, j = 0, edits = 0;
            while (i < a.length && j < b.length) {
                if (a[i] === b[j]) { i++; j++; continue; }
                if (++edits > 1) return false;
                if (a.length === b.length) i++;
                j++;
            }
            if (edits + (a.length - i) + (b.length - j) > 1) return false;
        }
        return true;
    };

    window.validateDriverDocumentNames = function (scope) {
        const root = scope || document;
        const aadhaarInput = root.querySelector('#adher_card_iamge');
        const licenseInput = root.querySelector('#license_image');
        if (!aadhaarInput || !licenseInput) return true;

        const aadhaarSelected = aadhaarInput.files && aadhaarInput.files.length;
        const licenseSelected = licenseInput.files && licenseInput.files.length;
        if (!aadhaarSelected || !licenseSelected) return true;

        const aadhaarName = window.normalizeDocumentPersonName(aadhaarInput.dataset.scannedDriverName);
        const licenseName = window.normalizeDocumentPersonName(licenseInput.dataset.scannedDriverName);
        if (!aadhaarName || !licenseName) {
            const missing = !aadhaarName && !licenseName ? 'Aadhaar and driving licence' : !aadhaarName ? 'Aadhaar' : 'driving licence';
            window.showDocumentValidationMessage('Driver name could not be read from the ' + missing + '. Upload a clear front image showing the full name.');
            return false;
        }
        const aadhaarDob = aadhaarInput.dataset.scannedDateOfBirth || '';
        const licenseDob = licenseInput.dataset.scannedDateOfBirth || '';
        if (aadhaarDob && licenseDob && aadhaarDob !== licenseDob) {
            window.showDocumentValidationMessage('Date of birth does not match between Aadhaar and driving licence. Check and upload documents for the same driver.');
            return false;
        }
        // Some Aadhaar cards include a third name omitted from the licence.
        // Require both printed licence names and an identical full birth date.
        const aadhaarParts = aadhaarName.split(' ');
        const licenceParts = licenseName.split(' ');
        if (aadhaarDob && aadhaarDob === licenseDob && aadhaarParts.length === 3
            && licenceParts.length === 2 && licenceParts[0] !== licenceParts[1]
            && licenceParts.every(part => part.length >= 2 && aadhaarParts.includes(part))) return true;
        if (!window.documentPersonNamesMatch(aadhaarInput.dataset.scannedDriverName, licenseInput.dataset.scannedDriverName)) {
            window.showDocumentValidationMessage('The names read from Aadhaar and the driving licence do not match. Check both front images and upload documents for the same driver.');
            return false;
        }
        const samePrintedName = window.normalizeDocumentPersonName(aadhaarInput.dataset.scannedDriverName, true).replace(/ /g, '')
            === window.normalizeDocumentPersonName(licenseInput.dataset.scannedDriverName, true).replace(/ /g, '');
        if (aadhaarName !== licenseName && !samePrintedName && (!aadhaarDob || !licenseDob)) {
            window.showDocumentValidationMessage('Names have a small spelling difference. Date of birth must be readable on both front images to verify the driver.');
            return false;
        }
        return true;
    };

    window.validateParentAadhaarOwners = function (scope) {
        const root = scope || document;
        const fatherField = root.querySelector('#father_aadhaar_number');
        const motherField = root.querySelector('#mother_aadhaar_number');
        if (!fatherField || !motherField) return true;

        const fatherInput = root.querySelector('#father_adhaar_card_image');
        const motherInput = root.querySelector('#mother_adhaar_card_image');
        const fatherNumber = window.normalizeAadhaarDigits(
            (fatherInput && fatherInput.dataset.scannedAadhaarNumber) || fatherField.value
        );
        const motherNumber = window.normalizeAadhaarDigits(
            (motherInput && motherInput.dataset.scannedAadhaarNumber) || motherField.value
        );

        if (fatherNumber.length === 12 && fatherNumber === motherNumber) {
            window.showDocumentValidationMessage('Father and Mother Aadhaar cards cannot be the same. Upload Aadhaar documents for different people.');
            return false;
        }
        return true;
    };

    function stopDriverDocumentError(event, form) {
        if (!window.driverFormErrors || !form.matches('#driverForm, #editDriverForm')) return false;
        const check = window.validateDriverDocumentPairs?.(form);
        if (check && !check.valid) {
            window.driverFormErrors.documentError(check.message, check.documentInput);
        } else if (window.validateDriverDocumentNames(form)) {
            return false;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        return true;
    }

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form || form.tagName !== 'FORM') return;
        if (window.driverFormErrors && stopDriverDocumentError(event, form)) return;
        const aadhaarValid = !window.validateAadhaarDocumentPairs || window.validateAadhaarDocumentPairs(form);
        const matchingDocumentsValid = !window.validateMatchingDocumentPairs || window.validateMatchingDocumentPairs(form);
        const driverNamesValid = !window.validateDriverDocumentNames || window.validateDriverDocumentNames(form);
        const vehicleDocumentsValid = !window.validateVehicleDocumentMatch || window.validateVehicleDocumentMatch(form);
        const parentAadhaarValid = !window.validateParentAadhaarOwners || window.validateParentAadhaarOwners(form);
        if (!aadhaarValid || !matchingDocumentsValid || !driverNamesValid || !vehicleDocumentsValid || !parentAadhaarValid) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('click', function (event) {
        const button = event.target && event.target.closest ? event.target.closest('button, input[type="button"], input[type="submit"]') : null;
        if (!button || !button.form) {
            return;
        }

        if (window.driverFormErrors && (button.type === 'submit' || button.id === 'submitBtn' || button.id === 'updateBtn')
            && stopDriverDocumentError(event, button.form)) return;
        const isSubmitAction = button.type === 'submit' || button.id === 'submitBtn' || /SubmitBtn$/i.test(button.id || '');
        if (isSubmitAction) {
            const form = button.form;
            const aadhaarValid = !window.validateAadhaarDocumentPairs || window.validateAadhaarDocumentPairs(form);
            const matchingDocumentsValid = !window.validateMatchingDocumentPairs || window.validateMatchingDocumentPairs(form);
            const vehicleDocumentsValid = !window.validateVehicleDocumentMatch || window.validateVehicleDocumentMatch(form);
            const driverNamesValid = !window.validateDriverDocumentNames || window.validateDriverDocumentNames(form);
            const parentAadhaarValid = !window.validateParentAadhaarOwners || window.validateParentAadhaarOwners(form);
            if (!aadhaarValid || !matchingDocumentsValid || !vehicleDocumentsValid || !driverNamesValid || !parentAadhaarValid) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        if (window.initDocumentSideFileValidation) {
            window.initDocumentSideFileValidation(document);
        }
        if (window.initBackDocumentPreviews) {
            window.initBackDocumentPreviews(document);
        }
    });

    window.initAppDatePickers = function (scope) {
        const $scope = scope ? $(scope) : $(document);

        function formatDateInputValue(rawValue) {
            const digits = String(rawValue || '').replace(/\D/g, '').slice(0, 8);
            const parts = [];

            if (digits.length > 0) {
                parts.push(digits.slice(0, Math.min(2, digits.length)));
            }
            if (digits.length > 2) {
                parts.push(digits.slice(2, Math.min(4, digits.length)));
            }
            if (digits.length > 4) {
                parts.push(digits.slice(4, Math.min(8, digits.length)));
            }

            return parts.join('/');
        }

        function formatDateTimeInputValue(rawValue) {
            const normalized = String(rawValue || '').toUpperCase().replace(/[^0-9APM]/g, '');
            const digits = normalized.replace(/\D/g, '').slice(0, 12);
            const dateDigits = digits.slice(0, 8);
            const timeDigits = digits.slice(8, 12);
            const formattedDate = formatDateInputValue(dateDigits);
            const meridianToken = normalized.includes('PM') ? 'PM' : (normalized.includes('AM') ? 'AM' : '');

            if (!timeDigits.length) {
                return meridianToken ? (formattedDate + ' ' + meridianToken).trim() : formattedDate;
            }

            const timeParts = [];
            timeParts.push(timeDigits.slice(0, Math.min(2, timeDigits.length)));
            if (timeDigits.length > 2) {
                timeParts.push(timeDigits.slice(2, Math.min(4, timeDigits.length)));
            }

            const formattedTime = timeParts.join(':');
            return (formattedDate + ' ' + formattedTime + (meridianToken ? ' ' + meridianToken : '')).trim();
        }

        function getCurrentDisplayDateTime() {
            const now = new Date();
            const pad = function (value) {
                return String(value).padStart(2, '0');
            };

            const hours24 = now.getHours();
            const hours12 = hours24 % 12 || 12;
            const meridian = hours24 >= 12 ? 'PM' : 'AM';

            return [
                pad(now.getDate()),
                pad(now.getMonth() + 1),
                now.getFullYear()
            ].join('/') + ' ' + [pad(hours12), pad(now.getMinutes())].join(':') + ' ' + meridian;
        }

        function getDisplayDatePart(rawValue) {
            const raw = String(rawValue || '').trim();
            const match = raw.match(/^(\d{2}\/\d{2}\/\d{4})(?:\s+(\d{1,2}:\d{2}(?:\s*(?:AM|PM|am|pm))?))?$/);
            return match ? match[1] : '';
        }

        function getDisplayTimePart(rawValue, alwaysUseCurrentTime) {
            if (alwaysUseCurrentTime) {
                return getCurrentDisplayDateTime().split(' ').slice(1).join(' ');
            }

            const raw = String(rawValue || '').trim();
            const match = raw.match(/^(\d{2}\/\d{2}\/\d{4})(?:\s+(\d{1,2}:\d{2}(?:\s*(?:AM|PM|am|pm))?))?$/);
            if (match && match[2]) {
                return String(match[2]).toUpperCase();
            }

            return getCurrentDisplayDateTime().split(' ').slice(1).join(' ');
        }

        function ensurePickerTrigger($input, type) {
            if (!$input.parent().hasClass('app-picker-field')) {
                $input.wrap('<div class="app-picker-field"></div>');
            }

            const $wrapper = $input.parent();
            if ($wrapper.find('.app-picker-trigger').length) {
                return;
            }

            const pickerLabel = type === 'datetime-now' ? 'Open date and time picker' : 'Open date picker';
            const $trigger = $('<button type="button" class="app-picker-trigger" aria-label="' + pickerLabel + '" title="' + pickerLabel + '"><i class="fa fa-calendar-alt" aria-hidden="true"></i></button>');

            $trigger.on('click', function (event) {
                event.preventDefault();

                if (type === 'datetime-now') {
                    $input.val(getCurrentDisplayDateTime());
                    $input.data('openFromTrigger', true);

                    if ($input.hasClass('hasDatepicker')) {
                        $input.datepicker('show');
                    }

                    return;
                }

                $input.data('openFromTrigger', true);
                if ($input.hasClass('hasDatepicker')) {
                    $input.datepicker('show');
                }
            });

            $wrapper.append($trigger);
        }

        function positionDatepickerNearTrigger(input, inst) {
            setTimeout(function () {
                const $input = $(input);
                const $trigger = $input.closest('.app-picker-field').find('.app-picker-trigger');
                const $widget = inst && inst.dpDiv ? inst.dpDiv : $('#ui-datepicker-div');

                if (!$trigger.length || !$widget.length) {
                    return;
                }

                const margin = 8;
                const gap = 6;
                const viewportHeight = window.innerHeight;
                const viewportWidth = document.documentElement.clientWidth;
                const triggerRect = $trigger[0].getBoundingClientRect();
                $widget.css({
                    position: 'fixed',
                    maxHeight: Math.max(0, viewportHeight - margin * 2) + 'px',
                    maxWidth: Math.max(0, viewportWidth - margin * 2) + 'px',
                    overflowY: 'auto',
                    boxSizing: 'border-box'
                });
                const widgetWidth = $widget.outerWidth();
                const widgetHeight = $widget.outerHeight();
                const openAbove = $input.is('[data-picker-placement="above"]')
                    || triggerRect.bottom + gap + widgetHeight > viewportHeight - margin;
                const preferredTop = openAbove
                    ? triggerRect.top - widgetHeight - gap
                    : triggerRect.bottom + gap;
                const top = Math.max(margin, Math.min(preferredTop, viewportHeight - widgetHeight - margin));
                const left = Math.max(margin, Math.min(triggerRect.right - widgetWidth, viewportWidth - widgetWidth - margin));

                $widget.css({
                    top: top + 'px',
                    left: left + 'px'
                });
            }, 0);
        }

        function isFutureOnlyDateField($input) {
            return $input.is('[data-not-past="true"]') || /expiry_date/i.test(String($input.attr('name') || ''));
        }

        function isPastOnlyDateField($input) {
            return $input.is('[data-not-future="true"]') || /date_of_birth/i.test(String($input.attr('name') || ''));
        }

        function getTodayDisplayDate() {
            return window.getTodayDisplayDate();
        }

        function attachNoPastDateValidation($input) {
            if ($input.data('noPastDateBound')) {
                return;
            }

            const fieldLabel = $input.data('field-label') || $input.closest('.form-group').find('label').first().text().replace('*', '').trim() || 'Date';

            $input.data('noPastDateBound', true);

            $input.on('change blur', function () {
                const currentValue = this.value;
                if (!currentValue) {
                    return;
                }

                if (window.isDisplayDateBeforeToday(currentValue)) {
                    (window.driverFormErrors?.date || window.alert)(fieldLabel + ' cannot be before ' + getTodayDisplayDate());
                    this.value = '';
                    $(this).trigger('focus');
                }
            });
        }

        function attachNoFutureDateValidation($input) {
            if ($input.data('noFutureDateBound')) {
                return;
            }

            const fieldLabel = $input.data('field-label') || $input.closest('.form-group').find('label').first().text().replace('*', '').trim() || 'Date';

            $input.data('noFutureDateBound', true);

            $input.on('change blur', function () {
                const currentValue = this.value;
                if (!currentValue) {
                    return;
                }

                if (window.isDisplayDateAfterToday(currentValue)) {
                    (window.driverFormErrors?.date || window.alert)(fieldLabel + ' cannot be after ' + getTodayDisplayDate());
                    this.value = '';
                    $(this).trigger('focus');
                }
            });
        }

        $scope.find('.app-date-picker').each(function () {
            const $input = $(this);
            const restrictPastDates = isFutureOnlyDateField($input);
            const restrictFutureDates = isPastOnlyDateField($input);
            if ($input.hasClass('hasDatepicker')) {
                if (restrictPastDates) {
                    $input.datepicker('option', 'minDate', 0);
                    attachNoPastDateValidation($input);
                }
                if (restrictFutureDates) {
                    $input.datepicker('option', 'maxDate', 0);
                    attachNoFutureDateValidation($input);
                }
                ensurePickerTrigger($input, 'date');
                return;
            }

            $input.attr({
                autocomplete: 'off',
                maxlength: 10,
                placeholder: 'DD/MM/YYYY'
            }).datepicker({
                dateFormat: 'dd/mm/yy',
                changeMonth: true,
                changeYear: true,
                showButtonPanel: true,
                yearRange: '1900:2100',
                minDate: restrictPastDates ? 0 : null,
                maxDate: restrictFutureDates ? 0 : null,
                beforeShow: function (input, inst) {
                    const $currentInput = $(input);
                    if (!$currentInput.data('openFromTrigger')) {
                        return false;
                    }

                    positionDatepickerNearTrigger(input, inst);
                },
                onChangeMonthYear: function (_year, _month, inst) {
                    positionDatepickerNearTrigger(this, inst);
                },
                onClose: function () {
                    $(this).removeData('openFromTrigger');
                }
            });

            ensurePickerTrigger($input, 'date');
            if (restrictPastDates) {
                attachNoPastDateValidation($input);
            }
            if (restrictFutureDates) {
                attachNoFutureDateValidation($input);
            }

            $input.on('input', function () {
                const formattedValue = formatDateInputValue(this.value);
                if (this.value !== formattedValue) {
                    this.value = formattedValue;
                }
            });
        });

        $scope.find('.app-datetime-picker').each(function () {
            const $input = $(this);
            const useCurrentDateTimeOnly = $input.is('[data-default-now="true"]');

            if ($input.hasClass('hasDatepicker')) {
                ensurePickerTrigger($input, useCurrentDateTimeOnly ? 'datetime-now' : 'date');
                return;
            }

            $input.attr({
                autocomplete: 'off',
                maxlength: 19,
                placeholder: 'DD/MM/YYYY hh:mm AM'
            }).datepicker({
                dateFormat: 'dd/mm/yy',
                changeMonth: true,
                changeYear: true,
                showButtonPanel: true,
                yearRange: '1900:2100',
                beforeShow: function (input, inst) {
                    const $currentInput = $(input);
                    if (!$currentInput.data('openFromTrigger')) {
                        return false;
                    }

                    if ($currentInput.is('[data-default-now="true"]')) {
                        const currentTime = getCurrentDisplayDateTime().split(' ')[1];
                        const currentDate = getDisplayDatePart($currentInput.val()) || getCurrentDisplayDateTime().split(' ')[0];
                        $currentInput.val(currentDate + ' ' + currentTime);
                    }

                    positionDatepickerNearTrigger(input, inst);
                },
                onSelect: function (selectedDate) {
                    const timePart = getDisplayTimePart(this.value, $(this).is('[data-default-now="true"]'));
                    this.value = selectedDate + ' ' + timePart;
                    $(this).trigger('change');
                },
                onChangeMonthYear: function (_year, _month, inst) {
                    positionDatepickerNearTrigger(this, inst);
                },
                onClose: function () {
                    $(this).removeData('openFromTrigger');
                }
            });

            ensurePickerTrigger($input, useCurrentDateTimeOnly ? 'datetime-now' : 'date');

            if ($input.is('[data-default-now="true"]') && !$input.val().trim()) {
                $input.val(getCurrentDisplayDateTime());
            } else if ($input.is('[data-default-now="true"]')) {
                $input.val(getCurrentDisplayDateTime());
            }

            $input.on('input', function () {
                const formattedValue = formatDateTimeInputValue(this.value);
                if (this.value !== formattedValue) {
                    this.value = formattedValue;
                }
            });
        });

        $scope.find('input[data-aadhaar-input="true"], input[name="adher_no"], input[name="father_aadhaar_number"], input[name="mother_aadhaar_number"]').each(function () {
            const $input = $(this);

            $input.attr({
                inputmode: 'numeric',
                maxlength: 16,
                autocomplete: 'off',
                placeholder: 'xxxx xxxx xxxx'
            });

            const formattedValue = window.formatAadhaarValue($input.val());
            if ($input.val() !== formattedValue) {
                $input.val(formattedValue);
            }

            if ($input.data('aadhaarBound')) {
                return;
            }

            $input.data('aadhaarBound', true);
            $input.on('input blur', function () {
                const nextValue = window.formatAadhaarValue(this.value);
                if (this.value !== nextValue) {
                    this.value = nextValue;
                }
            });
        });
    };

    document.addEventListener('DOMContentLoaded', function() {
        window.initAppDatePickers(document);

        // Capture scrolls from the page and nested panels, since scroll does not bubble.
        window.addEventListener('scroll', function (event) {
            const picker = document.getElementById('ui-datepicker-div');
            if (!picker || picker.contains(event.target) || !$(picker).is(':visible')) {
                return;
            }

            $('.app-date-picker.hasDatepicker, .app-datetime-picker.hasDatepicker').datepicker('hide');
        }, { capture: true, passive: true });

        const token = localStorage.getItem('token');
        const tokenExpiredShown = sessionStorage.getItem('tokenExpiredShown');

        if (token && isPageReload()) {
            if (isTokenExpired(token)) {
                refreshAuthToken(false);
            } else {
                sessionStorage.removeItem('tokenExpiredShown');
            }
        }
    });

    function isPageReload() {
        return performance.navigation.type === performance.navigation.TYPE_RELOAD;
    }

    function isTokenExpired(token) {
        try {
            const payload = JSON.parse(atob(token.split('.')[1]));
            const currentTime = Date.now() / 1000;
            console.log('Token Expiration Time:', payload.exp);
            console.log('Current Time:', currentTime);
            return payload.exp < currentTime;
        } catch (e) {
            console.error('Error decoding token:', e);
            return true;
        }
    }

    function refreshAuthToken(showSuccessMessage = true) {
        fetch('{{ route('api.refreshToken') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + localStorage.getItem('token')
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Invalid token');
            }
            return response.json();
        })
        .then(data => {
            if (data.token) {
                localStorage.setItem('token', data.token);
                if (showSuccessMessage) {
                    Swal.fire('Success', 'Token refreshed Successfully', 'success');
                }
            } else {
                Swal.fire('Error', 'Could not refresh token', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            localStorage.removeItem('token');
            deleteAllCookies();
            sessionStorage.clear();
            window.location.href = '{{ route("login") }}';
        });
    }

    function deleteAllCookies() {
        const cookies = document.cookie.split(';');
        for (let i = 0; i < cookies.length; i++) {
            const cookie = cookies[i];
            const eqPos = cookie.indexOf('=');
            const name = eqPos > -1 ? cookie.substr(0, eqPos) : cookie;
            document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/';
        }
    }

    </script>



</body>

<!-- Toastr CSS -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
<!-- Toastr JS -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
@include('partials.toaster')
</html>
