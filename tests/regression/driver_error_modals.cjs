const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('../../storage/app/ocr-browser-test/node_modules/playwright-core');

(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe', headless:true});
    try {
        const layout = fs.readFileSync('resources/views/admin_layout/index.blade.php', 'utf8');
        for (const [formId, buttonId] of [['driverForm','submitBtn'],['editDriverForm','updateBtn']]) {
            const page = await browser.newPage();
            await page.setContent(`<form id="${formId}">
                <input type="file" id="license_image">
                <span class="error-message">School is required</span>
                <span class="error-message">Phone is required</span>
                <button type="button" id="${buttonId}">Save</button>
            </form>`);
            await page.evaluate(() => {
                window.Swal = {fire: options => {
                    window.modal = [options.titleText, options.text || options.html.innerText, options.icon];
                }};
            });
            await page.addScriptTag({path:'public/js/driver-form-errors.js'});
            await page.addScriptTag({content:layout.slice(layout.indexOf('    function stopDriverDocumentError'), layout.indexOf("    document.addEventListener('submit'", layout.indexOf('    function stopDriverDocumentError')))});
            const result = await page.evaluate(async buttonId => {
                const results = [];
                const errors = window.driverFormErrors;
                errors.validation();
                results.push(modal);
                const input = document.querySelector('input');
                const button = document.getElementById(buttonId);
                button.onclick = event => stopDriverDocumentError(event, button.form);
                for (const status of ['pending','invalid']) {
                    input.dataset.documentValidation = status;
                    window.validateDriverDocumentPairs = () => ({valid:false, documentInput:input, message:status === 'pending' ? 'Wait for scan' : 'Name unreadable'});
                    button.click();
                    results.push(modal);
                }
                const data = {success:false, errors:{email:['Email already used'],phone:['Enter 10 digits']}};
                for (const response of [new Response(JSON.stringify(data)), new Response('',{status:419}), new Response('',{status:413})]) {
                    await errors.readResponse(response).catch(errors.save);
                    results.push(modal);
                }
                return results;
            }, buttonId);
            assert.match(result[0][1], /School.*Phone/s);
            assert.deepEqual(result[1], ['Driving licence front','Wait for scan','info']);
            assert.deepEqual(result[2], ['Driving licence front','Name unreadable','error']);
            assert.match(result[3][1], /Email already used.*Enter 10 digits/s);
            assert.match(result[4][1], /session/);
            assert.match(result[5][1], /too large/);
            await page.close();
        }
        console.log('PASS: Driver create/edit modal content and error handling');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
