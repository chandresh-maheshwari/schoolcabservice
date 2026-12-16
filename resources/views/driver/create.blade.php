@extends('admin_layout.index')

@section('content')
    @include('partials.toaster')

    <div class="section-breadcrumb">
        <div class="breadcrumb-wrapper pb-0">
            <div class="container">
                <nav aria-label="breadcrumb-nav">
                    <ol class="breadcrumb breadcrumb-style-2 my-20">
                        <li class="breadcrumb-item">
                            <a class="breadcrumbLink" href="{{ route('admin_layout.index') }}">Dashboard</a>
                        </li>
                        <li class="breadcrumb-item breadcrumb-item-style-2 active">
                            Add Driver Detail
                        </li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h4 class="about-us-create-header">Add Driver Details</h4>
            </div>

            <div class="card-body">
                <style>
                    #driverForm .password-input-group {
                        position: relative;
                    }

                    #driverForm .password-input-group .form-control {
                        padding-right: 42px;
                    }

                    #driverForm .password-input-group .input-group-append {
                        position: absolute;
                        right: 14px;
                        top: 50%;
                        transform: translateY(-50%);
                        display: flex;
                        align-items: center;
                        z-index: 3;
                    }

                    #driverForm .password-input-group .input-group-text {
                        border: 0;
                        background: transparent;
                        padding: 0;
                        min-height: auto;
                        color: #2d336b;
                        cursor: pointer;
                    }
                </style>
                <form id="driverForm" enctype="multipart/form-data">
                    @csrf

                    <div class="form-group">
                        <label>School <span style="color:red;">*</span></label>
                        @if (!empty($isSchoolUser) && !empty($defaultSchoolId))
                            <input type="hidden" name="school_id" id="school_id" value="{{ $defaultSchoolId }}">
                            <input type="text" class="form-control" value="{{ $defaultSchoolName ?? 'School' }}" disabled>
                        @else
                            <select class="form-control" name="school_id" id="school_id">
                                <option value="">Select School</option>
                                @foreach ($schools as $school)
                                    <option value="{{ $school->id }}" {{ (int) old('school_id', $defaultSchoolId ?? 0) === (int) $school->id ? 'selected' : '' }}>
                                        {{ $school->school_name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    {{-- Vehicle  --}}
                    <div class="form-group">
                        <label>Vehicle <span style="color:red;">*</span></label>
                        <select class="form-control" name="vehicle_id" id="vehicle_id">
                            <option value="">Select Vehicle</option>

                            @foreach ($vehicle as $type)
                                <option value="{{ $type->id }}" data-school-id="{{ (int) ($type->effective_school_id ?? 0) }}">
                                    {{ $type->vehicle_number }}
                                    @if ($type->vehicleType)
                                        / {{ $type->vehicleType->vehicle_type }}
                                    @endif
                                </option>
                            @endforeach

                        </select>
                    </div>

                    {{-- Aadhaar Card Image --}}
                    <div class="form-group">
                        <label>Aadhaar Card Image / PDF Front Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 × 600 pixels)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="adherImageBtn"
                            onclick="document.getElementById('adher_card_iamge').click();">Upload File</button>
                        <input type="file" id="adher_card_iamge" name="adher_card_iamge"
                            accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf"
                            style="display:none;" onchange="previewImage2(event)">
                        <span id="imageName2"></span>

                    </div>
                    <div id="dlt_btn_div" class="dlt_btn_div" style="display: none;">
                        <img id="imagePreview2" src="#" alt="Image Preview"
                            style="display: none; width: 100px; height: 100px; margin-top: 10px;">
                        <button type="button" class="btn" style="display: none" id="removeImageBtn2"><i
                                class="fas fa-trash"></i></button>
                    </div>

                    @include('driver.partials.document-autofill', ['documentType' => 'aadhaar', 'extraInputIds' => ['adher_card_back_image']])
                    <div class="form-group">
                        <label>Aadhaar Card Image / PDF Back Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 � 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="adherBackImageBtn"
                            onclick="document.getElementById('adher_card_back_image').click();">Upload File</button>
                        <input type="file" id="adher_card_back_image" name="adher_card_back_image"
                            accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf" style="display:none;"
                            onchange="document.getElementById('adherBackImageName').textContent = this.files && this.files[0] ? this.files[0].name : '';">
                        <span id="adherBackImageName"></span>
                    </div>
                    {{-- Driver Name --}}
                    <div class="form-group">
                        <label>Driver Name <span style="color:red;">*</span></label>
                        <input type="text" class="form-control" id="driver_name" name="driver_name" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label>Current Address</label>
                        <textarea class="form-control" id="current_address" name="current_address" rows="3" maxlength="1000" autocomplete="off"></textarea>
                    </div>
                    {{-- Adhger Number --}}
                    <div class="form-group">
                        <label>Aadhaar Number <span style="color:red;">*</span></label>
                        <input type="text" class="form-control" id="adher_no" name="adher_no" data-aadhaar-input="true" autocomplete="off">
                    </div>


                    {{-- License Image --}}
                    <div class="form-group">
                        <label>License Image / PDF Front Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 × 600 pixels)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="licenseImageBtn"
                            onclick="document.getElementById('license_image').click();">Upload File</button>
                        <input type="file" id="license_image" name="license_image" accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf"
                            style="display:none;" onchange="previewImage1(event)">
                        <span id="imageName1"></span>
                    </div>
                    <div id="dlt_btn_div" class="dlt_btn_div" style="display: none;">
                        <img id="imagePreview1" src="#" alt="Image Preview"
                            style="display: none; width: 100px; height: 100px; margin-top: 10px;">
                        <button type="button" class="btn" style="display: none" id="removeImageBtn1"><i
                                class="fas fa-trash"></i></button>
                    </div>
                    @include('driver.partials.document-autofill', ['documentType' => 'license', 'extraInputIds' => ['license_back_image']])
                    <div class="form-group">
                        <label>Driving License Image / PDF Back Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 � 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="licenseBackImageBtn"
                            onclick="document.getElementById('license_back_image').click();">Upload File</button>
                        <input type="file" id="license_back_image" name="license_back_image" accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf"
                            style="display:none;" onchange="document.getElementById('licenseBackImageName').textContent = this.files && this.files[0] ? this.files[0].name : '';">
                        <span id="licenseBackImageName"></span>
                    </div>

                    {{-- License Number --}}
                    <div class="form-group">
                        <label>License Number <span style="color:red;">*</span></label>
                        <input type="text" class="form-control" id="license_no" name="license_no" autocomplete="off">
                    </div>

                    {{-- License Expiry --}}
                    <div class="form-group">
                        <label>License Expiry Date <span style="color:red;">*</span></label>
                        <input type="text" class="form-control app-date-picker" name="license_expiry_date" id="license_expiry_date" data-not-past="true" data-field-label="License Expiry Date"
                            placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off">

                    </div>



                    <div class="form-group">
                        <label>Login Email <span style="color:red;">*</span></label>
                        <input type="email" class="form-control" id="login_email" name="login_email" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label>Login Username <span style="color:red;">*</span></label>
                        <input type="text" class="form-control" id="login_username" name="login_username" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label>Password <span style="color:red;">*</span></label>
                        <div class="input-group password-input-group">
                            <input type="password" class="form-control" id="password" name="password" autocomplete="new-password">
                            <div class="input-group-append">
                                <span class="input-group-text" onclick="togglePassword('password')">
                                    <i class="fa fa-eye" id="togglePasswordIcon"></i>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Confirm Password <span style="color:red;">*</span></label>
                        <div class="input-group password-input-group">
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
                            <div class="input-group-append">
                                <span class="input-group-text" onclick="togglePassword('password_confirmation')">
                                    <i class="fa fa-eye" id="toggleConfirmPasswordIcon"></i>
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- Driver Phone --}}
                    <div class="form-group">
                        <label>Driver Phone <span style="color:red;">*</span></label>
                        <input type="tel" class="form-control" id="driver_phone" name="driver_phone" minlength="10"
                            maxlength="11" pattern="[0-9]{10,11}" placeholder="Enter 10 or 11 digit number" required
                            autocomplete="off">
                    </div>

                    {{-- Driver Image --}}
                    <div class="form-group">
                        <label>Driver Image <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 636 × 424 pixels)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="driverImageBtn"
                            onclick="document.getElementById('driver_image').click();">Driver Upload Image</button>
                        <input type="file" id="driver_image" name="driver_image" accept="image/*" style="display:none;"
                            onchange="previewImage(event)">
                        <span id="imageName"></span>
                    </div>
                    <div id="dlt_btn_div" class="dlt_btn_div" style="display: none;">
                        <img id="imagePreview" src="#" alt="Image Preview"
                            style="display: none; width: 100px; height: 100px; margin-top: 10px;">
                        <button type="button" class="btn" style="display: none" id="removeImageBtn"><i
                                class="fas fa-trash"></i></button>
                    </div>

                    {{-- Emergency Number --}}
                    <div class="form-group">
                        <label>Emergency Number (optional)</label>
                        <input type="tel" class="form-control" id="emergency_phone" name="emergency_phone"
                            minlength="10" maxlength="11" pattern="[0-9]{10,11}" placeholder="Enter 10 or 11 digit number"
                            autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label>Experience Year <span style="color:red;">*</span></label>
                        <input type="number" class="form-control" id="experience_years" name="experience_years"
                            autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label>Joining Date <span style="color:red;">*</span></label>
                        <input type="text" class="form-control app-date-picker" name="joining_date" id="joining_date" data-picker-placement="above" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off">

                    </div>
                    <button type="button" class="btn btn-primary app-submit-button" id="submitBtn">Submit</button>
                    <a href="{{ route('driver.index') }}" class="btn btn-secondary app-cancel-button">Cancel</a>
                </form>
            </div>
        </div>
    </div>

    {{-- JS --}}
    <script>
        window.togglePassword = function(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.closest('.password-input-group').querySelector('i');

            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        };

        $('#submitBtn').on('click', function() {

            $('.error-message').remove();
            let formData = new FormData(document.getElementById('driverForm'));
            let isValid = true;

            function showError(el, msg) {
                const $field = $(el);
                const $target = $field.closest('.input-group').length ? $field.closest('.input-group') : $field;
                $target.after('<span class="error-message" style="color:red;">' + msg + '</span>');
                isValid = false;
            }

            if (!formData.get('driver_name')) showError('#driver_name', 'Driver Name is required');
            if (!formData.get('school_id')) showError('#school_id', 'School is required');
            if (!formData.get('login_email')) showError('#login_email', 'Login Email is required');
            if (!formData.get('login_username')) showError('#login_username', 'Login Username is required');
            if (!formData.get('password')) showError('#password', 'Password is required');
            if (!formData.get('password_confirmation')) showError('#password_confirmation', 'Confirm Password is required');
            if (formData.get('password') && formData.get('password_confirmation') && formData.get('password') !== formData.get('password_confirmation')) {
                showError('#password_confirmation', 'Password and Confirm Password must match');
            }
            let vehicleSelect = document.getElementById('vehicle_id');
            let vehicleValue = vehicleSelect.value;

            if (vehicleValue === "") {
                $('#vehicle_id').after(
                    '<span class="error-message" style="color:red;">Vehicle is required</span>'
                );
                isValid = false;
            }
            if (!formData.get('driver_phone')) showError('#driver_phone', 'Driver Phone is required');
            if (!formData.get('license_no')) showError('#license_no', 'License Number is required');
            if (!formData.get('license_expiry_date')) showError('#license_expiry_date',
                'License Expiry Date is required');
            else if (!window.parseDisplayDate(formData.get('license_expiry_date'))) showError('#license_expiry_date', 'Use date format DD/MM/YYYY');
            else if (window.isDisplayDateBeforeToday(formData.get('license_expiry_date'))) showError('#license_expiry_date', 'License Expiry Date cannot be before ' + window.getTodayDisplayDate());
            if (!formData.get('adher_no')) showError('#adher_no', 'Aadhaar Number is required.');
            else if (!window.isValidAadhaarNumber(formData.get('adher_no'))) showError('#adher_no', 'Aadhaar Number must be 12 digits in format 1122 3364 9658');
            if (!formData.get('experience_years')) showError('#experience_years',
                'Experience Year is required');
            if (!formData.get('joining_date')) showError('#joining_date',
                'Joining Date is required');
            else if (!window.parseDisplayDate(formData.get('joining_date'))) showError('#joining_date', 'Use date format DD/MM/YYYY');


            function isValidPositive(value) {
                return /^[a-zA-Z0-9]+$/.test(value);
            }

            if (!isValidPositive($('input[name="driver_phone"]').val())) {}

            if (!isValidPositive($('input[name="emergency_phone"]').val())) {}

            if (!isValidPositive($('input[name="license_no"]').val())) {}
            if (!isValidPositive($('input[name="adher_no"]').val())) {}
            if (!isValidPositive($('input[name="experience_years"]').val())) {}


            function onlyPhoneDigits(el) {
                el.value = el.value.replace(/\D/g, '').slice(0, 11);
            }

            document.getElementById('driver_phone').addEventListener('input', function() {
                onlyPhoneDigits(this);
            });

            document.getElementById('emergency_phone').addEventListener('input', function() {
                onlyPhoneDigits(this);
            });
            var imageInput = document.getElementById('driver_image');
            var imagePreview = document.getElementById('imagePreview');
            var imageError = document.getElementById('imageError');
            var currentImageSrc = imagePreview.getAttribute('src') || "";
            var isDefaultImage = currentImageSrc.includes('Default.jpg');
            // console.log(!imageInput.files.length && isDefaultImage);
            if (!imageInput.files.length && (isDefaultImage || currentImageSrc == "#" || currentImageSrc == "")) {
                // if (!imageInput.files.length && isDefaultImage) {
                // if (!formData.get('image') || !formData.get('image').name) {
                $('#driverImageBtn').after(
                    '<span class="error-message" style="color: red;">Driver Image is required.</span>');
                isValid = false;
            }
            var imageInput1 = document.getElementById('license_image');
            var imagePreview1 = document.getElementById('imagePreview1');
            var imageError1 = document.getElementById('imageError');
            var currentImageSrc1 = imagePreview1.getAttribute('src') || "";
            var isDefaultImage1 = currentImageSrc1.includes('Default.jpg');
            // console.log(!imageInput.files.length && isDefaultImage);
            if (!imageInput1.files.length && (isDefaultImage1 || currentImageSrc1 == "#" || currentImageSrc1 == "")) {
                // if (!imageInput.files.length && isDefaultImage) {
                // if (!formData.get('image') || !formData.get('image').name) {
                $('#licenseImageBtn').after(
                    '<span class="error-message" style="color: red;">License Image is required.</span>');
                isValid = false;
            }
            var imageInput2 = document.getElementById('adher_card_iamge');
            var imagePreview2 = document.getElementById('imagePreview2');
            var imageError2 = document.getElementById('imageError');
            var currentImageSrc2 = imagePreview2.getAttribute('src') || "";
            var isDefaultImage2 = currentImageSrc2.includes('Default.jpg');
            // console.log(!imageInput.files.length && isDefaultImage);
            if (!imageInput2.files.length && (isDefaultImage2 || currentImageSrc2 == "#" || currentImageSrc2 == "")) {
                // if (!imageInput.files.length && isDefaultImage) {
                // if (!formData.get('image') || !formData.get('image').name) {
                $('#adherImageBtn').after(
                    '<span class="error-message" style="color: red;">Aadhaar Card front image or PDF is required.</span>');
                isValid = false;
            }
            if (!window.hasRequiredDocumentUpload('adher_card_back_image')) {
                showError('#adherBackImageBtn', 'Aadhaar Card back image or PDF is required.');
            }
            if (window.areSelectedFilesSame('#adher_card_iamge', '#adher_card_back_image')) {
                showError('#adherBackImageBtn', 'Aadhaar front and back images cannot be the same.');
            }
            if (!window.hasRequiredDocumentUpload('license_back_image')) {
                showError('#licenseBackImageBtn', 'Driving License Back Image is required.');
            }
            if (window.areSelectedFilesSame('#license_image', '#license_back_image')) {
                showError('#licenseBackImageBtn', 'Driving license front and back images cannot be the same.');
            }
            if (!isValid) return;

            Swal.fire({
                title: 'Please wait...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch('{{ route('api.driver.store') }}', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': $('input[name="_token"]').val(),
                        'Accept': 'application/json'
                    }
                })
                .then(async res => {

                    let data;
                    try {
                        data = await res.json();
                    } catch (e) {
                        throw 'Invalid server response';
                    }

                    if (!res.ok || data.success === false) {

                        let errorMsg = data.message || 'Something went wrong';

                        if (data.errors) {
                            errorMsg = Object.values(data.errors)[0][0];
                        }

                        throw errorMsg;
                    }

                    return data;
                })
                .then(data => {
                    Swal.close();

                    notify('success', 'Driver created successfully!');
                    setTimeout(() => {
                        window.location.href = '{{ route('driver.index') }}';
                    }, 1500);
                })
                .catch(error => {
                    Swal.close();

                    notify(
                        'error',
                        typeof error === 'string' ?
                        error :
                        (error.message || 'Unexpected error')
                    );
                });
        });

        /* REAL-TIME ERROR REMOVE */
        $(document).on('input change', 'input, select', function() {
            $(this).closest('.form-group').find('.error-message').remove();
        });

        document.getElementById('driver_image').addEventListener('change', function() {
            $('#driverImageBtn').next('.error-message').remove();
        })

        document.getElementById('license_image').addEventListener('change', function() {
            $('#licenseImageBtn').next('.error-message').remove();
        });
        document.getElementById('adher_card_iamge').addEventListener('change', function() {
            $('#adherImageBtn').next('.error-message').remove();
        });

        // function isPastDate(selectedDate) {
        //     const today = new Date();
        //     today.setHours(0, 0, 0, 0); // remove time

        //     const inputDate = new Date(selectedDate);
        //     return inputDate < today;
        // }

        // // RC Expiry
        // $('#license_expiry_date').on('change', function() {
        //     if (isPastDate(this.value)) {
        //         alert('License Expiry Date cannot be in the past');
        //         this.value = '';
        //     }
        // });

        const allowedRegex = /^[a-zA-Z0-9]+$/;

        // real-time typing + paste validation
        $('input[name="driver_phone"], input[name="emergency_phone"], input[name="license_no"], input[name="adher_no"], input[name="experience_years"]')
            .on('input', function() {

                let value = this.value;

                // remove all non-alphanumeric characters
                let cleanedValue = value.replace(/[^a-zA-Z0-9]/g, '');

                if (value !== cleanedValue) {
                    this.value = cleanedValue;
                }
            });

        document.getElementById('removeImageBtn').addEventListener('click', function() {
            window.clearImageSelection({
                imagePreviewSelector: '#imagePreview',
                imageNameSelector: '#imageName',
                imageInputSelector: '#driver_image',
                removeImageBtnSelector: '#removeImageBtn'
            });
        });

        document.getElementById('removeImageBtn1').addEventListener('click', function() {
            window.clearImageSelection({
                imagePreviewSelector: '#imagePreview1',
                imageNameSelector: '#imageName1',
                imageInputSelector: '#license_image',
                removeImageBtnSelector: '#removeImageBtn1'
            });
        });
        document.getElementById('removeImageBtn2').addEventListener('click', function() {
            window.clearImageSelection({
                imagePreviewSelector: '#imagePreview2',
                imageNameSelector: '#imageName2',
                imageInputSelector: '#adher_card_iamge',
                removeImageBtnSelector: '#removeImageBtn2'
            });
        });

        $(document).ready(function() {
            var $schoolSelect = $('#school_id');
            var $vehicleSelect = $('#vehicle_id');

            function schoolHasRealOptions() {
                if (!$schoolSelect.length || !$schoolSelect.is('select')) {
                    return true;
                }

                return Array.from($schoolSelect[0].options || []).some(function(option) {
                    return String(option.value || '').trim() !== '';
                });
            }

            function shouldShowSchoolEmptyAlert() {
                return !schoolHasRealOptions() && @json(empty($hasAnySchools));
            }

            function showSchoolEmptyAlert() {
                Swal.fire({
                    icon: 'warning',
                    title: 'Alert',
                    text: 'No schools are currently available. Please add a school first to continue.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'OK'
                });
            }

            function showEmptyAlert() {
                Swal.fire({
                    icon: 'warning',
                    title: 'Alert',
                    text: 'No vehicles available. Please add a vehicle first.',
                    confirmButtonColor: '#3085d6',
                    confirmButtonText: 'OK'
                });
            }

            if ($schoolSelect.length && $schoolSelect.is('select')) {
                if ($schoolSelect.hasClass("select2-hidden-accessible")) {
                    $schoolSelect.on('select2:opening', function(e) {
                        if (shouldShowSchoolEmptyAlert()) {
                            e.preventDefault();
                            showSchoolEmptyAlert();
                        }
                    });
                } else {
                    $schoolSelect.on('mousedown', function(e) {
                        if (shouldShowSchoolEmptyAlert()) {
                            e.preventDefault();
                            $(this).blur();
                            showSchoolEmptyAlert();
                            return false;
                        }
                    });
                }
            }

            $(document).on('mousedown click', '.common-select2, .nice-select, .select2-container', function(e) {
                if (!shouldShowSchoolEmptyAlert()) {
                    return;
                }

                var $wrapper = $(this);
                var isSchoolWrapper = $wrapper.is($schoolSelect.prev('.common-select2'))
                    || $wrapper.is($schoolSelect.next('.nice-select'))
                    || $wrapper.is($schoolSelect.next('.select2'))
                    || $wrapper.closest('.nice-select, .common-select2, .select2').is($schoolSelect.prev('.common-select2'))
                    || $wrapper.closest('.nice-select, .common-select2, .select2').is($schoolSelect.next('.nice-select'))
                    || $wrapper.closest('.nice-select, .common-select2, .select2').is($schoolSelect.next('.select2'));

                if (!isSchoolWrapper) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                showSchoolEmptyAlert();
                return false;
            });

            // Check if Select2 is initialized
            if ($vehicleSelect.hasClass("select2-hidden-accessible")) {
                $vehicleSelect.on('select2:opening', function(e) {
                    if (this.options.length <= 1) {
                        e.preventDefault();
                        showEmptyAlert();
                    }
                });
            } else {
                // Native select fallback
                $vehicleSelect.on('mousedown', function(e) {
                    if (this.options.length <= 1) {
                        e.preventDefault();
                        $(this).blur();
                        showEmptyAlert();
                        return false;
                    }
                });
            }
        });
    </script>
<script src="{{ asset('js/driver-document-parser.js') }}?v={{ filemtime(public_path('js/driver-document-parser.js')) }}"></script>
<script src="{{ asset('js/driver-document-ocr.js') }}?v={{ filemtime(public_path('js/driver-document-ocr.js')) }}"></script>
@endsection


