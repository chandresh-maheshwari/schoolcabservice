const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require.resolve('../../public/js/driver-document-ocr.js'), 'utf8');
const context = {window: {}};
vm.runInNewContext(source.slice(source.indexOf('window.validateDriverDocumentPairs = function'), source.indexOf('function boot()')), context);
const file = {};
const front = {id: 'license_image', files: [file], dataset: {documentValidation: 'verified', scannedDocumentNumber: 'GJ0120200012345'}};
const back = {id: 'license_back_image', files: [file], dataset: {...front.dataset}};
const panel = {closest: () => null, dataset: {documentType: 'license', inputId: front.id, extraInputIds: back.id}};
const form = {
    querySelectorAll: selector => selector === '.driver-document-ocr' ? [panel] : [front, back],
    querySelector: () => null
};
const valid = () => context.window.validateDriverDocumentPairs(form).valid;
assert.equal(valid(), true);
back.files = [{}];
back.dataset.scannedDocumentNumber = 'gj01-2020 0012345';
assert.equal(valid(), true);
form.querySelector = selector => selector === '[name="license_no"]' ? {value:'KA0120200012345'} : null;
assert.equal(valid(), false);
form.querySelector = () => null;
back.dataset.scannedDocumentNumber = 'KA0120200012345';
assert.equal(valid(), false);
delete back.dataset.scannedDocumentNumber;
assert.equal(valid(), true);
back.dataset.documentValidation = 'invalid';
assert.equal(valid(), false);
back.dataset.documentValidation = 'verified';
delete front.dataset.scannedDocumentNumber;
assert.equal(valid(), false);
form.querySelector = selector => selector === '[name="license_no"]' ? {value:'GJ03 20120012345'} : null;
assert.equal(valid(), true);
back.dataset.scannedDocumentNumber = 'KA0120200012345';
assert.equal(valid(), false);
back.dataset.scannedDocumentNumber = 'GJ0320120012345';
assert.equal(valid(), true);
