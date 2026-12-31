<div class="form-group">
    <label for="emergency_contact" style="font-weight: bold;">
        Emergency Contact <small class="text-muted">(Optional)</small>
    </label>
    <input type="tel" class="form-control" name="emergency_contact" id="emergency_contact"
           value="{{ old('emergency_contact', $emergencyContact ?? '') }}"
           placeholder="Enter 10 or 11 digit number" inputmode="numeric" autocomplete="off"
           minlength="10" maxlength="11" pattern="[0-9]{10,11}"
           oninput="this.value = this.value.replace(/\D/g, '').slice(0, 11); this.nextElementSibling.textContent = ''">
    <span class="error-message text-danger"></span>
</div>
