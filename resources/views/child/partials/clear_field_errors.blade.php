function clearChildSelectionErrors() {
    $('#childForm').find('select, #stop_name_display').each(function () {
        if (this.value.trim()) {
            $(this).closest('.form-group').find('.error-message').remove();
        }
    });
}

$('#childForm select').on('input.childValidation change.childValidation', clearChildSelectionErrors);
$('#childForm').on('input.childValidation change.childValidation', 'input, textarea', function () {
    if (!this.value.trim()) return;
    const targets = {
        gender: '#genderGroup',
        image: '#ImageBtn',
        child_adhaar_card_image: '#ImageBtn1',
        child_adhaar_card_back_image: '#childAdherBackImageBtn'
    };
    $(targets[this.name] || this.closest('.app-picker-field') || this).next('.error-message').remove();
});
