const fs = require('node:fs');
const assert = require('node:assert/strict');
const { chromium } = require('../../storage/app/ocr-browser-test/node_modules/playwright-core');
const read = name => fs.readFileSync(__dirname + '/../../resources/views/' + name + '.blade.php', 'utf8');
const form = read('parent/create');
const layout = read('admin_layout/index');

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    try {
        const page = await browser.newPage();
        const fields = ['father', 'mother'].map(role => {
            const input = role + '_adhaar_card_back_image';
            const start = form.indexOf('<input type="file" id="' + input + '"');
            return form.slice(start, form.indexOf('</span>', start) + 7);
        });
        await page.setContent(fields.join(''));
        await page.addScriptTag({ content: 'function isExistingParentSelected(){return true;}\n' +
            layout.slice(layout.indexOf('window.hasRequiredDocumentUpload ='), layout.indexOf('window.showSelectedDocumentPreview =')) +
            form.slice(form.indexOf('function showParentBackDocuments('), form.indexOf('function fillExistingParentForm(')) });
        const result = await page.evaluate(() => {
            const father = 'father_adhaar_card_back_image';
            const mother = 'mother_adhaar_card_back_image';
            const image = document.createElement('canvas').toDataURL();
            const saved = { [father]: 'father.png', [father+'_url']: image, [mother]: 'mother.png', [mother+'_url']: image };
            showParentBackDocuments(saved);
            const valid = () => [father, mother].map(key => Boolean(hasParentBackDocument(key)));
            const states = [valid(), document.images.length];
            document.getElementById(father).dataset.backResetByFront = 'true';
            states.push(valid());
            showParentBackDocuments({[mother]: 'other.pdf', [mother+'_url']: '/other.pdf'});
            states.push(valid(), document.images.length, document.querySelector('a').textContent);
            showParentBackDocuments(null);
            states.push(valid(), document.body.textContent.trim());
            return states;
        });
        assert.deepEqual(result, [[true,true],2,[false,true],[false,true],0,'View saved PDF',[false,false],'']);
        console.log('Parent back previews, replacement, missing file, PDF and reset passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
