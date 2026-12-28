const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const requests = [];
let result, reloads = 0;
const $ = () => ({ DataTable: () => ({ ajax: { reload: () => reloads++ } }) });
$.ajax = options => requests.push(options);
const panel = {
    $, notify() {},
    Swal: { fire(options) {
        assert.equal(options.showCancelButton, true);
        return Promise.resolve(result);
    } },
};
vm.runInNewContext(fs.readFileSync(require.resolve('../public/js/datatables_cherrypik.js'), 'utf8'), panel);
const button = { getAttribute: key => key === 'data-id' ? '42' : null };

(async () => {
    for (const module of ['vehicle', 'driver', 'school']) {
        const remove = () => panel.deleteData(button, '#' + module + 'Table', module);
        result = { isDismissed: true };
        await remove();
        assert.equal(requests.length, 0);
        result = { isConfirmed: true };
        await remove();
        assert.equal(requests.length, 1);
        const request = requests.pop();
        assert.equal(request.type, 'DELETE');
        assert.equal(request.url, '/api/' + module + '/42');
        request.success({ success: true });
    }
    assert.equal(reloads, 3);
    result = { isDismissed: true };
    await panel.forceDeleteSchool(button, '#schoolTable');
    await panel.forceDeleteUser(button, '#userTable');
    await panel.restoreData(button, '#schoolTable', 'school');
    assert.equal(requests.length, 0);
    result = { isDenied: true };
    await panel.forceDeleteSchool(button, '#schoolTable');
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/api/school/42/export-deleted-data');
    console.log('Delete confirmation, cancel, reload and school export passed');
})().catch(error => { console.error(error); process.exitCode = 1; });
