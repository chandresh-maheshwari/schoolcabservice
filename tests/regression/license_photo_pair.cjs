// Uses only synthetic documents and local assets; never submits a driver form.
const {chromium} = require('../../storage/app/ocr-browser-test/node_modules/playwright-core');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../../public');
const maps = {
  license: {driver_name: 'Driver Name', license_no: 'License Number', license_expiry_date: 'Expiry Date'},
  aadhaar: {driver_name: 'Driver Name', adher_no: 'Aadhaar Number', current_address: 'Current Address'},
  father: {father_name: 'Father Name', father_aadhaar_number: 'Father Aadhaar Number', current_address: 'Current Address'},
  mother: {mother_name: 'Mother Name', mother_aadhaar_number: 'Mother Aadhaar Number', current_address: 'Current Address'},
  rc: {vehicle_number: 'Vehicle Number', rc_number: 'RC Number', rc_expiry_date: 'RC Expiry Date'},
  insurance: {insurance_number: 'Insurance Number', insurance_expiry_date: 'Insurance Expiry Date'}
};
const panel = (id, type, map, extraId = '') => `<input type="file" id="${id}" name="${id}">${extraId ? `<input type="file" id="${extraId}" name="${extraId}">` : ''}<div class="driver-document-ocr" data-document-type="${type}" data-input-id="${id}" ${extraId ? `data-extra-input-ids="${extraId}"` : ''} data-field-map='${JSON.stringify(map)}' data-vendor-base="/vendor/license-ocr/"><div data-ocr-status></div><div data-ocr-results></div><button type="button" data-ocr-retry hidden>Retry</button><button type="button" data-ocr-cancel hidden>Cancel</button></div>`;
const html = `<form>${['driver_name','license_no','license_expiry_date','adher_no','father_name','father_aadhaar_number','mother_name','mother_aadhaar_number','vehicle_number','rc_number','rc_expiry_date','insurance_number','insurance_expiry_date','current_address'].map(name => `<input name="${name}">`).join('')}${panel('license','license',maps.license,'license_back')}${panel('aadhaar','aadhaar',maps.aadhaar,'aadhaar_back')}${panel('father','aadhaar',maps.father)}${panel('mother','aadhaar',maps.mother)}${panel('rc','vehicle-rc',maps.rc)}${panel('insurance','vehicle-insurance',maps.insurance)}</form><script src="/js/driver-document-parser.js"></script><script src="/js/driver-document-ocr.js"></script>`;
const server = http.createServer((req,res) => {
 if (req.url === '/') {res.setHeader('Content-Type','text/html'); return res.end(html);}
 const file = path.resolve(root, '.' + decodeURIComponent(req.url.split('?')[0]));
 if (!file.startsWith(root + path.sep) || !fs.existsSync(file)) {res.statusCode=404;return res.end();}
 res.setHeader('Content-Type', ({'.js':'text/javascript','.mjs':'text/javascript','.wasm':'application/wasm'})[path.extname(file)] || 'application/octet-stream');
 fs.createReadStream(file).pipe(res);
});
function pdf(lines) {
 const stream = `BT /F1 18 Tf 50 750 Td ${lines.map((line,i) => `${i ? '0 -35 Td ' : ''}(${line}) Tj`).join('\n')} ET`;
 const objects = ['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 800] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`];
 let text='%PDF-1.4\n', offsets=[0];
 objects.forEach((o,i)=>{offsets.push(text.length);text+=`${i+1} 0 obj\n${o}\nendobj\n`;});
 const xref=text.length;
 text+=`xref\n0 6\n0000000000 65535 f \n${offsets.slice(1).map(n=>String(n).padStart(10,'0')+' 00000 n \n').join('')}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`;
 return Buffer.from(text);
}

// Supply front/back photos as command arguments; identity images are not stored in the repo.
(async()=>{
 let [front,back]=process.argv.slice(2);
 const tableTest=front==='--validity-table';
 if(tableTest) back=front;
 if(!front||!back)throw new Error('Usage: node tests/regression/license_photo_pair.cjs <front-image> <back-image>');
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try {
  const page=await browser.newPage();const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.goto('http://127.0.0.1:'+server.address().port);
  const scan=async(id,file)=>{
   await page.locator('#'+id).setInputFiles(file);
   await page.waitForFunction(id=>{
    const panel=[...document.querySelectorAll('.driver-document-ocr')].find(panel=>panel.dataset.inputId===id||String(panel.dataset.extraInputIds||'').split(',').includes(id));
    return panel.querySelector('[data-ocr-cancel]').hidden && document.getElementById(id).dataset.documentValidation !== 'pending';
   },id,{timeout:180000});
   const state=await page.locator('#'+id).getAttribute('data-document-validation');
   assert.equal(state,'verified',id+': '+await page.locator('[data-ocr-status]').first().textContent());
  };
  if(tableTest){
   const data=await page.evaluate(()=>{
    const canvas=document.createElement('canvas');
    canvas.width=1138;canvas.height=728;
    const ctx=canvas.getContext('2d');
    ctx.fillStyle='#ddd';ctx.fillRect(0,0,1138,728);
    ctx.fillStyle='#bb8044';ctx.fillRect(0,0,1138,80);
    ctx.fillStyle='#151515';ctx.font='bold 28px Arial';ctx.filter='blur(1.1px)';
    for(const [text,x,y] of [
     ['INDIAN UNION MOTOR DRIVING LICENCE',110,51],
     ['DL No. :',45,120],['MH04 20190012345',235,120],['DOI : 12/04/2019',620,120],
     ['CDOI : 12/04/2019',45,155],['VALID THROUGHOUT INDIA',380,188],
     ['COV',335,223],['VALID FROM',480,223],
     ['LMV',335,257],['12/04/2019',480,257],['11/04/2039',670,257],
     ['MCWG',335,291],['12/04/2019',480,291],
     ['NAME : TEST PERSON',50,470],['D.O.B : 15/06/1990',50,540]
    ])ctx.fillText(text,x,y);
    return canvas.toDataURL('image/jpeg',0.8).split(',')[1];
   });
   front=back={name:'table.jpg',mimeType:'image/jpeg',buffer:Buffer.from(data,'base64')};
  }
  if (process.env.RAPID_PAIR) {
   await page.locator('#license').setInputFiles(front);
   await page.locator('#license_back').setInputFiles(back);
   await page.waitForFunction(()=>['license','license_back'].every(id=>document.getElementById(id).dataset.documentValidation==='verified'),null,{timeout:180000});
  } else await scan('license',front);
  if(process.env.EXPECTED_LICENCE_NAME) assert.equal(await page.locator('#license').getAttribute('data-scanned-driver-name'),process.env.EXPECTED_LICENCE_NAME);
  const number=await page.locator('[name=license_no]').inputValue();
  assert.ok(number,'Front must extract licence number');
  if(process.env.EXPECTED_LICENCE_NUMBER) assert.equal(number,process.env.EXPECTED_LICENCE_NUMBER);
  if(tableTest) assert.equal(number,'MH0420190012345');
  const expiry=await page.locator('[name=license_expiry_date]').inputValue();
  if(tableTest) assert.equal(expiry,'11/04/2039');
  if(process.argv[4]) assert.equal(expiry,process.argv[4],'Front expiry must be extracted');
  const owner = await page.locator('#license').getAttribute('data-scanned-driver-name');
  if (process.env.EXPECTED_OWNER) assert.ok(owner && owner.replace(/\s/g,'') === process.env.EXPECTED_OWNER.replace(/\s/g,''), 'Front must read the owner name');
  if (!process.env.RAPID_PAIR) await scan('license_back',back);
  assert.equal(await page.locator('#license').getAttribute('data-scanned-driver-name'),owner,'Back preserves front name');
  assert.equal(await page.locator('[name=license_no]').inputValue(),number,'Back preserves front number');
  assert.equal(await page.locator('[name=license_expiry_date]').inputValue(),expiry,'Back preserves front expiry');
  const numberless = process.env.LICENCE_BACK_WITHOUT_NUMBER === '1';
  assert.equal(await page.locator('#license_back').getAttribute('data-scanned-document-number'),numberless ? null : number);
  assert.equal(await page.evaluate(()=>window.validateDriverDocumentPairs(document.querySelector('form')).valid),true);
  if (process.argv[5] && process.argv[6]) {
   await scan('aadhaar',process.argv[5]);
   await scan('aadhaar_back',process.argv[6]);
   const layout=fs.readFileSync(path.resolve(root,'../resources/views/admin_layout/index.blade.php'),'utf8');
   const validation=layout.slice(layout.indexOf('    window.normalizeDocumentPersonName ='),layout.indexOf('    window.validateParentAadhaarOwners ='));
   await page.addScriptTag({content:'window.nameErrors=[];window.showDocumentValidationMessage=message=>nameErrors.push(message);'+validation});
   const result=await page.evaluate(()=>({
    valid:window.validateDriverDocumentNames({querySelector:selector=>document.querySelector(selector==='#license_image'?'#license':selector==='#adher_card_iamge'?'#aadhaar':selector)}),
    errors:window.nameErrors,
    licenceName:document.querySelector('#license').dataset.scannedDriverName,
   }));
   if(process.argv[7])assert.equal(String(result.licenceName||'').replace(/\s/g,''),process.argv[7].replace(/\s/g,''),'Licence name read from owner-name area');
   assert.equal(result.valid,true,JSON.stringify(result));
  }
  assert.deepEqual(errors,[]);
  console.log('PASS: licence pair accepted; '+(numberless?'numberless back; ':'matching number; ')+(tableTest||process.argv[4]?'expected expiry extracted; ':'')+'front fields preserved');
 }finally{await browser.close();server.close()}
})().catch(error=>{console.error(error);server.close();process.exit(1)});
