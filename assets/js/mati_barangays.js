/**
 * Official 26 Barangays of the City of Mati, Davao Oriental
 * Powers Barangay auto-suggestion, map filtering, and pinpoint centering.
 */
window.MATI_BARANGAYS = [
    { name: 'Badas', full: 'Barangay Badas, City of Mati, Davao Oriental', lat: 6.9125, lng: 126.2580 },
    { name: 'Bobon', full: 'Barangay Bobon, City of Mati, Davao Oriental', lat: 6.8660, lng: 126.2830 },
    { name: 'Buso', full: 'Barangay Buso, City of Mati, Davao Oriental', lat: 6.9920, lng: 126.2410 },
    { name: 'Cabuaya', full: 'Barangay Cabuaya, City of Mati, Davao Oriental', lat: 6.7220, lng: 126.2220 },
    { name: 'Central', full: 'Barangay Central (Poblacion), City of Mati, Davao Oriental', lat: 6.9551, lng: 126.2166 },
    { name: 'Culian', full: 'Barangay Culian, City of Mati, Davao Oriental', lat: 7.0320, lng: 126.2450 },
    { name: 'Dahican', full: 'Barangay Dahican, City of Mati, Davao Oriental', lat: 6.9355, lng: 126.2630 },
    { name: 'Danao', full: 'Barangay Danao, City of Mati, Davao Oriental', lat: 6.9680, lng: 126.1850 },
    { name: 'Dawan', full: 'Barangay Dawan, City of Mati, Davao Oriental', lat: 6.9190, lng: 126.1590 },
    { name: 'Don Enrique Lopez', full: 'Barangay Don Enrique Lopez, City of Mati, Davao Oriental', lat: 6.9880, lng: 126.2080 },
    { name: 'Don Martin Marundan', full: 'Barangay Don Martin Marundan, City of Mati, Davao Oriental', lat: 6.9608, lng: 126.2645 },
    { name: 'Don Salvador Lopez, Sr.', full: 'Barangay Don Salvador Lopez, Sr., City of Mati, Davao Oriental', lat: 7.0480, lng: 126.2050 },
    { name: 'Langka', full: 'Barangay Langka, City of Mati, Davao Oriental', lat: 6.9050, lng: 126.1920 },
    { name: 'Lawigan', full: 'Barangay Lawigan, City of Mati, Davao Oriental', lat: 6.8190, lng: 126.2980 },
    { name: 'Libudon', full: 'Barangay Libudon, City of Mati, Davao Oriental', lat: 6.9520, lng: 126.1780 },
    { name: 'Luban', full: 'Barangay Luban, City of Mati, Davao Oriental', lat: 6.6780, lng: 126.2120 },
    { name: 'Macambol', full: 'Barangay Macambol, City of Mati, Davao Oriental', lat: 6.7740, lng: 126.2010 },
    { name: 'Mamali', full: 'Barangay Mamali, City of Mati, Davao Oriental', lat: 6.8850, lng: 126.2240 },
    { name: 'Matiao', full: 'Barangay Matiao, City of Mati, Davao Oriental', lat: 6.9510, lng: 126.2090 },
    { name: 'Mayo', full: 'Barangay Mayo, City of Mati, Davao Oriental', lat: 7.0150, lng: 126.2780 },
    { name: 'Sainz', full: 'Barangay Sainz, City of Mati, Davao Oriental', lat: 6.9586, lng: 126.2199 },
    { name: 'Sanghay', full: 'Barangay Sanghay, City of Mati, Davao Oriental', lat: 6.9420, lng: 126.1880 },
    { name: 'Tagabakid', full: 'Barangay Tagabakid, City of Mati, Davao Oriental', lat: 7.0220, lng: 126.2620 },
    { name: 'Tagbinonga', full: 'Barangay Tagbinonga, City of Mati, Davao Oriental', lat: 6.7540, lng: 126.2160 },
    { name: 'Taguibo', full: 'Barangay Taguibo, City of Mati, Davao Oriental', lat: 7.0410, lng: 126.2290 },
    { name: 'Tamisan', full: 'Barangay Tamisan, City of Mati, Davao Oriental', lat: 6.8420, lng: 126.2890 }
];

window.populateBarangaySelect = function (selectEl, includeAll = true) {
    const $sel = $(selectEl);
    if (!$sel.length) return;
    const prev = $sel.val();
    let html = includeAll ? '<option value="">All 26 Mati Barangays</option>' : '';
    window.MATI_BARANGAYS.forEach(b => {
        html += `<option value="${b.name}">Barangay ${b.name}</option>`;
    });
    $sel.html(html);
    if (prev) $sel.val(prev);
};

window.attachBarangayAutosuggest = function (inputSelector, listSelector, hiddenBarangaySelector, onSelect) {
    const $input = $(inputSelector);
    const $list = $(listSelector);
    if (!$input.length || !$list.length) return;

    function render(query) {
        const q = (query || '').toLowerCase().trim();
        const matches = window.MATI_BARANGAYS.filter(b =>
            !q || b.name.toLowerCase().includes(q) || b.full.toLowerCase().includes(q)
        ).slice(0, 8);

        if (!matches.length) {
            $list.hide();
            return;
        }
        $list.html(matches.map(b =>
            `<div class="brgy-suggest-item" data-name="${b.name}" data-full="${b.full}" data-lat="${b.lat}" data-lng="${b.lng}">
                <i class="bi bi-geo-alt-fill text-danger"></i>
                <div><div class="fw-bold">Barangay ${b.name}</div><div class="text-muted" style="font-size:.74rem">${b.full}</div></div>
            </div>`
        ).join('')).show();
    }

    $input.on('focus input', function () {
        render($(this).val());
    });

    $list.on('mousedown', '.brgy-suggest-item', function (e) {
        e.preventDefault();
        const item = {
            name: $(this).data('name'),
            full: $(this).data('full'),
            lat: parseFloat($(this).data('lat')),
            lng: parseFloat($(this).data('lng'))
        };
        const current = $input.val().trim();
        // Preserve custom purok/street prefix if typed before comma, else use official full barangay address
        const hasStreetPrefix = current.includes(',') && !current.toLowerCase().startsWith('barangay ');
        const finalAddr = hasStreetPrefix ? (current.split(',')[0].trim() + ', ' + item.full) : item.full;
        $input.val(finalAddr);
        if (hiddenBarangaySelector) $(hiddenBarangaySelector).val(item.name);
        $list.hide();
        if (typeof onSelect === 'function') onSelect(item);
    });

    $input.on('blur', () => setTimeout(() => $list.hide(), 180));
};
