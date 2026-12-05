@php
    $isEdit = isset($parcel);
    $branchesCatalog = collect();
    $originIds = $originBranches->pluck('id')->all();
    $destIds = $destinationBranches->pluck('id')->all();
    foreach ($originBranches->merge($destinationBranches)->unique('id') as $br) {
        $branchesCatalog->push([
            'id' => (int) $br->id,
            'company_id' => (int) $br->company_id,
            'name' => $br->name,
            'code' => $br->code,
            'is_origin_accessible' => in_array($br->id, $originIds, true),
            'is_destination_active' => in_array($br->id, $destIds, true) && $br->operating_status === 'active',
        ]);
    }
    $merchantsCatalog = $merchants->map(fn ($m) => [
        'id' => (int) $m->id,
        'company_id' => (int) $m->company_id,
        'assigned_branch_id' => $m->assigned_branch_id ? (int) $m->assigned_branch_id : null,
        'business_name' => $m->business_name,
        'merchant_code' => $m->merchant_code,
        'phone' => $m->phone,
        'address' => $m->address,
        'district_id' => $m->district_id ? (int) $m->district_id : null,
        'status' => $m->status,
    ])->values();
    $companiesCatalog = $companies->map(fn ($c) => [
        'id' => (int) $c->id,
        'name' => $c->name,
        'code' => $c->code,
    ])->values();
@endphp

