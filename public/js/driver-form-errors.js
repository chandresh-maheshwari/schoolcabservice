(() => {
    const form = document.querySelector('#driverForm, #editDriverForm');
    if (!form) return;

    function show(title, messages, icon = 'error') {
        const items = [...new Set([].concat(messages).filter(Boolean))];
        if (!window.Swal) return window.alert(items.join('\n'));
        const options = {icon, titleText: title, confirmButtonText: 'OK'};
        if (items.length > 1) {
            const list = document.createElement('ul');
            list.style.cssText = 'text-align:left;max-height:45vh;overflow:auto;padding-left:1.5em';
            for (const message of items) {
                const item = document.createElement('li');
                item.textContent = message;
                list.appendChild(item);
            }
            options.html = list;
        } else {
            options.text = items[0] || 'Check the highlighted fields and try again.';
        }
        return window.Swal.fire(options);
    }

    function documentError(message, input) {
        const labels = {
            adher_card_iamge: 'Aadhaar front', adher_card_back_image: 'Aadhaar back',
            license_image: 'Driving licence front', license_back_image: 'Driving licence back'
        };
        const pending = input?.dataset.documentValidation === 'pending';
        const title = labels[input?.id] || 'Driver document verification';
        return show(title, message, pending ? 'info' : 'error');
    }

    async function readResponse(response) {
        if (response.status === 413) throw ['Upload too large. Reduce the file sizes and retry.'];
        if (response.status === 419 || response.status === 401 || response.redirected) {
            throw ['Your session may have expired. Sign in again and retry.'];
        }
        if (response.status >= 500) throw ['The server could not save the driver. Try again shortly.'];
        const data = await response.json().catch(() => null);
        if (!data) throw ['The server returned an unexpected response. Refresh the page and try again.'];
        if (!response.ok || data.success === false) {
            const errors = Object.values(data.errors || {}).flat().filter(Boolean);
            throw errors.length ? errors : [data.message || 'Check the driver details and try again.'];
        }
        return data;
    }

    window.driverFormErrors = {
        documentError, readResponse,
        validation: () => show('Check driver details', [...form.querySelectorAll('.error-message')].map(el => el.textContent.trim())),
        save: error => show('Driver could not be saved', Array.isArray(error) ? error : 'Could not reach the server. Check your connection and try again.'),
        date: message => show('Check the date', message)
    };
})();
