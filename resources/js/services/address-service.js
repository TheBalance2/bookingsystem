/* ============================================================
   Address Service — San Isidro College Reservation System
   Service Layer (js/services/address-service.js)
   Handles Philippine Standard Geographic Code (PSGC) cascading
   address dropdowns (Region > Province > City > Barangay) with
   automatic fallback to manual text input when offline.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'AddressService';
  const PSGC_API_BASE = 'https://psgc.gitlab.io/api';
  const INDEPENDENT_CITIES = '__independent__';

  let addr = null;
  let addressManualMode = false;
  let regionCities = [];
  let savedAddressSnapshot = null;
  let userEditedPsgc = false;
  let regionsReadyPromise = null;
  let restoreToken = 0;

  function resolveDom() {
    addr = {
      region:        document.getElementById('extRegion'),
      province:      document.getElementById('extProvince'),
      provinceGroup: document.getElementById('extProvinceGroup'),
      city:          document.getElementById('extCity'),
      barangay:      document.getElementById('extBarangay'),
      barangayText:  document.getElementById('extBarangayText'),
      street:        document.getElementById('extStreet'),
      grid:          document.querySelector('#extAddressBlock .address-grid'),
      manualGroup:   document.getElementById('extAddressManualGroup'),
      manual:        document.getElementById('extAddress')
    };
  }

  function psgcFetch(path) {
    const cacheKey = 'psgc:' + path;
    try {
      const cached = sessionStorage.getItem(cacheKey);
      if (cached) return Promise.resolve(JSON.parse(cached));
    } catch (_) { /* storage unavailable */ }

    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timer = controller ? setTimeout(() => controller.abort(), 10000) : null;

    return fetch(PSGC_API_BASE + path, controller ? { signal: controller.signal } : undefined)
      .then(res => {
        if (!res.ok) throw new Error('PSGC request failed: ' + res.status);
        return res.json();
      })
      .then(data => {
        try { sessionStorage.setItem(cacheKey, JSON.stringify(data)); } catch (_) { /* quota */ }
        return data;
      })
      .finally(() => { if (timer) clearTimeout(timer); });
  }

  function byLabel(a, b) {
    return a.label.localeCompare(b.label);
  }

  function fillSelect(select, items, placeholder) {
    if (!select) return;
    select.innerHTML = '';
    const ph = document.createElement('option');
    ph.value = '';
    ph.textContent = placeholder;
    select.appendChild(ph);
    items.forEach(item => {
      const opt = document.createElement('option');
      opt.value = item.code;
      opt.textContent = item.label;
      opt.dataset.name = item.name !== undefined ? item.name : item.label;
      select.appendChild(opt);
    });
    select.disabled = items.length === 0;
  }

  function setSelectLoading(select) {
    if (!select) return;
    select.innerHTML = '<option value="">Loading...</option>';
    select.disabled = true;
  }

  function selectedName(select) {
    if (!select || !select.value) return '';
    const opt = select.options[select.selectedIndex];
    return opt ? (opt.dataset.name || opt.textContent).trim() : '';
  }

  function setSelectByValue(select, value) {
    if (!select) return false;
    const opts = Array.from(select.options || []);
    const idx = opts.findIndex(o => o.value === value);
    if (idx < 0) return false;
    select.selectedIndex = idx;
    select.value = value;
    return true;
  }

  function findOptionByName(select, targetName) {
    const target = String(targetName || '').trim().toLowerCase();
    if (!select || !target) return null;
    const opts = Array.from(select.options || []);
    return opts.find(o => {
      if (!o.value) return false;
      const dn = String((o.dataset && o.dataset.name) || '').trim().toLowerCase();
      const tc = String(o.textContent || '').trim().toLowerCase();
      return dn === target || tc === target;
    }) || null;
  }

  async function restorePsgcDropdowns(parts, token) {
    if (!parts || !parts.region || addressManualMode || !addr || !addr.region) return;
    try {
      if (regionsReadyPromise) await regionsReadyPromise;
      if (token !== restoreToken || userEditedPsgc || addressManualMode) return;

      const regionOpt = findOptionByName(addr.region, parts.region);
      if (!regionOpt) return;
      setSelectByValue(addr.region, regionOpt.value);

      const [provinces, cities] = await Promise.all([
        psgcFetch(`/regions/${regionOpt.value}/provinces/`),
        psgcFetch(`/regions/${regionOpt.value}/cities-municipalities/`)
      ]);
      if (token !== restoreToken || userEditedPsgc || addressManualMode || addr.region.value !== regionOpt.value) return;

      regionCities = Array.isArray(cities) ? cities : [];

      if (!Array.isArray(provinces) || provinces.length === 0) {
        if (addr.provinceGroup) addr.provinceGroup.style.display = 'none';
        fillSelect(addr.province, [], 'Select Province');
        fillSelect(addr.city, toItems(regionCities), 'Select City / Municipality');
      } else {
        if (addr.provinceGroup) addr.provinceGroup.style.display = '';
        const provItems = toItems(provinces);
        if (regionCities.some(c => !c.provinceCode)) {
          provItems.push({ code: INDEPENDENT_CITIES, label: 'Independent / Highly Urbanized Cities', name: '' });
        }
        fillSelect(addr.province, provItems, 'Select Province');

        const provOpt = parts.province
          ? findOptionByName(addr.province, parts.province)
          : (provItems.some(i => i.code === INDEPENDENT_CITIES) ? { value: INDEPENDENT_CITIES } : null);
        if (!provOpt) return;
        setSelectByValue(addr.province, provOpt.value);

        const filteredCities = regionCities.filter(c =>
          provOpt.value === INDEPENDENT_CITIES ? !c.provinceCode : c.provinceCode === provOpt.value
        );
        fillSelect(addr.city, toItems(filteredCities), 'Select City / Municipality');
      }

      const cityOpt = findOptionByName(addr.city, parts.city);
      if (!cityOpt) return;
      setSelectByValue(addr.city, cityOpt.value);

      const barangays = await psgcFetch(`/cities-municipalities/${cityOpt.value}/barangays/`);
      if (token !== restoreToken || userEditedPsgc || addressManualMode || addr.city.value !== cityOpt.value) return;

      if (!Array.isArray(barangays) || barangays.length === 0) {
        fillSelect(addr.barangay, [], 'Select Barangay');
        showBarangayTextInput(true);
        if (addr.barangayText && parts.barangay) addr.barangayText.value = String(parts.barangay);
      } else {
        showBarangayTextInput(false);
        fillSelect(addr.barangay, toItems(barangays), 'Select Barangay');
        const brgyOpt = findOptionByName(addr.barangay, parts.barangay);
        if (brgyOpt) setSelectByValue(addr.barangay, brgyOpt.value);
      }

      if (addr.street && parts.street) {
        addr.street.value = String(parts.street);
      }
    } catch (_) {
      // Keep savedAddressSnapshot intact if PSGC fails or is offline
    }
  }

  function toItems(list) {
    return list.map(x => ({ code: x.code, label: x.name })).sort(byLabel);
  }

  function showBarangayTextInput(show) {
    if (!addr || !addr.barangay || !addr.barangayText) return;
    addr.barangay.style.display = show ? 'none' : '';
    addr.barangayText.style.display = show ? '' : 'none';
    if (!show) addr.barangayText.value = '';
  }

  function resetAddressBelow(level) {
    if (!addr) return;
    if (level === 'region') {
      regionCities = [];
      if (addr.provinceGroup) addr.provinceGroup.style.display = '';
      fillSelect(addr.province, [], 'Select Province');
    }
    if (level === 'region' || level === 'province') {
      fillSelect(addr.city, [], 'Select City / Municipality');
    }
    fillSelect(addr.barangay, [], 'Select Barangay');
    showBarangayTextInput(false);
  }

  function enableManualAddress(err) {
    Logger.warn(LAYER, 'PH address list unavailable, switching to manual address entry:', err);
    addressManualMode = true;
    if (addr && addr.grid) addr.grid.style.display = 'none';
    if (addr && addr.manualGroup) addr.manualGroup.style.display = '';
  }

  function init(extFormEl) {
    resolveDom();
    if (!addr || !addr.region) return;

    regionsReadyPromise = psgcFetch('/regions/')
      .then(regions => {
        const items = regions
          .slice()
          .sort((a, b) => String(a.code).localeCompare(String(b.code)))
          .map(r => ({
            code:  r.code,
            name:  r.name,
            label: r.regionName && r.regionName !== r.name ? `${r.regionName} – ${r.name}` : r.name
          }));
        fillSelect(addr.region, items, 'Select Region');
      })
      .catch(enableManualAddress);

    addr.region.addEventListener('change', () => {
      restoreToken++;
      userEditedPsgc = true;
      savedAddressSnapshot = null;
      const code = addr.region.value;
      resetAddressBelow('region');
      if (!code) return;
      setSelectLoading(addr.province);

      Promise.all([
        psgcFetch(`/regions/${code}/provinces/`),
        psgcFetch(`/regions/${code}/cities-municipalities/`)
      ]).then(([provinces, cities]) => {
        if (addr.region.value !== code) return;
        regionCities = cities;

        if (provinces.length === 0) {
          addr.provinceGroup.style.display = 'none';
          fillSelect(addr.province, [], 'Select Province');
          fillSelect(addr.city, toItems(cities), 'Select City / Municipality');
          return;
        }

        const items = toItems(provinces);
        if (cities.some(c => !c.provinceCode)) {
          items.push({ code: INDEPENDENT_CITIES, label: 'Independent / Highly Urbanized Cities', name: '' });
        }
        fillSelect(addr.province, items, 'Select Province');
      }).catch(enableManualAddress);
    });

    addr.province.addEventListener('change', () => {
      restoreToken++;
      userEditedPsgc = true;
      savedAddressSnapshot = null;
      const code = addr.province.value;
      resetAddressBelow('province');
      if (!code) return;
      const list = regionCities.filter(c =>
        code === INDEPENDENT_CITIES ? !c.provinceCode : c.provinceCode === code
      );
      fillSelect(addr.city, toItems(list), 'Select City / Municipality');
    });

    addr.city.addEventListener('change', () => {
      restoreToken++;
      userEditedPsgc = true;
      savedAddressSnapshot = null;
      const code = addr.city.value;
      resetAddressBelow('city');
      if (!code) return;
      setSelectLoading(addr.barangay);

      psgcFetch(`/cities-municipalities/${code}/barangays/`)
        .then(barangays => {
          if (addr.city.value !== code) return;
          if (!barangays.length) {
            fillSelect(addr.barangay, [], 'Select Barangay');
            showBarangayTextInput(true);
            return;
          }
          fillSelect(addr.barangay, toItems(barangays), 'Select Barangay');
        })
        .catch(err => {
          Logger.warn(LAYER, 'Could not load barangays, allowing manual entry:', err);
          if (addr.city.value !== code) return;
          fillSelect(addr.barangay, [], 'Select Barangay');
          showBarangayTextInput(true);
        });
    });

    if (addr.street) {
      addr.street.addEventListener('input', () => {
        if (addr.region && addr.region.value) {
          restoreToken++;
          userEditedPsgc = true;
          savedAddressSnapshot = null;
        }
      });
    }

    if (extFormEl) {
      extFormEl.addEventListener('reset', () => {
        restoreToken++;
        userEditedPsgc = false;
        setTimeout(() => {
          if (!addressManualMode && !savedAddressSnapshot) resetAddressBelow('region');
        }, 0);
      });
    }
  }

  function applySavedAddress(addressDetails, fallbackAddress, fallbackShortAddress) {
    if (!addr) resolveDom();
    const token = ++restoreToken;
    const cleanAddr = String(fallbackAddress || '').trim();
    const cleanShort = String(fallbackShortAddress || cleanAddr).trim();
    const cleanParts = (addressDetails && typeof addressDetails === 'object') ? addressDetails : null;

    if (!cleanAddr) {
      savedAddressSnapshot = null;
      userEditedPsgc = false;
      if (addr && addr.manual) addr.manual.value = '';
      if (addr && addr.street) addr.street.value = '';
      if (addr && addr.region && !addressManualMode) {
        addr.region.value = '';
        if (addr.region.options && addr.region.options.length) addr.region.selectedIndex = 0;
        resetAddressBelow('region');
      }
      return false;
    }

    savedAddressSnapshot = {
      address: cleanAddr,
      shortAddress: cleanShort || cleanAddr,
      parts: cleanParts
    };
    userEditedPsgc = false;

    if (addr && addr.manual) {
      addr.manual.value = cleanAddr;
    }
    if (addr && addr.street && cleanParts && cleanParts.street) {
      addr.street.value = String(cleanParts.street);
    }
    if (cleanParts && cleanParts.region && !addressManualMode) {
      restorePsgcDropdowns(cleanParts, token);
    } else if (!addressManualMode && addr && addr.region) {
      addr.region.value = '';
      if (addr.region.options && addr.region.options.length) addr.region.selectedIndex = 0;
      resetAddressBelow('region');
      if (addr.street) addr.street.value = cleanParts && cleanParts.street ? String(cleanParts.street) : '';
    }
    return true;
  }

  function hasSavedAddress() {
    return Boolean(savedAddressSnapshot && savedAddressSnapshot.address);
  }

  function collect(showErrorFn) {
    if (!addr) resolveDom();
    const showError = typeof showErrorFn === 'function' ? showErrorFn : () => {};

    if (addressManualMode) {
      const value = addr && addr.manual ? addr.manual.value.trim() : '';
      if (!value) { showError('extAddressError'); return { valid: false }; }
      return { valid: true, address: value, shortAddress: value, parts: null };
    }

    if (!userEditedPsgc && savedAddressSnapshot && savedAddressSnapshot.address) {
      if (!addr || !addr.region || !addr.region.value) {
        return {
          valid: true,
          address: savedAddressSnapshot.address,
          shortAddress: savedAddressSnapshot.shortAddress || savedAddressSnapshot.address,
          parts: savedAddressSnapshot.parts || null
        };
      }
    }

    let valid = true;
    const needsProvince = addr.provinceGroup.style.display !== 'none';
    const barangayIsText = addr.barangayText.style.display !== 'none';

    if (!addr.region.value)                    { showError('extRegionError');   valid = false; }
    if (needsProvince && !addr.province.value) { showError('extProvinceError'); valid = false; }
    if (!addr.city.value)                      { showError('extCityError');     valid = false; }

    const barangay = barangayIsText ? addr.barangayText.value.trim() : selectedName(addr.barangay);
    if (!barangay) {
      showError('extBarangayError', barangayIsText ? 'Please type your barangay' : 'Please select a barangay');
      valid = false;
    }

    const street = addr.street.value.trim();
    if (!street) { showError('extStreetError'); valid = false; }

    if (!valid) return { valid: false };

    const parts = {
      region:   selectedName(addr.region),
      province: needsProvince && addr.province.value !== INDEPENDENT_CITIES ? selectedName(addr.province) : '',
      city:     selectedName(addr.city),
      barangay: barangay,
      street:   street
    };
    const barangayLabel = /^(brgy\.?|barangay)\s/i.test(barangay) ? barangay : `Brgy. ${barangay}`;
    const shortAddress = [parts.street, barangayLabel, parts.city]
      .filter(Boolean)
      .join(', ');
    const address = [parts.street, barangayLabel, parts.city, parts.province, parts.region]
      .filter(Boolean)
      .join(', ');

    return { valid: true, address, shortAddress, parts };
  }

  window.AddressService = {
    init,
    collect,
    applySavedAddress,
    hasSavedAddress
  };
})();