<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const isMerchantPortal = @json((bool) $activeMerchant);
    const isEditMode = @json($isEdit);

    const companiesCatalog = @json($companiesCatalog);
    const branchesCatalog = @json($branchesCatalog->values());
    const merchantsCatalog = @json($merchantsCatalog->values());

    const companySel = document.getElementById('bookingCompanyId');
    const originBranchSel = document.getElementById('bookingOriginBranchId');
    const destBranchSel = document.getElementById('bookingDestinationBranchId');
    const merchantSel = document.getElementById('bookingMerchantId');

    const editCompanyBtn = document.getElementById('btnQuickEditCompany');
    const editMerchantBtn = document.getElementById('btnQuickEditMerchant');
    const editOriginBranchBtn = document.querySelector('.quick-edit-branch-btn[data-branch-target="origin"]');
    const editDestBranchBtn = document.querySelector('.quick-edit-branch-btn[data-branch-target="destination"]');

    const estZone = document.getElementById('estZone');
    const estDelivery = document.getElementById('estDelivery');
    const estExtra = document.getElementById('estExtra');
    const estCod = document.getElementById('estCod');
    const estSurcharges = document.getElementById('estSurcharges');
    const estFragile = document.getElementById('estFragile');
    const estExpress = document.getElementById('estExpress');
    const estPackaging = document.getElementById('estPackaging');
    const estInsurance = document.getElementById('estInsurance');
    const estRemote = document.getElementById('estRemote');
    const estDiscount = document.getElementById('estDiscount');
    const estTotal = document.getElementById('estTotal');
    const estNet = document.getElementById('estNet');
    const manualInput = document.getElementById('manualChargeFieldsInput');
    const customBadge = document.getElementById('chargeCustomBadge');
    const resetAutoBtn = document.getElementById('resetAutoChargesBtn');

    const addonInputs = [estFragile, estExpress, estPackaging, estInsurance, estRemote].filter(Boolean);
    const addonFields = ['fragile_charge', 'express_charge', 'packaging_charge', 'insurance_charge', 'remote_charge'];

    const manualFields = new Set(
        (manualInput?.value || '').split(',').map(s => s.trim()).filter(Boolean)
    );

    function showToast(message, variant = 'success') {
        const container = document.querySelector('.toast-container');
        if (!container || typeof bootstrap === 'undefined') return;
        const el = document.createElement('div');
        el.className = `toast align-items-center text-bg-${variant} border-0`;
        el.setAttribute('role', 'alert');
        el.setAttribute('aria-live', 'assertive');
        el.setAttribute('aria-atomic', 'true');
        el.innerHTML = `<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
        el.querySelector('.toast-body').textContent = message;
        container.appendChild(el);
        const toast = new bootstrap.Toast(el, { delay: 4500 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        toast.show();
    }

    function syncEditButtonsState() {
        if (editCompanyBtn) editCompanyBtn.disabled = !companySel?.value;
        if (editOriginBranchBtn) editOriginBranchBtn.disabled = !originBranchSel?.value;
        if (editDestBranchBtn) editDestBranchBtn.disabled = !destBranchSel?.value;
        if (editMerchantBtn) editMerchantBtn.disabled = !merchantSel?.value;
    }

    function syncManualStateUI() {
        if (manualInput) {
            manualInput.value = Array.from(manualFields).join(',');
        }
        const hasManual = manualFields.size > 0;
        customBadge?.classList.toggle('d-none', !hasManual);
        resetAutoBtn?.classList.toggle('d-none', !hasManual);
        document.querySelectorAll('.charge-editable').forEach(el => {
            const field = el.dataset.field;
            if (!field) return;
            el.classList.toggle('border-warning', manualFields.has(field));
        });
    }

    function num(el) {
        const parsed = parseFloat(el?.value ?? '0');
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function syncBreakdownFromSurchargesTotal(target) {
        if (!addonInputs.length) return;
        const current = addonInputs.reduce((acc, el) => acc + Math.max(0, num(el)), 0);
        if (Math.abs(target - current) < 0.005) return;

        if (target > current) {
            if (estFragile) {
                estFragile.value = (Math.max(0, num(estFragile)) + (target - current)).toFixed(2);
            }
        } else {
            let remaining = current - target;
            const order = [estRemote, estInsurance, estPackaging, estExpress, estFragile].filter(Boolean);
            for (const el of order) {
                if (remaining <= 0) break;
                const avail = Math.max(0, num(el));
                if (avail >= remaining) {
                    el.value = (avail - remaining).toFixed(2);
                    remaining = 0;
                } else {
                    el.value = '0.00';
                    remaining -= avail;
                }
            }
        }
    }

    function recalculateTotals() {
        const delivery = Math.max(0, num(estDelivery));
        const extra = Math.max(0, num(estExtra));
        const codFee = Math.max(0, num(estCod));
        const surcharges = Math.max(0, num(estSurcharges));
        const discount = Math.max(0, num(estDiscount));

        const gross = delivery + extra + codFee + surcharges;
        const computedTotal = Math.max(0, gross - discount);

        if (!manualFields.has('total_charge') && estTotal) {
            estTotal.value = computedTotal.toFixed(2);
        }

        if (!manualFields.has('merchant_net_payable') && estNet) {
            const paymentType = document.getElementById('paymentType')?.value || 'cod';
            const codAmount = Math.max(0, num(document.getElementById('codAmount')));
            const totalCharge = Math.max(0, num(estTotal));
            estNet.value = paymentType === 'cod' ? (codAmount - totalCharge).toFixed(2) : '0.00';
        }
    }

    function rebuildCompanyDependentOptions(preserveSelection = true) {
        if (!companySel) return;
        const selectedCompanyId = parseInt(companySel.value || '0', 10);

        if (originBranchSel) {
            const prevOrigin = preserveSelection ? originBranchSel.value : '';
            const matchingOrigin = branchesCatalog.filter(b => b.company_id === selectedCompanyId && b.is_origin_accessible);
            originBranchSel.innerHTML = '';
            if (matchingOrigin.length === 0) {
                originBranchSel.insertAdjacentHTML('beforeend', '<option value="">No branch found — click + to add</option>');
            } else {
                matchingOrigin.forEach(b => {
                    const opt = document.createElement('option');
                    opt.value = String(b.id);
                    opt.dataset.companyId = String(b.company_id);
                    opt.textContent = `${b.name} (${b.code})`;
                    originBranchSel.appendChild(opt);
                });
                if (prevOrigin && matchingOrigin.some(b => String(b.id) === String(prevOrigin))) {
                    originBranchSel.value = prevOrigin;
                }
            }
        }

        if (destBranchSel) {
            const prevDest = preserveSelection ? destBranchSel.value : '';
            const matchingDest = branchesCatalog.filter(b => b.company_id === selectedCompanyId && b.is_destination_active);
            destBranchSel.innerHTML = '<option value="">Auto by Receiver Area / Same</option>';
            matchingDest.forEach(b => {
                const opt = document.createElement('option');
                opt.value = String(b.id);
                opt.dataset.companyId = String(b.company_id);
                opt.textContent = `${b.name} (${b.code})`;
                destBranchSel.appendChild(opt);
            });
            if (prevDest && matchingDest.some(b => String(b.id) === String(prevDest))) {
                destBranchSel.value = prevDest;
            }
        }

        if (merchantSel && merchantSel.tagName === 'SELECT') {
            const prevMerchant = preserveSelection ? merchantSel.value : '';
            const matchingMerchants = merchantsCatalog.filter(m => m.company_id === selectedCompanyId);
            merchantSel.innerHTML = '<option value="">Direct / Walk-In Sender</option>';
            matchingMerchants.forEach(m => {
                const opt = document.createElement('option');
                opt.value = String(m.id);
                opt.dataset.companyId = String(m.company_id);
                opt.dataset.name = m.business_name || '';
                opt.dataset.phone = m.phone || '';
                opt.dataset.address = m.address || '';
                opt.dataset.districtId = m.district_id ? String(m.district_id) : '';
                opt.textContent = `${m.business_name} (${m.merchant_code})${m.status !== 'active' ? ' [Pending]' : ''}`;
                merchantSel.appendChild(opt);
            });
            if (prevMerchant && matchingMerchants.some(m => String(m.id) === String(prevMerchant))) {
                merchantSel.value = prevMerchant;
            } else {
                merchantSel.value = '';
            }
        }

        syncEditButtonsState();
    }

    function applySelectedMerchantSenderInfo() {
        if (!merchantSel || merchantSel.tagName !== 'SELECT') return;
        const opt = merchantSel.options[merchantSel.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('senderName').value = opt.dataset.name || '';
            document.getElementById('senderPhone').value = opt.dataset.phone || '';
            document.getElementById('senderAddress').value = opt.dataset.address || '';
            const senderDist = document.getElementById('senderDistrictId');
            if (senderDist && opt.dataset.districtId) {
                senderDist.value = opt.dataset.districtId;
            }
        }
    }

    if (companySel) {
        companySel.addEventListener('change', () => {
            rebuildCompanyDependentOptions(true);
            refreshEstimate();
        });
        rebuildCompanyDependentOptions(true);
    }

    originBranchSel?.addEventListener('change', syncEditButtonsState);
    destBranchSel?.addEventListener('change', syncEditButtonsState);

    if (merchantSel && merchantSel.tagName === 'SELECT') {
        merchantSel.addEventListener('change', () => {
            syncEditButtonsState();
            applySelectedMerchantSenderInfo();
            refreshEstimate();
        });
    }

    const rcvDiv = document.getElementById('rcvDivision');
    const rcvDist = document.getElementById('rcvDistrict');
    const rcvUpz = document.getElementById('rcvUpazila');
    const rcvArea = document.getElementById('rcvArea');

    rcvDiv?.addEventListener('change', async () => {
        rcvDist.innerHTML = '<option value="">Select District</option>';
        rcvUpz.innerHTML = '<option value="">Select Upazila</option>';
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        if (!rcvDiv.value) { refreshEstimate(); return; }
        const rows = await (await fetch(`{{ url('locations/ajax/districts') }}/${rcvDiv.value}`)).json();
        rows.forEach(r => rcvDist.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
    });

    rcvDist?.addEventListener('change', async () => {
        rcvUpz.innerHTML = '<option value="">Select Upazila</option>';
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        manualFields.delete('pricing_zone');
        syncManualStateUI();
        if (!rcvDist.value) { refreshEstimate(); return; }
        const rows = await (await fetch(`{{ url('locations/ajax/upazilas') }}/${rcvDist.value}`)).json();
        rows.forEach(r => rcvUpz.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
        refreshEstimate();
    });

    rcvUpz?.addEventListener('change', async () => {
        rcvArea.innerHTML = '<option value="">Select Area</option>';
        if (!rcvUpz.value) return;
        const rows = await (await fetch(`{{ url('locations/ajax/areas') }}/${rcvUpz.value}`)).json();
        rows.forEach(r => rcvArea.insertAdjacentHTML('beforeend', `<option value="${r.id}">${r.name}</option>`));
    });

    document.getElementById('senderDistrictId')?.addEventListener('change', () => {
        manualFields.delete('pricing_zone');
        syncManualStateUI();
    });

    rcvArea?.addEventListener('change', () => {
        manualFields.delete('pricing_zone');
        syncManualStateUI();
    });

    async function refreshEstimate() {
        const payload = {
            company_id: companySel?.value || null,
            origin_branch_id: originBranchSel?.value || null,
            merchant_id: merchantSel?.value || null,
            sender_district_id: document.getElementById('senderDistrictId')?.value || null,
            receiver_district_id: rcvDist?.value || null,
            receiver_area_id: rcvArea?.value || null,
            weight_kg: document.getElementById('weightKg')?.value || 1,
            cod_amount: document.getElementById('codAmount')?.value || 0,
            payment_type: document.getElementById('paymentType')?.value || 'cod',
            booking_type: document.getElementById('bookingTypeSelect')?.value || 'regular',
            parcel_category: document.getElementById('parcelCategory')?.value || 'regular',
            product_value: document.querySelector('input[name="product_value"]')?.value || 0,
            is_fragile: document.getElementById('isFragile')?.checked ? 1 : 0,
            packaging_required: document.getElementById('packagingRequired')?.checked ? 1 : 0,
            insurance_required: document.getElementById('insuranceRequired')?.checked ? 1 : 0,
            promo_code: document.getElementById('promoCode')?.value || '',
        };

        if (manualFields.has('pricing_zone') && estZone?.value) {
            payload.zone_type = estZone.value;
            payload.force_zone = 1;
        }

        try {
            const res = await fetch(`{{ route('parcels.estimate') }}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();

            if (!manualFields.has('pricing_zone') && estZone && data.pricing_zone) {
                estZone.value = data.pricing_zone;
            }
            if (!manualFields.has('delivery_charge') && estDelivery) {
                estDelivery.value = data.delivery_charge;
            }
            if (!manualFields.has('extra_weight_charge') && estExtra) {
                estExtra.value = data.extra_weight_charge;
            }
            if (!manualFields.has('cod_charge') && estCod) {
                estCod.value = data.cod_charge;
            }

            if (!manualFields.has('surcharges_total')) {
                if (!manualFields.has('fragile_charge') && estFragile) estFragile.value = data.fragile_charge || '0.00';
                if (!manualFields.has('express_charge') && estExpress) estExpress.value = data.express_charge || '0.00';
                if (!manualFields.has('packaging_charge') && estPackaging) estPackaging.value = data.packaging_charge || '0.00';
                if (!manualFields.has('insurance_charge') && estInsurance) estInsurance.value = data.insurance_charge || '0.00';
                if (!manualFields.has('remote_charge') && estRemote) estRemote.value = data.remote_charge || '0.00';

                if (estSurcharges) {
                    const surSum = addonInputs.length
                        ? addonInputs.reduce((acc, el) => acc + Math.max(0, num(el)), 0)
                        : (parseFloat(data.fragile_charge || 0) + parseFloat(data.express_charge || 0) + parseFloat(data.packaging_charge || 0) + parseFloat(data.insurance_charge || 0) + parseFloat(data.remote_charge || 0));
                    estSurcharges.value = surSum.toFixed(2);
                }
            }

            if (!manualFields.has('discount_amount') && estDiscount) {
                estDiscount.value = data.discount_amount || '0.00';
            }

            recalculateTotals();

            const hintEl = document.getElementById('estRuleHint');
            if (hintEl) {
                const msgs = [];
                if (data.applied_rule_name) msgs.push('Rule: ' + data.applied_rule_name);
                if (data.promo_message) msgs.push(data.promo_message);
                hintEl.textContent = msgs.join(' • ');
            }
        } catch (e) {}
    }

    if (!isMerchantPortal) {
        estZone?.addEventListener('change', () => {
            manualFields.add('pricing_zone');
            syncManualStateUI();
            refreshEstimate();
        });

        [estDelivery, estExtra, estCod, estDiscount].filter(Boolean).forEach(el => {
            el.addEventListener('input', () => {
                manualFields.add(el.dataset.field);
                manualFields.delete('total_charge');
                syncManualStateUI();
                recalculateTotals();
            });
        });

        estSurcharges?.addEventListener('input', () => {
            manualFields.add('surcharges_total');
            addonFields.forEach(f => manualFields.delete(f));
            manualFields.delete('total_charge');
            syncBreakdownFromSurchargesTotal(Math.max(0, num(estSurcharges)));
            syncManualStateUI();
            recalculateTotals();
        });

        addonInputs.forEach(el => {
            el.addEventListener('input', () => {
                manualFields.add(el.dataset.field);
                manualFields.delete('surcharges_total');
                manualFields.delete('total_charge');
                if (estSurcharges) {
                    const sum = addonInputs.reduce((acc, item) => acc + Math.max(0, num(item)), 0);
                    estSurcharges.value = sum.toFixed(2);
                }
                syncManualStateUI();
                recalculateTotals();
            });
        });

        estTotal?.addEventListener('input', () => {
            manualFields.add('total_charge');
            syncManualStateUI();
            recalculateTotals();
        });

        estNet?.addEventListener('input', () => {
            manualFields.add('merchant_net_payable');
            syncManualStateUI();
        });

        resetAutoBtn?.addEventListener('click', () => {
            manualFields.clear();
            syncManualStateUI();
            refreshEstimate();
        });
    }

    document.querySelectorAll('.charge-trigger').forEach(el => el.addEventListener('change', refreshEstimate));
    document.getElementById('codAmount')?.addEventListener('input', refreshEstimate);
    document.getElementById('weightKg')?.addEventListener('input', refreshEstimate);
    document.getElementById('promoCode')?.addEventListener('change', refreshEstimate);
    document.querySelector('input[name="product_value"]')?.addEventListener('input', refreshEstimate);

    syncManualStateUI();
    syncEditButtonsState();
    if (!isEditMode) {
        refreshEstimate();
    }

    // Quick-Add / Quick-Edit Modal Helpers
    function renderModalErrors(errBox, payload) {
        if (!errBox) return;
        const lines = [];
        if (payload?.errors && typeof payload.errors === 'object') {
            Object.values(payload.errors).forEach(arr => {
                if (Array.isArray(arr)) arr.forEach(m => lines.push(m));
            });
        } else if (payload?.message) {
            lines.push(payload.message);
        } else {
            lines.push('Unable to save record. Please check your input.');
        }
        errBox.innerHTML = lines.map(l => `<div>${String(l).replace(/</g, '&lt;').replace(/>/g, '&gt;')}</div>`).join('');
        errBox.classList.remove('d-none');
    }

    function syncQuickModalCompanyOptions() {
        const currentCompanyId = companySel?.value || '';
        [document.getElementById('quickBranchCompanyId'), document.getElementById('quickMerchantCompanyId')].forEach(sel => {
            if (!sel) return;
            const prev = sel.value || currentCompanyId;
            sel.innerHTML = '';
            companiesCatalog.forEach(c => {
                const opt = document.createElement('option');
                opt.value = String(c.id);
                opt.textContent = c.name;
                sel.appendChild(opt);
            });
            if (currentCompanyId && companiesCatalog.some(c => String(c.id) === String(currentCompanyId))) {
                sel.value = currentCompanyId;
            } else if (prev) {
                sel.value = prev;
            }
        });
    }

    function syncQuickMerchantBranches(preferredBranchId = null) {
        const mCompSel = document.getElementById('quickMerchantCompanyId');
        const mBranchSel = document.getElementById('quickMerchantBranchId');
        if (!mCompSel || !mBranchSel) return;
        const cid = parseInt(mCompSel.value || '0', 10);
        const matching = branchesCatalog.filter(b => b.company_id === cid && b.is_origin_accessible);
        mBranchSel.innerHTML = '<option value="">Auto / Default</option>';
        matching.forEach(b => {
            const opt = document.createElement('option');
            opt.value = String(b.id);
            opt.textContent = `${b.name} (${b.code})`;
            mBranchSel.appendChild(opt);
        });
        const target = preferredBranchId ?? (originBranchSel?.value || '');
        if (target && matching.some(b => String(b.id) === String(target))) {
            mBranchSel.value = String(target);
        }
    }

    function bindAutoCode(nameInputId, codeInputId) {
        const nameEl = document.getElementById(nameInputId);
        const codeEl = document.getElementById(codeInputId);
        if (!nameEl || !codeEl) return;
        codeEl.addEventListener('input', () => {
            codeEl.dataset.touched = codeEl.value.trim() === '' ? '' : '1';
        });
        nameEl.addEventListener('input', () => {
            if (codeEl.dataset.touched === '1') return;
            const clean = nameEl.value.toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 12);
            codeEl.value = clean;
        });
    }

    // 1. Company Quick Add & Edit
    const quickCompanyModalEl = document.getElementById('quickAddCompanyModal');
    const quickCompanyForm = document.getElementById('quickAddCompanyForm');
    if (quickCompanyModalEl && quickCompanyForm) {
        bindAutoCode('quickCompanyName', 'quickCompanyCode');
        const companyModal = bootstrap.Modal.getOrCreateInstance(quickCompanyModalEl);
        let companyActionUrl = `{{ route('companies.store') }}`;

        document.getElementById('btnQuickAddCompany')?.addEventListener('click', () => {
            companyActionUrl = `{{ route('companies.store') }}`;
            document.getElementById('quickCompanyMethod').value = 'POST';
            document.getElementById('quickCompanyModalTitle').innerHTML = '<i class="bi bi-building-add me-2 text-primary"></i>Add New Company';
            document.getElementById('quickCompanySubmitBtn').textContent = 'Save & Select Company';
            document.getElementById('quickCompanyErrors')?.classList.add('d-none');
            quickCompanyForm.reset();
            const codeEl = document.getElementById('quickCompanyCode');
            if (codeEl) codeEl.dataset.touched = '';
            companyModal.show();
        });

        editCompanyBtn?.addEventListener('click', async () => {
            const cid = companySel?.value;
            if (!cid) return;
            document.getElementById('quickCompanyErrors')?.classList.add('d-none');
            try {
                const res = await fetch(`{{ url('companies') }}/${cid}`, { headers: { 'Accept': 'application/json' } });
                const payload = await res.json();
                if (!res.ok || !payload.company) return;
                const c = payload.company;
                companyActionUrl = `{{ url('companies') }}/${c.id}`;
                document.getElementById('quickCompanyMethod').value = 'PUT';
                document.getElementById('quickCompanyModalTitle').innerHTML = `<i class="bi bi-pencil-square me-2 text-primary"></i>Edit Company`;
                document.getElementById('quickCompanySubmitBtn').textContent = 'Update Company';
                document.getElementById('quickCompanyName').value = c.name || '';
                const codeEl = document.getElementById('quickCompanyCode');
                codeEl.value = c.code || '';
                codeEl.dataset.touched = '1';
                document.getElementById('quickCompanyPhone').value = c.phone || '';
                document.getElementById('quickCompanyEmail').value = c.email || '';
                document.getElementById('quickCompanyCurrency').value = c.currency || 'BDT';
                document.getElementById('quickCompanyTimezone').value = c.timezone || 'Asia/Dhaka';
                document.getElementById('quickCompanyStatus').value = c.status || 'active';
                document.getElementById('quickCompanyAddress').value = c.address || '';
                companyModal.show();
            } catch (e) {}
        });

        quickCompanyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('quickCompanyErrors');
            errBox?.classList.add('d-none');
            const submitBtn = quickCompanyForm.querySelector('button[type="submit"]');
            const origText = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

            try {
                const res = await fetch(companyActionUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: new FormData(quickCompanyForm),
                });
                const data = await res.json();
                if (!res.ok) {
                    renderModalErrors(errBox, data);
                    return;
                }

                const c = data.company;
                const existingIdx = companiesCatalog.findIndex(item => item.id === parseInt(c.id, 10));
                if (existingIdx >= 0) {
                    companiesCatalog[existingIdx] = { id: parseInt(c.id, 10), name: c.name, code: c.code };
                    const opt = companySel?.querySelector(`option[value="${c.id}"]`);
                    if (opt) opt.textContent = c.name;
                } else {
                    companiesCatalog.push({ id: parseInt(c.id, 10), name: c.name, code: c.code });
                    if (companySel) {
                        const opt = document.createElement('option');
                        opt.value = String(c.id);
                        opt.textContent = c.name;
                        companySel.appendChild(opt);
                    }
                }
                if (companySel) companySel.value = String(c.id);
                syncQuickModalCompanyOptions();
                rebuildCompanyDependentOptions(existingIdx >= 0);
                refreshEstimate();

                companyModal.hide();
                quickCompanyForm.reset();
                showToast(data.message || `Company ${c.name} saved.`);
            } catch (err) {
                renderModalErrors(errBox, { message: 'Network error while saving company.' });
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origText;
            }
        });
    }

    // 2. Branch Quick Add & Edit (Origin & Destination)
    const quickBranchModalEl = document.getElementById('quickAddBranchModal');
    const quickBranchForm = document.getElementById('quickAddBranchForm');
    if (quickBranchModalEl && quickBranchForm) {
        bindAutoCode('quickBranchName', 'quickBranchCode');
        const branchModal = bootstrap.Modal.getOrCreateInstance(quickBranchModalEl);
        let branchActionUrl = `{{ route('branches.store') }}`;

        document.querySelectorAll('.quick-add-branch-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const target = btn.dataset.branchTarget || 'origin';
                branchActionUrl = `{{ route('branches.store') }}`;
                document.getElementById('quickBranchMethod').value = 'POST';
                document.getElementById('quickBranchTarget').value = target;
                document.getElementById('quickAddBranchModalTitle').innerHTML = target === 'destination'
                    ? '<i class="bi bi-diagram-3 me-2 text-primary"></i>Add New Destination Branch'
                    : '<i class="bi bi-diagram-3 me-2 text-primary"></i>Add New Origin Branch';
                document.getElementById('quickBranchSubmitBtn').textContent = 'Save & Select Branch';
                document.getElementById('quickBranchErrors')?.classList.add('d-none');
                quickBranchForm.reset();
                const codeEl = document.getElementById('quickBranchCode');
                if (codeEl) codeEl.dataset.touched = '';
                const typeSel = document.getElementById('quickBranchType');
                if (typeSel) typeSel.value = target === 'destination' ? 'delivery' : 'main';
                document.getElementById('quickBranchStatus').value = 'active';
                syncQuickModalCompanyOptions();
                branchModal.show();
            });
        });

        document.querySelectorAll('.quick-edit-branch-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const target = btn.dataset.branchTarget || 'origin';
                const branchId = target === 'destination' ? destBranchSel?.value : originBranchSel?.value;
                if (!branchId) return;
                document.getElementById('quickBranchErrors')?.classList.add('d-none');
                try {
                    const res = await fetch(`{{ url('branches') }}/${branchId}`, { headers: { 'Accept': 'application/json' } });
                    const payload = await res.json();
                    if (!res.ok || !payload.branch) return;
                    const b = payload.branch;
                    branchActionUrl = `{{ url('branches') }}/${b.id}`;
                    document.getElementById('quickBranchMethod').value = 'PUT';
                    document.getElementById('quickBranchTarget').value = target;
                    document.getElementById('quickAddBranchModalTitle').innerHTML = `<i class="bi bi-pencil-square me-2 text-primary"></i>Edit Branch`;
                    document.getElementById('quickBranchSubmitBtn').textContent = 'Update Branch';
                    syncQuickModalCompanyOptions();
                    document.getElementById('quickBranchCompanyId').value = String(b.company_id || '');
                    document.getElementById('quickBranchName').value = b.name || '';
                    const codeEl = document.getElementById('quickBranchCode');
                    codeEl.value = b.code || '';
                    codeEl.dataset.touched = '1';
                    document.getElementById('quickBranchType').value = b.branch_type || 'main';
                    document.getElementById('quickBranchStatus').value = b.operating_status || 'active';
                    document.getElementById('quickBranchPhone').value = b.phone || '';
                    document.getElementById('quickBranchDistrict').value = b.district || '';
                    document.getElementById('quickBranchArea').value = b.area || '';
                    document.getElementById('quickBranchAddress').value = b.address || '';
                    branchModal.show();
                } catch (e) {}
            });
        });

        quickBranchForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('quickBranchErrors');
            errBox?.classList.add('d-none');
            const submitBtn = quickBranchForm.querySelector('button[type="submit"]');
            const origText = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

            try {
                const res = await fetch(branchActionUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: new FormData(quickBranchForm),
                });
                const data = await res.json();
                if (!res.ok) {
                    renderModalErrors(errBox, data);
                    return;
                }

                const b = data.branch;
                const target = document.getElementById('quickBranchTarget')?.value || 'origin';
                const entry = {
                    id: parseInt(b.id, 10),
                    company_id: parseInt(b.company_id, 10),
                    name: b.name,
                    code: b.code,
                    is_origin_accessible: true,
                    is_destination_active: b.operating_status === 'active',
                };
                const existingIdx = branchesCatalog.findIndex(item => item.id === entry.id);
                if (existingIdx >= 0) {
                    branchesCatalog[existingIdx] = entry;
                } else {
                    branchesCatalog.push(entry);
                }

                if (companySel && String(companySel.value) !== String(b.company_id)) {
                    companySel.value = String(b.company_id);
                }
                rebuildCompanyDependentOptions(true);

                if (target === 'destination' && destBranchSel && b.operating_status === 'active') {
                    destBranchSel.value = String(b.id);
                } else if (originBranchSel) {
                    originBranchSel.value = String(b.id);
                }
                syncEditButtonsState();
                syncQuickMerchantBranches();
                refreshEstimate();

                branchModal.hide();
                quickBranchForm.reset();
                showToast(data.message || `Branch ${b.name} saved.`);
            } catch (err) {
                renderModalErrors(errBox, { message: 'Network error while saving branch.' });
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origText;
            }
        });
    }

    // 3. Merchant Quick Add & Edit
    const quickMerchantModalEl = document.getElementById('quickAddMerchantModal');
    const quickMerchantForm = document.getElementById('quickAddMerchantForm');
    if (quickMerchantModalEl && quickMerchantForm) {
        const merchantModal = bootstrap.Modal.getOrCreateInstance(quickMerchantModalEl);
        let merchantActionUrl = `{{ route('merchants.store') }}`;

        document.getElementById('quickMerchantCompanyId')?.addEventListener('change', () => syncQuickMerchantBranches());

        document.getElementById('btnQuickAddMerchant')?.addEventListener('click', () => {
            merchantActionUrl = `{{ route('merchants.store') }}`;
            document.getElementById('quickMerchantMethod').value = 'POST';
            document.getElementById('quickMerchantModalTitle').innerHTML = '<i class="bi bi-shop me-2 text-primary"></i>Add New Merchant';
            document.getElementById('quickMerchantSubmitBtn').textContent = 'Save & Select Merchant';
            document.getElementById('quickMerchantErrors')?.classList.add('d-none');
            quickMerchantForm.reset();
            const compSel = document.getElementById('quickMerchantCompanyId');
            compSel.disabled = false;
            syncQuickModalCompanyOptions();
            syncQuickMerchantBranches();
            merchantModal.show();
        });

        editMerchantBtn?.addEventListener('click', async () => {
            const mid = merchantSel?.value;
            if (!mid) return;
            document.getElementById('quickMerchantErrors')?.classList.add('d-none');
            try {
                const res = await fetch(`{{ url('merchants') }}/${mid}`, { headers: { 'Accept': 'application/json' } });
                const payload = await res.json();
                if (!res.ok || !payload.merchant) return;
                const m = payload.merchant;
                merchantActionUrl = `{{ url('merchants') }}/${m.id}`;
                document.getElementById('quickMerchantMethod').value = 'PUT';
                document.getElementById('quickMerchantModalTitle').innerHTML = `<i class="bi bi-pencil-square me-2 text-primary"></i>Edit Merchant`;
                document.getElementById('quickMerchantSubmitBtn').textContent = 'Update Merchant';
                syncQuickModalCompanyOptions();
                const compSel = document.getElementById('quickMerchantCompanyId');
                compSel.value = String(m.company_id || '');
                compSel.disabled = true;
                syncQuickMerchantBranches(m.assigned_branch_id || '');
                document.getElementById('quickMerchantBusinessType').value = m.business_type || 'ecommerce';
                document.getElementById('quickMerchantBusinessName').value = m.business_name || '';
                document.getElementById('quickMerchantOwnerName').value = m.owner_name || '';
                document.getElementById('quickMerchantPhone').value = m.phone || '';
                document.getElementById('quickMerchantEmail').value = m.email || '';
                document.getElementById('quickMerchantDistrictId').value = m.district_id ? String(m.district_id) : '';
                document.getElementById('quickMerchantAddress').value = m.address || '';
                document.getElementById('quickMerchantSettlement').value = m.settlement_cycle || 'weekly';
                document.getElementById('quickMerchantCodPct').value = m.cod_charge_percent ?? '1.00';
                document.getElementById('quickMerchantRetPct').value = m.return_charge_percent ?? '0.00';
                document.getElementById('quickMerchantInsideRate').value = m.default_inside_city_charge ?? '';
                document.getElementById('quickMerchantMfsProvider').value = m.mobile_banking_provider || 'none';
                merchantModal.show();
            } catch (e) {}
        });

        quickMerchantForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('quickMerchantErrors');
            errBox?.classList.add('d-none');
            const submitBtn = quickMerchantForm.querySelector('button[type="submit"]');
            const origText = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

            try {
                const res = await fetch(merchantActionUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: new FormData(quickMerchantForm),
                });
                const data = await res.json();
                if (!res.ok) {
                    renderModalErrors(errBox, data);
                    return;
                }

                const m = data.merchant;
                const entry = {
                    id: parseInt(m.id, 10),
                    company_id: parseInt(m.company_id, 10),
                    assigned_branch_id: m.assigned_branch_id ? parseInt(m.assigned_branch_id, 10) : null,
                    business_name: m.business_name,
                    merchant_code: m.merchant_code,
                    phone: m.phone,
                    address: m.address,
                    district_id: m.district_id ? parseInt(m.district_id, 10) : null,
                    status: m.status,
                };
                const existingIdx = merchantsCatalog.findIndex(item => item.id === entry.id);
                if (existingIdx >= 0) {
                    merchantsCatalog[existingIdx] = entry;
                } else {
                    merchantsCatalog.push(entry);
                }

                if (companySel && String(companySel.value) !== String(m.company_id)) {
                    companySel.value = String(m.company_id);
                }
                rebuildCompanyDependentOptions(true);
                if (merchantSel) {
                    merchantSel.value = String(m.id);
                    syncEditButtonsState();
                    applySelectedMerchantSenderInfo();
                }
                refreshEstimate();

                merchantModal.hide();
                quickMerchantForm.reset();
                showToast(data.message || `Merchant ${m.business_name} saved.`);
            } catch (err) {
                renderModalErrors(errBox, { message: 'Network error while saving merchant.' });
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origText;
            }
        });
    }
});
</script>
