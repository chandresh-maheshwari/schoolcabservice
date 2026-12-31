{{-- @extends('dashboard.index') --}}
@extends('admin_layout.index')

@section('content')
    @include('partials.toaster')
    @php
        $parentIndexRoute = !empty($isSchoolUser)
            ? route('school.parent.index', ['schoolSlug' => $currentSchoolSlug])
            : route('parent.index');
        $parentUpdateRoute = !empty($isSchoolUser)
            ? route('school.parent.update', ['schoolSlug' => $currentSchoolSlug, 'parent' => $child->id])
            : route('parent.update', $child->id);
        $pinRegenerateRouteTemplate = !empty($isSchoolUser)
            ? route('school.parent.regenerate-pin', [
                'schoolSlug' => $currentSchoolSlug,
                'parent' => $child->id,
                'child' => '__CHILD_ID__',
            ])
            : route('parent.regenerate-pin', [
                'parent' => $child->id,
                'child' => '__CHILD_ID__',
            ]);
        $pinSyncRoute = !empty($isSchoolUser)
            ? route('school.parent.child-pins', [
                'schoolSlug' => $currentSchoolSlug,
                'parent' => $child->id,
            ])
            : route('parent.child-pins', [
                'parent' => $child->id,
            ]);
    @endphp

    <div class="section-breadcrumb">
        <div class="breadcrumb-wrapper pb-0">
            <div class="container">
                <nav aria-label="breadcrumb-nav">
                    <ol class="breadcrumb breadcrumb-style-2 my-20">
                        <li class="breadcrumb-item"><a
                                class="breadcrumbLink"href="{{ route('admin_layout.index') }}">Dashboard</a></li>
                        <li class="breadcrumb-item breadcrumb-item-style-2 active" aria-current="page">Edit Parent
                            Details</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    @include('child.partials.module_tabs', [
        'activeTab' => 'parent',
        'entityIds' => $moduleEntityIds ?? ['parent' => $child->id, 'child' => $linkedChildId ?? null],
    ])

    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h4 class="about-us-create-header">Edit Parent Details</h4>
            </div>
            <div class="card-body">
                <style>
                    #editParentForm .password-input-group {
                        position: relative;
                    }

                    #editParentForm .password-input-group .form-control {
                        padding-right: 42px;
                    }

                    #editParentForm .password-input-group .input-group-append {
                        position: absolute;
                        right: 14px;
                        top: 50%;
                        transform: translateY(-50%);
                        display: flex;
                        align-items: center;
                        z-index: 3;
                    }

                    #editParentForm .password-input-group .input-group-text {
                        border: 0;
                        background: transparent;
                        padding: 0;
                        min-height: auto;
                        color: #2d336b;
                        cursor: pointer;
                    }

                    .parent-pin-tools {
                        margin-bottom: 22px;
                        border: 1px solid #dde5ef;
                        border-left: 4px solid #2C9DD4;
                        border-radius: 8px;
                        overflow: hidden;
                        background: #fff;
                    }

                    .parent-pin-tools__head {
                        display: flex;
                        align-items: center;
                        gap: 10px;
                        justify-content: space-between;
                        padding: 12px 16px;
                        background: #f7fafc;
                        border-bottom: 1px solid #e8edf3;
                        color: #2d336b;
                        font-weight: 700;
                    }

                    .parent-pin-tools__head i {
                        color: #2C9DD4;
                    }

                    .parent-pin-tools__head-left {
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                    }

                    .parent-pin-row {
                        display: grid;
                        grid-template-columns: minmax(160px, 1fr) auto auto;
                        align-items: center;
                        gap: 14px;
                        padding: 14px 16px;
                        border-top: 1px solid #eef2f6;
                    }

                    .parent-pin-row:first-of-type {
                        border-top: 0;
                    }

                    .parent-pin-child {
                        min-width: 0;
                    }

                    .parent-pin-child__name {
                        color: #1f2937;
                        font-weight: 700;
                        line-height: 1.25;
                        overflow: hidden;
                        text-overflow: ellipsis;
                        white-space: nowrap;
                    }

                    .parent-pin-child__meta {
                        color: #6c757d;
                        font-size: 12px;
                        margin-top: 2px;
                    }

                    .parent-pin-value {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        min-width: 72px;
                        min-height: 36px;
                        padding: 6px 12px;
                        border-radius: 8px;
                        background: #fff7e6;
                        border: 1px solid #f2c879;
                        color: #7a4d00;
                        font-weight: 800;
                        letter-spacing: 1px;
                        font-size: 15px;
                    }

                    .regenerate-child-pin-btn {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        gap: 8px;
                        min-width: 150px;
                        min-height: 36px;
                        padding: 8px 14px;
                        border: 0;
                        border-radius: 6px;
                        background: #f59e0b;
                        color: #fff;
                        font-weight: 700;
                        line-height: 1;
                        box-shadow: 0 2px 6px rgba(245, 158, 11, 0.22);
                        transition: background-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
                    }

                    .regenerate-child-pin-btn:hover,
                    .regenerate-child-pin-btn:focus {
                        background: #d97706;
                        color: #fff;
                        box-shadow: 0 3px 8px rgba(217, 119, 6, 0.25);
                        transform: translateY(-1px);
                    }

                    .regenerate-child-pin-btn:disabled {
                        background: #cbd5e1;
                        color: #475569;
                        box-shadow: none;
                        transform: none;
                        cursor: not-allowed;
                    }

                    .regenerate-child-pin-btn i {
                        font-size: 13px;
                    }

                    .parent-pin-empty {
                        padding: 14px 16px;
                        color: #6c757d;
                    }

                    @media (max-width: 575.98px) {
                        .parent-pin-row {
                            grid-template-columns: 1fr;
                            align-items: stretch;
                        }

                        .parent-pin-value,
                        .regenerate-child-pin-btn {
                            width: 100%;
                        }
                    }
                </style>
                <div class="parent-pin-tools">
                    <div class="parent-pin-tools__head">
                        <div class="parent-pin-tools__head-left">
                            <i class="fa fa-key" aria-hidden="true"></i>
                            <span>Child PIN Management</span>
                        </div>
                        @include('child.partials.add_child_modal', [
                            'addChildModalId' => 'parentAddChildModal',
                            'addChildTriggerId' => 'parentAddChildTrigger',
                            'addChildParentId' => $child->id,
                        ])
                    </div>
                    @forelse (($linkedChildren ?? collect()) as $linkedChild)
                        @php
                            $linkedChildPinActive = !empty($linkedChild->pin_active);
                        @endphp
                        <div class="parent-pin-row" data-child-pin-row="{{ $linkedChild->id }}">
                            <div class="parent-pin-child">
                                <div class="parent-pin-child__name">{{ $linkedChild->child_name ?: 'Child #' . $linkedChild->id }}</div>
                                <div class="parent-pin-child__meta">Trip PIN</div>
                            </div>
                            <span class="parent-pin-value" data-child-pin-value="{{ $linkedChild->id }}">
                                {{ ($linkedChild->display_pin ?? '') ?: '-' }}
                            </span>
                            <button type="button" class="btn btn-sm regenerate-child-pin-btn"
                                data-child-id="{{ $linkedChild->id }}"
                                {{ $linkedChildPinActive ? '' : 'disabled' }}
                                title="{{ $linkedChildPinActive ? 'Regenerate PIN' : 'PIN will be available after the driver starts the trip.' }}">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>Regenerate PIN</span>
                            </button>
                        </div>
                    @empty
                        <div class="parent-pin-empty">No child is linked with this parent yet.</div>
                    @endforelse
                </div>
                <form id="editParentForm" data-draft-restore-mode="preserve-server" enctype="multipart/form-data" method="POST"
                    action="{{ $parentUpdateRoute }}" onsubmit="return window.submitParentUpdate(event);">
                    @csrf
                    @method('PUT')

                    <div class="form-group">
                        <label>Father Aadhaar Card Image Front Side <span style="color:red;">*</span>
                            <small style="color:#6c757d;">
                                (Image must be at least 800 &times; 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="fatherImageBtn"
                            onclick="document.getElementById('father_adhaar_card_image').click();">Upload Image</button>
                        <input type="file" id="father_adhaar_card_image" name="father_adhaar_card_image"
                            accept="image/*" style="display:none;" onchange="previewImage(event)">
                        <br>
                        @php
                            $fatherImagePath = $child->father_adhaar_card_image
                                ? public_path('storage/parent/' . $child->father_adhaar_card_image)
                                : null;
                            $fatherImageExists = $fatherImagePath && File::exists($fatherImagePath);
                            $fatherImageUrl = $fatherImageExists
                                ? asset('storage/parent/' . $child->father_adhaar_card_image)
                                : asset('images/Default.jpg');
                            $fatherHasPreview = $fatherImageExists && basename($fatherImageUrl) !== 'Default.jpg';
                        @endphp
                        <span id="imageName">
                            {{ $fatherHasPreview ? basename($child->father_adhaar_card_image) : 'No image' }}
                        </span>
                    </div>
                    <div id="dlt_btn_div" class="dlt_btn_div">
                        <img id="imagePreview" src="{{ $fatherHasPreview ? $fatherImageUrl : '#' }}" alt="Image Preview"
                            style="display: {{ $fatherHasPreview ? 'block' : 'none' }}; width: 100px; height: 100px; margin-top: 10px;">
                        <button type="button" id="removeImageBtn" class="btn btn-sm"
                            style="display: none; margin-top: 10px; margin-left: 10px;">
                            <i class="fas fa-trash"></i> </button>
                        @if ($fatherHasPreview)
                            <button type="button" id="deleteImageBtn" class="btn btn-sm"
                                style="margin-top: 10px; margin-left: 10px;">
                                <i class="fas fa-trash"></i> </button>
                        @endif
                    </div>
                                        <div class="form-group">
                        <label>Father Aadhaar Card Image Back Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 &times; 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="fatherAdherBackImageBtn"
                            onclick="document.getElementById('father_adhaar_card_back_image').click();">Upload Image</button>
                        <input type="file" id="father_adhaar_card_back_image" name="father_adhaar_card_back_image"
                            accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf" style="display:none;"
                            onchange="document.getElementById('fatherAdherBackImageName').textContent = this.files && this.files[0] ? this.files[0].name : '';">
                        @php
                            $fatherBackPath = $child->father_adhaar_card_back_image
                                ? public_path('storage/parent/' . $child->father_adhaar_card_back_image)
                                : null;
                            $fatherBackExists = ! empty($child->father_adhaar_card_back_image);
                            $fatherBackIsPdf = $fatherBackExists
                                && strtolower(pathinfo($child->father_adhaar_card_back_image, PATHINFO_EXTENSION)) === 'pdf';
                        @endphp
                        <span id="fatherAdherBackImageName">{{ $fatherBackExists ? basename($child->father_adhaar_card_back_image) : 'No image' }}</span>
                        @if ($fatherBackExists)
                            <div class="dlt_btn_div mt-2" data-saved-document-preview-for="father_adhaar_card_back_image">
                                <img id="fatherAdherBackImagePreview" src="{{ $fatherBackIsPdf ? asset('images/pdf-placeholder.svg') : asset('storage/parent/' . $child->father_adhaar_card_back_image) }}"
                                    alt="Father Aadhaar Back Preview" style="display:inline-block; max-width:100px; max-height:100px;">
                                <button type="button" id="deleteFatherAdherBackImageBtn" class="btn btn-sm"
                                    style="margin-top: 10px; margin-left: 10px;">
                                    <i class="fas fa-trash"></i> </button>
                            </div>
                        @endif
                    </div>
                    @include('driver.partials.document-autofill', [
                        'documentType' => 'aadhaar',
                        'inputId' => 'father_adhaar_card_image',
                        'extraInputIds' => ['father_adhaar_card_back_image'],
                        'fieldMap' => ['father_name' => 'Father Name', 'father_aadhaar_number' => 'Father Aadhaar Number', 'address_1' => 'Address 1', 'address_2' => 'Address 2', 'state' => 'State', 'city' => 'City', 'pincode' => 'Pincode'],
                        'helpText' => 'Select father Aadhaar image or PDF to read father name, Aadhaar number, address, state, city and pincode. Check the details before saving.',
                    ])
<div class="form-group">
                        <label for="father_aadhaar_number" style="font-weight: bold;">Father Aadhaar Card Number <span style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="father_aadhaar_number" name="father_aadhaar_number" data-aadhaar-input="true"
                            value="{{ \App\Support\AadhaarFormat::format($child->father_aadhaar_number, '') }}">
                    </div>
                    <div class="form-group">
                        <label for="father_name" style="font-weight: bold;">Father Name <span
                                style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="father_name" name="father_name"
                            value="{{ $child->father_name }}">
                    </div>
                    <div class="form-group">
                        <label>Mother Aadhaar Card Image Front Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 &times; 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="motherImageBtn"
                            onclick="document.getElementById('mother_adhaar_card_image').click();">Upload Image</button>
                        <input type="file" id="mother_adhaar_card_image" name="mother_adhaar_card_image"
                            accept="image/*" style="display:none;" onchange="previewImage1(event)">
                        <br>
                        @php
                            $motherImagePath = $child->mother_adhaar_card_image
                                ? public_path('storage/parent/' . $child->mother_adhaar_card_image)
                                : null;
                            $motherImageExists = $motherImagePath && File::exists($motherImagePath);
                            $motherImageUrl = $motherImageExists
                                ? asset('storage/parent/' . $child->mother_adhaar_card_image)
                                : asset('images/Default.jpg');
                            $motherHasPreview = $motherImageExists && basename($motherImageUrl) !== 'Default.jpg';
                        @endphp
                        <span id="imageName1">
                            {{ $motherHasPreview ? basename($child->mother_adhaar_card_image) : 'No image' }}
                        </span>
                    </div>
                    <div id="dlt_btn_div" class="dlt_btn_div">
                        <img id="imagePreview1" src="{{ $motherHasPreview ? $motherImageUrl : '#' }}" alt="Image Preview"
                            style="display: {{ $motherHasPreview ? 'block' : 'none' }}; width: 100px; height: 100px; margin-top: 10px;">
                        <button type="button" id="removeImageBtn1" class="btn btn-sm"
                            style="display: none; margin-top: 10px; margin-left: 10px;">
                            <i class="fas fa-trash"></i> </button>
                        @if ($motherHasPreview)
                            <button type="button" id="deleteImageBtn1" class="btn btn-sm"
                                style="margin-top: 10px; margin-left: 10px;">
                                <i class="fas fa-trash"></i> </button>
                        @endif
                    </div>
                    <div class="form-group">
                        <label>Mother Aadhaar Card Image Back Side <span style="color:red;">*</span><small style="color:#6c757d;">
                                (Image must be at least 800 &times; 600 pixels or upload a PDF)
                            </small></label><br>
                        <button type="button" class="btn btn-primary" id="motherAdherBackImageBtn"
                            onclick="document.getElementById('mother_adhaar_card_back_image').click();">Upload Image</button>
                        <input type="file" id="mother_adhaar_card_back_image" name="mother_adhaar_card_back_image"
                            accept=".jpg,.jpeg,.png,.webp,.bmp,.gif,.pdf" style="display:none;"
                            onchange="document.getElementById('motherAdherBackImageName').textContent = this.files && this.files[0] ? this.files[0].name : '';">
                        @php
                            $motherBackPath = $child->mother_adhaar_card_back_image
                                ? public_path('storage/parent/' . $child->mother_adhaar_card_back_image)
                                : null;
                            $motherBackExists = ! empty($child->mother_adhaar_card_back_image);
                            $motherBackIsPdf = $motherBackExists
                                && strtolower(pathinfo($child->mother_adhaar_card_back_image, PATHINFO_EXTENSION)) === 'pdf';
                        @endphp
                        <span id="motherAdherBackImageName">{{ $motherBackExists ? basename($child->mother_adhaar_card_back_image) : 'No image' }}</span>
                        @if ($motherBackExists)
                            <div class="dlt_btn_div mt-2" data-saved-document-preview-for="mother_adhaar_card_back_image">
                                <img id="motherAdherBackImagePreview" src="{{ $motherBackIsPdf ? asset('images/pdf-placeholder.svg') : asset('storage/parent/' . $child->mother_adhaar_card_back_image) }}"
                                    alt="Mother Aadhaar Back Preview" style="display:inline-block; max-width:100px; max-height:100px;">
                                <button type="button" id="deleteMotherAdherBackImageBtn" class="btn btn-sm"
                                    style="margin-top: 10px; margin-left: 10px;">
                                    <i class="fas fa-trash"></i> </button>
                            </div>
                        @endif
                    </div>
                    @include('driver.partials.document-autofill', [
                        'documentType' => 'aadhaar',
                        'inputId' => 'mother_adhaar_card_image',
                        'extraInputIds' => ['mother_adhaar_card_back_image'],
                        'fieldMap' => ['mother_name' => 'Mother Name', 'mother_aadhaar_number' => 'Mother Aadhaar Number'],
                        'helpText' => 'Select mother Aadhaar image or PDF to read mother name and Aadhaar number. Check the details before saving.',
                    ])
<div class="form-group">
                        <label for="mother_aadhaar_number" style="font-weight: bold;">Mother Aadhaar Card Number <span style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="mother_aadhaar_number" name="mother_aadhaar_number" data-aadhaar-input="true"
                            value="{{ \App\Support\AadhaarFormat::format($child->mother_aadhaar_number, '') }}">
                    </div>
                    <div class="form-group">
                        <label for="mother_name" style="font-weight: bold;">Mother Name <span
                                style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="mother_name" name="mother_name"
                            value="{{ $child->mother_name }}">
                    </div>
                    <div class="form-group">
                        <label for="contact_number" style="font-weight: bold;">
                            Contact Number <span style="color:red;">*</span>
                        </label>

                        <input type="tel" class="form-control" id="contact_number" name="contact_number"
                            value="{{ old('contact_number', $child->contact_number) }}" minlength="10" maxlength="11"
                            pattern="[0-9]{10,11}" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label for="alternative_contact_number" style="font-weight: bold;">
                            Alternative Contact Number <small style="color:#6c757d;">(Optional)</small>
                        </label>

                        <input type="tel" class="form-control" id="alternative_contact_number"
                            name="alternative_contact_number"
                            value="{{ old('alternative_contact_number', $child->alternative_contact_number) }}"
                            minlength="10" maxlength="11" pattern="[0-9]{10,11}" autocomplete="off">
                    </div>
                    @include('parent.emergency_contact', ['emergencyContact' => $child->emergency_contact])
                    <div class="form-group">
                        <label for="email" style="font-weight: bold;">Login Email <span style="color: red;">*</span></label>
                        <input type="email" class="form-control" id="email" name="email"
                            value="{{ old('email', $loginUser->email ?? $child->email) }}" autocomplete="off" readonly>
                    </div>
                    <div class="form-group">
                        <label for="login_username" style="font-weight: bold;">Login Username <span style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="login_username" name="login_username"
                            value="{{ old('login_username', $loginUser->username ?? '') }}" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="password" style="font-weight: bold;">Password
                            <small style="color:#6c757d;">(Leave blank to keep current password)</small>
                        </label>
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
                        <label for="password_confirmation" style="font-weight: bold;">Confirm Password</label>
                        <div class="input-group password-input-group">
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
                            <div class="input-group-append">
                                <span class="input-group-text" onclick="togglePassword('password_confirmation')">
                                    <i class="fa fa-eye" id="toggleConfirmPasswordIcon"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="address_1" style="font-weight: bold;">Address 1 <span
                                style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="address_1" name="address_1"
                            value="{{ $child->address_1 }}">
                    </div>
                    <div class="form-group">
                        <label for="address_2" style="font-weight: bold;">Address 2</label>
                        <input type="text" class="form-control" id="address_2" name="address_2"
                            value="{{ $child->address_2 }}">
                    </div>
                    <div class="form-group">
                        <label for="current_address" style="font-weight: bold;">Current Address</label>
                        <textarea class="form-control" id="current_address" name="current_address" rows="3" maxlength="1000">{{ old('current_address', $child->current_address ?? '') }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="state" style="font-weight: bold;">
                            State <span style="color: red;">*</span>
                        </label>

                        <select class="form-control" name="state" id="state">
                            <option value="">Select State</option>
                            @foreach ($states as $state)
                                <option value="{{ $state->name }}" {{ $child->state == $state->name ? 'selected' : '' }}>
                                    {{ $state->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="city" style="font-weight: bold;">
                            City <span style="color: red;">*</span>
                        </label>
                        <select class="form-control" name="city" id="city">
                            <option value="">Select City</option>
                            @if (!empty($child->city))
                                <option value="{{ $child->city }}" selected>{{ $child->city }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="pincode" style="font-weight: bold;">Pincode <span
                                style="color: red;">*</span></label>
                        <input type="text" class="form-control" id="pincode" name="pincode" inputmode="numeric" minlength="6" maxlength="6" pattern="[0-9]{6}" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                            value="{{ $child->pincode }}">
                    </div>
                                        <div>
                        <button type="submit" class="btn btn-primary app-submit-button" id="submitBtn"
                            style="background-color: #2C9DD4; color: white;">Update</button>
                        <a href="{{ $parentIndexRoute }}" class="btn btn-secondary app-cancel-button" id="cancelBtn">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Include common icon picker JS -->
    <script src="{{ asset('js/common-iconpicker.js') }}"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <script>
        let isParentCityLoading = false;
        let isParentUpdateSubmitting = false;
        const pinRegenerateRouteTemplate = @json($pinRegenerateRouteTemplate);
        const pinSyncRoute = @json($pinSyncRoute);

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

        $(document).off('click.regenerateChildPin').on('click.regenerateChildPin', '.regenerate-child-pin-btn', function() {
            const button = this;
            const childId = button.getAttribute('data-child-id');
            if (!childId || button.disabled) {
                return;
            }

            const regenerate = function() {
                button.disabled = true;
                const originalHtml = button.innerHTML;
                button.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i><span>Regenerating...</span>';

                fetch(pinRegenerateRouteTemplate.replace('__CHILD_ID__', encodeURIComponent(childId)), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                })
                    .then(async function(res) {
                        const data = await res.json().catch(function() {
                            throw new Error('Invalid server response');
                        });

                        if (!res.ok || data.success === false) {
                            throw new Error(data.message || 'Unable to regenerate PIN');
                        }

                        return data;
                    })
                    .then(function(data) {
                        const pinValue = document.querySelector('[data-child-pin-value="' + childId + '"]');
                        if (pinValue) {
                            pinValue.textContent = data.pin || '-';
                        }
                        notify('success', data.message || 'PIN regenerated successfully.');
                    })
                    .catch(function(error) {
                        notify('error', error.message || 'Unable to regenerate PIN');
                    })
                    .finally(function() {
                        button.disabled = false;
                        button.innerHTML = originalHtml;
                    });
            };

            if (typeof Swal !== 'undefined' && Swal.fire) {
                Swal.fire({
                    title: 'Regenerate PIN?',
                    text: 'The old PIN for this child will stop working.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, regenerate',
                    cancelButtonText: 'Cancel'
                }).then(function(result) {
                    if (result.isConfirmed) {
                        regenerate();
                    }
                });
                return;
            }

            if (confirm('Regenerate PIN for this child?')) {
                regenerate();
            }
        });

        function syncChildPins() {
            if (!pinSyncRoute) {
                return;
            }

            fetch(pinSyncRoute, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            })
                .then(function(res) {
                    if (!res.ok) {
                        throw new Error('Unable to fetch latest PINs');
                    }
                    return res.json();
                })
                .then(function(data) {
                    if (!data || data.success === false || !Array.isArray(data.children)) {
                        return;
                    }

                    data.children.forEach(function(child) {
                        const pinValue = document.querySelector('[data-child-pin-value="' + child.id + '"]');
                        if (pinValue) {
                            pinValue.textContent = child.pin || '-';
                        }
                        const pinButton = document.querySelector('.regenerate-child-pin-btn[data-child-id="' + child.id + '"]');
                        if (pinButton) {
                            const pinActive = !!child.pin_active;
                            pinButton.disabled = !pinActive;
                            pinButton.title = pinActive
                                ? 'Regenerate PIN'
                                : 'PIN will be available after the driver starts the trip.';
                        }
                    });
                })
                .catch(function() {
                    // Keep this silent; manual regenerate still shows errors.
                });
        }

        syncChildPins();
        setInterval(syncChildPins, 8000);

        function setParentSubmitState() {
            const submitBtn = document.getElementById('submitBtn');
            if (!submitBtn) {
                return;
            }

            submitBtn.disabled = isParentCityLoading || isParentUpdateSubmitting;
            submitBtn.style.opacity = submitBtn.disabled ? '0.7' : '';
            submitBtn.style.cursor = submitBtn.disabled ? 'not-allowed' : '';
        }
        /* ===============================
                                   STATE ? CITY DROPDOWN (API)
                                ================================ */
        $(document).ready(function() {

            function normalizeCityValue(value) {
                return String(value || '').trim().toLowerCase();
            }

            $('#state').on('change', function() {
                let state = $(this).val();
                loadCities(state, null);
            });

            let parentCityRequestVersion = 0;
            function loadCities(state, selectedCity = null) {
                const requestVersion = ++parentCityRequestVersion;
                const cityField = document.getElementById('city');
                const pendingOcrCity = String(cityField?.dataset?.ocrPendingCity || '').trim();
                selectedCity = pendingOcrCity || selectedCity;

                if (!state) {
                    $('#city').html('<option value="">Select City</option>');
                    $('#city').prop('disabled', false);
                    isParentCityLoading = false;
                    setParentSubmitState();
                    return;
                }

                isParentCityLoading = true;
                setParentSubmitState();
                $('#city').prop('disabled', true);

                $.ajax({
                    url: "{{ route('api.parent.getCities') }}",
                    type: "POST",
                    timeout: 15000,
                    data: {
                        state: state,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(response) {
                        if (requestVersion !== parentCityRequestVersion) return;
                        let cities = [];
                        if (Array.isArray(response)) {
                            cities = response;
                        } else if (response && Array.isArray(response.cities)) {
                            cities = response.cities;
                        } else if (response && Array.isArray(response.data)) {
                            cities = response.data;
                        }

                        $('#city').empty().append('<option value="">Select City</option>');
                        selectedCity = String(cityField?.dataset?.ocrPendingCity || '').trim() || selectedCity;
                        const normalizedSelectedCity = normalizeCityValue(selectedCity);
                        let cityMatched = false;

                        cities.forEach(function(city) {
                            let cityValue = String(city || '').trim();
                            let selected = normalizedSelectedCity !== '' &&
                                normalizeCityValue(cityValue) === normalizedSelectedCity ? 'selected' : '';
                            if (selected) {
                                cityMatched = true;
                            }

                            $('#city').append(
                                `<option value="${cityValue}" ${selected}>${cityValue}</option>`
                            );
                        });

                        if (!cityMatched && normalizedSelectedCity !== '') {
                            let fallbackCity = String(selectedCity || '').trim();
                            $('#city').append(
                                `<option value="${fallbackCity}" selected>${fallbackCity}</option>`
                            );
                        }
                        if (pendingOcrCity && cityField) {
                            delete cityField.dataset.ocrPendingCity;
                        }

                        if (!cities.length) {
                            $('#city').html('<option value="">No cities found</option>');
                            if (normalizedSelectedCity !== '') {
                                let fallbackCity = String(selectedCity || '').trim();
                                $('#city').append(
                                    `<option value="${fallbackCity}" selected>${fallbackCity}</option>`
                                );
                            }
                        }
                    },
                    error: function(xhr, status) {
                        if (requestVersion !== parentCityRequestVersion) return;
                        selectedCity = String(cityField?.dataset?.ocrPendingCity || '').trim() || selectedCity;
                        console.error('City load failed:', status, xhr && xhr.responseText ? xhr.responseText : '');
                        $('#city').html('<option value="">Error loading cities</option>');
                        if (selectedCity) {
                            let fallbackCity = String(selectedCity || '').trim();
                            $('#city').append(
                                `<option value="${fallbackCity}" selected>${fallbackCity}</option>`
                            );
                        }
                        if (pendingOcrCity && cityField) {
                            delete cityField.dataset.ocrPendingCity;
                        }
                    },
                    complete: function() {
                        if (requestVersion !== parentCityRequestVersion) return;
                        isParentCityLoading = false;
                        $('#city').prop('disabled', false);
                        setParentSubmitState();
                    }
                });
            }
        });

        /* ===============================
           FORM SUBMIT (YOUR EXISTING CODE)
        ================================ */
        window.submitParentUpdate = function(event) {
            if (event) {
                event.preventDefault();
            }

            if (isParentUpdateSubmitting) {
                return false;
            }

            if (isParentCityLoading) {
                notify('error', 'Please wait, city list is still loading.');
                return false;
            }

            var formData = new FormData(document.getElementById('editParentForm'));

            // Clear previous errors
            document.querySelectorAll('.error-message').forEach(function(el) {
                el.textContent = '';
            });

            let isValid = true;
            if (!document.getElementById('emergency_contact').validity.valid) {
                document.getElementById('emergency_contact').nextElementSibling.textContent = 'Emergency Contact must be 10 or 11 digits.';
                isValid = false;
            }
            if (!formData.get('father_name')) {
                document.getElementById('father_name')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Father Name is required.';
                isValid = false;
            }
            if (!formData.get('mother_name')) {
                document.getElementById('mother_name')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Mother Name is required.';
                isValid = false;
            }
            if (!formData.get('father_aadhaar_number')) {
                document.getElementById('father_aadhaar_number')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Father Aadhaar Card Number is required.';
                isValid = false;
            } else if (!window.isValidAadhaarNumber(formData.get('father_aadhaar_number'))) {
                document.getElementById('father_aadhaar_number')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Father Aadhaar Card Number must be 12 digits in format 1122 3364 9658.';
                isValid = false;
            }
            if (!formData.get('mother_aadhaar_number')) {
                document.getElementById('mother_aadhaar_number')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Mother Aadhaar Card Number is required.';
                isValid = false;
            } else if (!window.isValidAadhaarNumber(formData.get('mother_aadhaar_number'))) {
                document.getElementById('mother_aadhaar_number')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Mother Aadhaar Card Number must be 12 digits in format 1122 3364 9658.';
                isValid = false;
            }
            if (!formData.get('contact_number')) {
                document.getElementById('contact_number')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Contact Number is required.';
                isValid = false;
            }
            if (!formData.get('email')) {
                document.getElementById('email')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Login Email is required.';
                isValid = false;
            }
            if (!formData.get('login_username')) {
                document.getElementById('login_username')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Login Username is required.';
                isValid = false;
            }
            if (formData.get('password') && !formData.get('password_confirmation')) {
                document.getElementById('password_confirmation')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Confirm Password is required.';
                isValid = false;
            }
            if (
                formData.get('password') &&
                formData.get('password_confirmation') &&
                formData.get('password') !== formData.get('password_confirmation')
            ) {
                document.getElementById('password_confirmation')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Password and Confirm Password must match.';
                isValid = false;
            }
            if (!formData.get('address_1')) {
                document.getElementById('address_1')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Address 1 is required.';
                isValid = false;
            }
            if (!formData.get('state')) {
                document.getElementById('state')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'State is required.';
                isValid = false;
            }
            if (!formData.get('city')) {
                document.getElementById('city')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'City is required.';
                isValid = false;
            }
            if (!/^[0-9]{6}$/.test(String(formData.get('pincode') || ''))) {
                document.getElementById('pincode')
                    .closest('.form-group')
                    .querySelector('.error-message').textContent = 'Pincode must be exactly 6 digits.';
                isValid = false;
            }

            if (!window.hasRequiredDocumentUpload('father_adhaar_card_back_image')) {
                document.getElementById('fatherAdherBackImageBtn').insertAdjacentHTML('afterend', '<span class="error-message" style="color:red;">Father Aadhaar Card Back Image is required.</span>');
                isValid = false;
            }
            if (window.areSelectedFilesSame('#father_adhaar_card_image', '#father_adhaar_card_back_image')) {
                document.getElementById('fatherAdherBackImageBtn').insertAdjacentHTML('afterend', '<span class="error-message" style="color:red;">Father Aadhaar front and back images cannot be the same.</span>');
                isValid = false;
            }
            if (!window.hasRequiredDocumentUpload('mother_adhaar_card_back_image')) {
                document.getElementById('motherAdherBackImageBtn').insertAdjacentHTML('afterend', '<span class="error-message" style="color:red;">Mother Aadhaar Card Back Image is required.</span>');
                isValid = false;
            }
            if (window.areSelectedFilesSame('#mother_adhaar_card_image', '#mother_adhaar_card_back_image')) {
                document.getElementById('motherAdherBackImageBtn').insertAdjacentHTML('afterend', '<span class="error-message" style="color:red;">Mother Aadhaar front and back images cannot be the same.</span>');
                isValid = false;
            }
            if (!isValid) {
                notify('error', 'Please fix the highlighted fields.');
                return false;
            }

            isParentUpdateSubmitting = true;
            setParentSubmitState();

            Swal.fire({
                title: 'Please wait...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch("{{ $parentUpdateRoute }}", {
                    method: 'POST', // agar PUT/PATCH use karte ho to wo bhi chalega
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                })
                .then(async res => {

                    let data;

                    // ?? Safe JSON parse
                    try {
                        data = await res.json();
                    } catch (e) {
                        throw 'Invalid server response';
                    }

                    // ?? Backend / HTTP error
                    if (!res.ok || data.success === false) {

                        let errorMsg = data.message || 'Something went wrong';

                        // Laravel validation errors support (future-proof)
                        if (data.errors) {
                            errorMsg = Object.values(data.errors).flat().join('<br>');
                        }

                        throw errorMsg; // ?? REAL MESSAGE THROW
                    }

                    return data;
                })
                .then(data => {
                    Swal.close();

                    if (typeof window.__childModuleClearDraft === 'function') {
                        window.__childModuleClearDraft();
                    }
                    notify('success', 'Parent Updated Successfully!');
                    const redirectUrl = data.redirect_url || @json($parentIndexRoute);
                    window.location.replace(redirectUrl);
                })
                .catch(error => {
                    Swal.close();

                    // ?? EXACT MESSAGE (backend / JS / network)
                    notify(
                        'error',
                        typeof error === 'string' ?
                        error :
                        (error.message || 'An unexpected error occurred.')
                    );
                })
                .finally(() => {
                    isParentUpdateSubmitting = false;
                    setParentSubmitState();
                });

            return false;
        };

        /* ===============================
           ERROR SPANS AUTO ADD
        ================================ */
        document.querySelectorAll('.form-control').forEach(function(input) {
            if (!input.classList.contains('select2-hidden-accessible')) {
                let errorSpan = document.createElement('span');
                errorSpan.className = 'error-message';
                errorSpan.style.color = 'red';
                input.closest('.form-group').appendChild(errorSpan);
            }
        });

        $('#contact_number,#alternative_contact_number,#pincode').on('input paste', function() {
            const value = $(this).val();
            if (value && !/^\d*\.?\d*$/.test(value)) {
                $(this).val(value.slice(0, -1));
            }
        });

        function enforcePhoneDigits(el) {
            el.value = el.value.replace(/\D/g, '').slice(0, 11);
        }

        document.getElementById('contact_number').addEventListener('input', function() {
            enforcePhoneDigits(this);
        });

        document.getElementById('alternative_contact_number').addEventListener('input', function() {
            enforcePhoneDigits(this);
        });

        document.getElementById('father_adhaar_card_image').addEventListener('change', function() {
            $('#fatherImageBtn').next('.error-message').remove();
        })

        document.getElementById('mother_adhaar_card_image').addEventListener('change', function() {
            $('#motherImageBtn').next('.error-message').remove();
        });

        /* ===============================
           CLEAR ERROR ON INPUT
        ================================ */
        $('#father_name, #mother_name, #father_aadhaar_number, #mother_aadhaar_number, #contact_number, #email, #login_username, #password, #password_confirmation, #state, #city, #pincode, #alternative_contact_number,#address_1,#address_2')
            .on(
                'change input',
                function() {
                    $(this).closest('.form-group').find('.error-message').text('');
                });

        const deleteImageBtn = document.getElementById('deleteImageBtn');
        if (deleteImageBtn) {
            deleteImageBtn.addEventListener('click', function() {
                window.deleteImageWithConfirm({
                    url: '{{ route('api.parent.parentAdhaarImage', $child->id) }}',
                    imageInputSelector: '#father_adhaar_card_image',
                    csrfToken: document.querySelector('input[name="_token"]').value,
                    imagePreviewSelector: '#imagePreview',
                    buttonSelector: '#deleteImageBtn',
                    nameSelector: '#imageName',
                    successMessage: 'Image deleted successfully.'
                });
            });
        }
        const deleteFatherAdherBackImageBtn = document.getElementById('deleteFatherAdherBackImageBtn');
        if (deleteFatherAdherBackImageBtn) {
            deleteFatherAdherBackImageBtn.addEventListener('click', function() {
                window.deleteImageWithConfirm({
                    url: '{{ route('api.parent.parentAdhaarBackImage', $child->id) }}',
                    imageInputSelector: '#father_adhaar_card_back_image',
                    csrfToken: document.querySelector('input[name="_token"]').value,
                    imagePreviewSelector: '#fatherAdherBackImagePreview',
                    buttonSelector: '#deleteFatherAdherBackImageBtn',
                    nameSelector: '#fatherAdherBackImageName',
                    successMessage: 'Image deleted successfully.'
                });
            });
        }
        const deleteImageBtn1 = document.getElementById('deleteImageBtn1');
        if (deleteImageBtn1) {
            deleteImageBtn1.addEventListener('click', function() {
                window.deleteImageWithConfirm({
                    url: '{{ route('api.parent.motherAdhaarImage', $child->id) }}',
                    imageInputSelector: '#mother_adhaar_card_image',
                    csrfToken: document.querySelector('input[name="_token"]').value,
                    imagePreviewSelector: '#imagePreview1',
                    buttonSelector: '#deleteImageBtn1',
                    nameSelector: '#imageName1',
                    successMessage: 'Image deleted successfully.'
                });
            });
        }
        const deleteMotherAdherBackImageBtn = document.getElementById('deleteMotherAdherBackImageBtn');
        if (deleteMotherAdherBackImageBtn) {
            deleteMotherAdherBackImageBtn.addEventListener('click', function() {
                window.deleteImageWithConfirm({
                    url: '{{ route('api.parent.motherAdhaarBackImage', $child->id) }}',
                    imageInputSelector: '#mother_adhaar_card_back_image',
                    csrfToken: document.querySelector('input[name="_token"]').value,
                    imagePreviewSelector: '#motherAdherBackImagePreview',
                    buttonSelector: '#deleteMotherAdherBackImageBtn',
                    nameSelector: '#motherAdherBackImageName',
                    successMessage: 'Image deleted successfully.'
                });
            });
        }

        document.getElementById('removeImageBtn').addEventListener('click', function() {
            window.clearImageSelection({
                imagePreviewSelector: '#imagePreview',
                imageNameSelector: '#imageName',
                imageInputSelector: '#father_adhaar_card_image',
                removeImageBtnSelector: '#removeImageBtn'
            });
        });
        document.getElementById('removeImageBtn1').addEventListener('click', function() {
            window.clearImageSelection({
                imagePreviewSelector: '#imagePreview1',
                imageNameSelector: '#imageName1',
                imageInputSelector: '#mother_adhaar_card_image',
                removeImageBtnSelector: '#removeImageBtn1'
            });
        });

        setParentSubmitState();
    </script>
<script src="{{ asset('js/driver-document-parser.js') }}?v={{ filemtime(public_path('js/driver-document-parser.js')) }}"></script>
<script src="{{ asset('js/driver-document-ocr.js') }}?v={{ filemtime(public_path('js/driver-document-ocr.js')) }}"></script>
@endsection



