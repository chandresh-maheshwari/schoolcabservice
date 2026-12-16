const childRouteOptions = Array.from(routeSelect.options).slice(1);

function filterSchoolRoutes(selectedRoute = '') {
    const schoolId = schoolSelect.value;
    const matches = childRouteOptions.filter(option => schoolId && option.dataset.schoolId === schoolId);
    routeSelect.replaceChildren(routeSelect.options[0], ...matches);
    routeSelect.value = matches.some(option => option.value === String(selectedRoute)) ? selectedRoute : '';
    routeSelect.disabled = !schoolId;
}

function resetChildRoute() {
    filterSchoolRoutes();
    routeSelect.dispatchEvent(new Event('change', { bubbles: true }));
}

if (window.jQuery) {
    window.jQuery(schoolSelect).on('change.childSchoolRoutes', resetChildRoute);
} else {
    schoolSelect.addEventListener('change', resetChildRoute);
}
