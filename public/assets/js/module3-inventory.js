/* Phase 3 — GRN & Liquid Stock (Laravel-backed) */
(function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const fmtINR = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const M3 = {
    payload: null,
    permissions: {},
    selectedPo: null,

    async api(url, options = {}) {
      const res = await fetch(url, {
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrf(),
          'X-Requested-With': 'XMLHttpRequest',
          ...(options.headers || {}),
        },
        credentials: 'same-origin',
        ...options,
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) {
        const msg = data.message || Object.values(data.errors || {}).flat().join(' ') || 'Request failed';
        throw new Error(msg);
      }
      return data;
    },

    uuid() {
      return 'grn-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    },

    async boot() {
      try {
        const payload = await this.api('/inventory/module-payload');
        this.payload = payload;
        this.permissions = payload.permissions || {};
        this.fillPoSelect();
        this.renderDrafts(payload.draft_grns || []);
        this.renderLiquid(payload.liquid_batches || []);
        this.fillTransferModal(payload);
        this.syncPrototypeState(payload);
        if (this.selectedPo && typeof recalcGRN === 'function') recalcGRN();
      } catch (e) {
        console.error(e);
        if (typeof toast === 'function') toast('Module 3 Load Error', e.message, 'warn');
      }
      if (window.lucide) lucide.createIcons();
    },

    syncPrototypeState(payload) {
      if (!window.state) return;
      window.state.liquidInventory = (payload.liquid_layers || payload.liquid_batches || [])
        .filter((b) => Number(b.pcs) > 0 || Number(b.held_pcs) > 0)
        .map((b) => ({
          id: String(b.id),
          flavour: b.flavour,
          size: b.size,
          batch: b.batch,
          expiry: b.expiry,
          location: b.location,
          pcs: Number(b.pcs || 0),
          held: Number(b.held_pcs || 0),
          rate: Number(b.rate || 0),
          status: b.status,
          grn_receipt_id: b.grn_receipt_id,
        }));
      if (payload.claims) {
        window.state.claims = payload.claims;
      }
      const badge = document.getElementById('sb-low');
      if (badge) {
        const low = Number(payload.low_stock_count ?? 0);
        badge.textContent = `${low} Low`;
      }
      // Always push header Liquid KPI (including 0) — never leave a stale non-zero chip.
      if (typeof window.syncInventoryHeaderKpis === 'function') {
        const liquidPcs = (window.state.liquidInventory || []).reduce((s, i) => s + Number(i.pcs || 0), 0);
        window.syncInventoryHeaderKpis({ liquid_pcs: liquidPcs });
      }
    },

    resetGrnForm() {
      this.selectedPo = null;
      const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val; };
      setVal('grn-ordered', 0);
      setVal('grn-remaining', 0);
      setVal('grn-received', 0);
      setVal('grn-damaged', 0);
      setVal('grn-batch', '');
      setVal('grn-expiry', '');
      const ctx = document.getElementById('grn-po-context');
      if (ctx) ctx.style.display = 'none';
      const varEl = document.getElementById('grn-var-txt');
      if (varEl) {
        varEl.textContent = 'No receivable PO';
        varEl.style.color = 'var(--text-muted)';
      }
      const acc = document.getElementById('grn-acc-pcs');
      if (acc) acc.textContent = '0 pcs';
      const units = document.getElementById('grn-acc-units');
      if (units) units.textContent = '0 Box, 0 Pkt, 0 pc';
      const btn = document.getElementById('grn-submit-btn');
      if (btn) {
        btn.disabled = true;
        btn.style.opacity = '0.5';
      }
    },

    fillPoSelect() {
      const sel = document.getElementById('grn-po-select');
      const btn = document.getElementById('grn-submit-btn');
      const ctx = document.getElementById('grn-po-context');
      if (!sel) return;
      const rows = this.payload?.purchase_orders || [];
      if (!rows.length) {
        sel.innerHTML = '<option value="">No Approved POs awaiting GRN — approve a PO in Module 2 first</option>';
        this.resetGrnForm();
        return;
      }
      if (btn) {
        btn.disabled = !this.permissions.post && !this.permissions.create;
        btn.style.opacity = btn.disabled ? '0.5' : '1';
      }
      const pending = sessionStorage.getItem('erp.pendingGrnPoId');
      const prev = pending || sel.value;
      if (pending) sessionStorage.removeItem('erp.pendingGrnPoId');
      sel.innerHTML = rows.map((p) => {
        const rem = p.remainingPcs ?? p.orderedPcs;
        const label = `${p.po_number} — ${p.product_name || ((p.flavour || '') + ' ' + (p.size || '')).trim()} | Remaining: ${rem} pcs`;
        return `<option value="${p.id}" ${String(p.id) === String(prev) ? 'selected' : ''}>${label}</option>`;
      }).join('');
      if (pending && !rows.some((p) => String(p.id) === String(pending))) {
        sel.selectedIndex = 0;
      }
      this.loadDetails();
    },

    loadDetails() {
      const sel = document.getElementById('grn-po-select');
      const ctx = document.getElementById('grn-po-context');
      if (!sel || !sel.value) {
        this.selectedPo = null;
        if (ctx) ctx.style.display = 'none';
        return;
      }
      const po = (this.payload?.purchase_orders || []).find((p) => String(p.id) === String(sel.value));
      this.selectedPo = po || null;
      if (!po) {
        if (ctx) ctx.style.display = 'none';
        return;
      }
      const ordered = Number(po.orderedPcs || 0);
      const remaining = Number(po.remainingPcs ?? ordered);
      const orderedEl = document.getElementById('grn-ordered');
      const remainingEl = document.getElementById('grn-remaining');
      if (orderedEl) orderedEl.value = ordered;
      if (remainingEl) remainingEl.value = remaining;
      document.getElementById('grn-received').value = remaining;
      document.getElementById('grn-damaged').value = 0;
      const batch = document.getElementById('grn-batch');
      if (batch) {
        batch.value = 'BATCH-' + (po.flavour || 'SKU').replace(/\s+/g, '').slice(0, 8).toUpperCase() + '-' + new Date().toISOString().slice(2, 7).replace('-', '');
      }
      const expiry = document.getElementById('grn-expiry');
      if (expiry && !expiry.value) {
        const d = new Date();
        d.setMonth(d.getMonth() + 12);
        expiry.value = d.toISOString().slice(0, 10);
      }
      if (ctx) {
        ctx.style.display = 'flex';
        const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        set('grn-ctx-supplier', po.supplier || '—');
        set('grn-ctx-warehouse', po.warehouse || '—');
        set('grn-ctx-product', po.product_name || `${po.flavour || ''} (${po.size || ''})`);
        set('grn-ctx-rate', fmtINR(po.rate || 0));
        set('grn-ctx-pack', `${po.pieces_per_packet || 36} pcs/pkt × ${po.packets_per_box || 12} pkt/box`);
      }
      this.recalc();
    },

    async recalc() {
      const po = this.selectedPo;
      if (!po) {
        this.resetGrnForm();
        return;
      }
      const remainingEl = document.getElementById('grn-remaining');
      const orderedEl = document.getElementById('grn-ordered');
      const rec = Math.max(0, Number(document.getElementById('grn-received')?.value) || 0);
      const dmg = Math.max(0, Number(document.getElementById('grn-damaged')?.value) || 0);
      const ordered = Number(orderedEl?.value) || Number(po?.orderedPcs || 0);
      const remaining = Number(remainingEl?.value) || Number(po?.remainingPcs ?? ordered);
      try {
        const res = await this.api('/inventory/grn/preview', {
          method: 'POST',
          body: JSON.stringify({
            ordered_pcs: ordered,
            remaining_pcs: remaining,
            received_pcs: rec,
            damaged_pcs: dmg,
            pieces_per_packet: Number(po?.pieces_per_packet || 36),
            packets_per_box: Number(po?.packets_per_box || 12),
          }),
        });
        const varEl = document.getElementById('grn-var-txt');
        if (varEl) {
          varEl.textContent = res.variance_text;
          varEl.style.color = res.variance < 0 ? 'var(--amber-600)' : (res.variance > 0 ? 'var(--sky-700)' : 'var(--emerald-600)');
        }
        const stocked = Number(res.stocked_pcs || 0);
        const excess = Number(res.excess_pcs || 0);
        let accLabel = `${stocked.toLocaleString('en-IN')} pcs`;
        if (excess > 0) accLabel += ` (+${excess} excess held)`;
        document.getElementById('grn-acc-pcs').textContent = accLabel;
        document.getElementById('grn-acc-units').textContent = res.breakdown?.boxes_text || '';
      } catch (e) {
        const acc = Math.max(0, rec - dmg);
        const v = rec - remaining;
        document.getElementById('grn-var-txt').textContent = v < 0 ? `${v} pcs (Shortage)` : v > 0 ? `+${v} pcs (Excess)` : '0 pcs (Exact)';
        document.getElementById('grn-acc-pcs').textContent = `${acc.toLocaleString('en-IN')} pcs`;
      }
    },

    renderDrafts(rows) {
      const body = document.getElementById('m3-draft-body');
      if (!body) return;
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="7" class="td-left" style="color:var(--text-muted);">No draft GRNs.</td></tr>';
        return;
      }
      body.innerHTML = rows.map((g) => {
        const canPost = !!this.permissions.post;
        const action = canPost
          ? `<button type="button" class="btn btn-xs btn-success" onclick="M3.postDraft(${g.id})">Post</button>`
          : `<span class="badge badge-slate">Awaiting poster</span>`;
        return `<tr>
          <td class="td-left num"><strong>${g.grn_number}</strong></td>
          <td class="td-left num">${g.po_number || '—'}</td>
          <td class="td-right">${Number(g.received_pcs || 0).toLocaleString('en-IN')}</td>
          <td class="td-right">${Number(g.damaged_pcs || 0).toLocaleString('en-IN')}</td>
          <td class="td-right">${Number(g.stocked_pcs || 0).toLocaleString('en-IN')}</td>
          <td class="td-right">${Number(g.excess_pcs || 0).toLocaleString('en-IN')}</td>
          <td class="td-center">${action}</td>
        </tr>`;
      }).join('');
    },

    async postDraft(grnId) {
      if (!grnId) return;
      try {
        const data = await this.api(`/inventory/grns/${grnId}/post`, { method: 'POST', body: '{}' });
        const grn = data.data || data;
        toast('GRN Posted', `${grn.grn_number || 'GRN'}: stock updated. A/P deferred to Accounts.`, 'ok');
        await this.boot();
        if (window.M2?.boot) await window.M2.boot();
        if (typeof refreshAll === 'function') refreshAll();
      } catch (e) {
        toast('Post Failed', e.message, 'warn');
      }
    },

    renderLiquid(rows) {
      const body = document.getElementById('m3-liq-body');
      if (!body) return;
      const familyPending = this.payload?.pending_family_excess || [];
      if (!rows.length && !familyPending.length) {
        body.innerHTML = '<tr><td colspan="8" class="td-left" style="color:var(--text-muted);">No liquid stock batches yet. Post a GRN to add inventory.</td></tr>';
        return;
      }
      const liquidRows = rows.map((item) => {
        let alertHtml = `<span class="badge ${item.badge}">${item.alert}</span>`;
        if (item.status === 'held_excess' && Number(item.held_pcs) > 0 && this.permissions.approve_excess) {
          alertHtml = `<button type="button" class="btn btn-xs btn-amber" onclick="M3.approveExcess(${item.grn_receipt_id})">Approve Excess (${item.held_pcs})</button>`;
        }
        const pcsShow = item.status === 'held_excess' ? Number(item.held_pcs || 0) : Number(item.pcs || 0);
        const pcsLabel = item.status === 'held_excess'
          ? `${pcsShow.toLocaleString('en-IN')} pcs (held)`
          : `${pcsShow.toLocaleString('en-IN')} pcs`;
        return `<tr>
          <td class="td-left"><strong>${item.flavour}</strong> (${item.size})</td>
          <td class="td-left num">${item.batch}<div style="font-size:11px;color:var(--text-muted);">Exp: ${item.expiry || '—'}</div></td>
          <td class="td-left">${item.location || ''}</td>
          <td class="td-right"><strong>${pcsLabel}</strong></td>
          <td class="td-right" style="color:var(--sky-700);">${item.status === 'held_excess' ? '—' : (item.pktsText || '')}</td>
          <td class="td-right" style="color:var(--emerald-600);">${item.status === 'held_excess' ? '—' : (item.boxesText || '')}</td>
          <td class="td-right">${item.status === 'held_excess' ? '—' : fmtINR(item.valuation)}</td>
          <td class="td-center">${alertHtml}</td>
        </tr>`;
      });
      const familyRows = familyPending.map((g) => {
        const action = this.permissions.approve_excess
          ? `<button type="button" class="btn btn-xs btn-amber" onclick="M3.approveExcess(${g.id})">Release to UN-FREEZE (${g.pending_excess})</button>`
          : `<span class="badge badge-amber">Family excess held</span>`;
        return `<tr>
          <td class="td-left"><strong>${g.flavor_name}</strong> (${g.size_name})</td>
          <td class="td-left num">${g.grn_number}<div style="font-size:11px;color:var(--text-muted);">Family Pack excess</div></td>
          <td class="td-left">UN-FREEZE (pending)</td>
          <td class="td-right"><strong>${Number(g.pending_excess || 0).toLocaleString('en-IN')} pcs (held)</strong></td>
          <td class="td-right">—</td>
          <td class="td-right">—</td>
          <td class="td-right">—</td>
          <td class="td-center">${action}</td>
        </tr>`;
      });
      body.innerHTML = [...liquidRows, ...familyRows].join('');
    },

    fillTransferModal(payload) {
      const src = document.getElementById('liq-tr-source');
      const dest = document.getElementById('liq-tr-dest');
      if (src) {
        // Use underlying cost layers so Transfer/Adjust allocate against real inventory records.
        const layers = (payload.liquid_layers || payload.liquid_batches || [])
          .filter((b) => Number(b.pcs) > 0 && b.status === 'available');
        src.innerHTML = layers.length
          ? layers.map((b) => `<option value="${b.id}">${b.flavour} (${b.size}) — ${b.batch} [Avail: ${b.pcs} pcs]</option>`).join('')
          : '<option value="">No available liquid batches — post a GRN first</option>';
      }
      if (dest) {
        const wh = payload.warehouses || [];
        if (wh.length < 2) {
          dest.innerHTML = wh.length
            ? `<option value="">Only one warehouse exists — create another in Module 2 (Products & Packaging) to transfer</option>`
            : '<option value="">No warehouses — create one in Module 2</option>';
        } else {
          dest.innerHTML = wh.map((w) => `<option value="${w.id}">${w.name}</option>`).join('');
        }
      }
    },

    async submitGrn(e) {
      e.preventDefault();
      const poId = document.getElementById('grn-po-select')?.value;
      if (!poId || !this.selectedPo) {
        this.resetGrnForm();
        toast('No PO', 'No eligible purchase order is available for GRN.', 'warn');
        return;
      }
      const body = {
        purchase_order_id: Number(poId),
        received_pcs: Number(document.getElementById('grn-received').value || 0),
        damaged_pcs: Number(document.getElementById('grn-damaged').value || 0),
        batch_number: (document.getElementById('grn-batch').value || '').trim(),
        expiry_date: document.getElementById('grn-expiry').value,
        idempotency_key: this.uuid(),
        post: !!this.permissions.post,
      };
      try {
        const data = await this.api('/inventory/grns', { method: 'POST', body: JSON.stringify(body) });
        const grn = data.data;
        if (grn.status === 'posted') {
          const msg = `+${grn.stocked_pcs} pcs to liquid` + (grn.excess_pcs > 0 ? `; ${grn.excess_pcs} excess held` : '') + '. A/P deferred to Accounts.';
          toast('GRN Posted', `${grn.grn_number}: ${msg}`, 'ok');
        } else {
          toast('GRN Saved', `${grn.grn_number} pending post approval. Stock unchanged.`, 'info');
        }
        await this.boot();
        if (window.M2?.boot) await window.M2.boot();
        if (typeof refreshAll === 'function') refreshAll();
      } catch (err) {
        toast('GRN Failed', err.message, 'warn');
      }
    },

    async approveExcess(grnId) {
      if (!grnId) return;
      try {
        const data = await this.api(`/inventory/grns/${grnId}/approve-excess`, { method: 'POST', body: '{}' });
        toast('Excess Approved', `${data.data.grn_number}: excess released to available stock`, 'ok');
        await this.boot();
      } catch (e) {
        toast('Excess Failed', e.message, 'warn');
      }
    },

    ensureTransferIdempotencyKey() {
      const el = document.getElementById('liq-tr-idempotency');
      if (el && !el.value) {
        el.value = this.uuid();
      }
      return el?.value || this.uuid();
    },

    refreshTransferIdempotencyKey() {
      const el = document.getElementById('liq-tr-idempotency');
      if (el) {
        el.value = this.uuid();
      }
    },

    async transfer(e) {
      e.preventDefault();
      if (this._liquidBusy) {
        return;
      }
      this._liquidBusy = true;
      const confirmBtn = document.getElementById('liq-tr-confirm');
      if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.style.opacity = '0.6';
      }
      const type = document.getElementById('liq-tr-type')?.value;
      const batchId = document.getElementById('liq-tr-source')?.value;
      const qty = Number(document.getElementById('liq-tr-qty')?.value || 0);
      const dest = document.getElementById('liq-tr-dest')?.value;
      const idem = this.ensureTransferIdempotencyKey();
      try {
        await this.api('/inventory/liquid/transfer-or-adjust', {
          method: 'POST',
          body: JSON.stringify({
            type,
            batch_id: Number(batchId),
            quantity: qty,
            warehouse_to_id: type === 'TRANSFER' ? Number(dest) : null,
            idempotency_key: idem,
          }),
        });
        // New intentional action requires a new key (safe after success or successful replay).
        this.refreshTransferIdempotencyKey();
        toast(type === 'TRANSFER' ? 'Transferred' : 'Adjusted', 'Liquid stock updated.', 'ok');
        closeModal('liquid-transfer-modal');
        await this.boot();
      } catch (err) {
        toast('Liquid Action Failed', err.message, 'warn');
      } finally {
        this._liquidBusy = false;
        if (confirmBtn) {
          confirmBtn.disabled = false;
          confirmBtn.style.opacity = '1';
        }
      }
    },
  };

  window.M3 = M3;

  window.renderModule3 = function () {
    if (M3.payload) {
      M3.fillPoSelect();
      M3.renderDrafts(M3.payload.draft_grns || []);
      M3.renderLiquid(M3.payload.liquid_batches || []);
      M3.fillTransferModal(M3.payload);
      M3.syncPrototypeState(M3.payload);
    }
  };

  window.loadGRNDetails = function () {
    M3.loadDetails();
  };

  window.recalcGRN = function () {
    M3.recalc();
  };

  window.handlePostGRN = function (e) {
    M3.submitGrn(e);
  };

  window.handleLiquidTransfer = function (e) {
    M3.transfer(e);
  };

  const prevOpen = window.openModal;
  window.openModal = function (id) {
    if (typeof prevOpen === 'function') prevOpen(id);
    if (id === 'liquid-transfer-modal' && M3.payload) {
      M3.fillTransferModal(M3.payload);
      M3.refreshTransferIdempotencyKey();
      M3._liquidBusy = false;
      const confirmBtn = document.getElementById('liq-tr-confirm');
      if (confirmBtn) {
        confirmBtn.disabled = false;
        confirmBtn.style.opacity = '1';
      }
    }
  };

  const prevOnload = window.onload;
  window.onload = async function () {
    if (typeof prevOnload === 'function') prevOnload();
    await M3.boot();
  };

  // Re-boot when navigating to module 3
  const prevSwitch = window.switchModule;
  window.switchModule = function (mod) {
    if (typeof prevSwitch === 'function') prevSwitch(mod);
    if (mod === 'mod3') {
      M3.boot();
    }
  };
})();
