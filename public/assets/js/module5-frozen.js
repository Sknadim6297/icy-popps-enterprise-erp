/* Phase 5 — Frozen Stock & Warehouse Management (Laravel-backed) */
(function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  const M5 = {
    payload: null,
    permissions: {},
    dispatchBusy: false,
    reconcileBusy: false,
    stickyDispatchKey: null,
    stickyReconcileKey: null,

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
      return 'fz-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    },

    skuLabel(count) {
      const n = Number(count || 0);
      return `${n} SKU${n === 1 ? '' : 's'}`;
    },

    navigateToCart() {
      // Navigation only — never deduct frozen stock from Module 5.
      if (typeof switchModule === 'function') switchModule('mod6');
    },

    setConfirmBusy(busy) {
      const btn = document.getElementById('frz-disp-confirm')
        || document.querySelector('#frozen-dispatch-modal button[type="submit"]');
      if (!btn) return;
      btn.disabled = !!busy;
      btn.textContent = busy ? 'Processing…' : 'Confirm';
    },

    async boot() {
      try {
        this.payload = await this.api('/inventory/frozen-payload');
        this.permissions = this.payload.permissions || {};
        this.syncState();
        this.render();
      } catch (e) {
        console.error(e);
        if (typeof toast === 'function') toast('Module 5 Load Error', e.message, 'warn');
      }
      if (window.lucide) lucide.createIcons();
    },

    syncState() {
      if (!window.state) return;
      window.state.frozenZones = (this.payload.zones || []).map((z) => ({
        id: String(z.id),
        zone: z.zone,
        flavour: z.flavour,
        size: z.size,
        existing: z.existing,
        added: z.added,
        netSale: z.netSale,
        mrp: z.mrp,
        cost_per_piece: Number(z.cost_per_piece || 0),
        valuation: Number(z.valuation || 0),
        rate: Number(z.cost_per_piece || 0),
        live: z.live,
        pkts_text: z.pkts_text,
        boxes_text: z.boxes_text,
        expiry: z.expiry || null,
        freezing_batches: z.freezing_batches || [],
        expired: !!z.expired,
        has_expired_layers: !!z.has_expired_layers,
        distributable_pcs: Number(z.distributable_pcs ?? z.live ?? 0),
        expired_pcs: Number(z.expired_pcs || 0),
      }));
      window.state.franchises = (this.payload.franchises || []).map((f) => ({
        id: String(f.id),
        code: f.code,
        name: f.name,
        partner: f.partner,
        stockPcs: f.stock_pcs,
        turnover: Number(f.turnover || 0),
        receivable: Number(f.receivable || 0),
      }));
      if (this.payload.wastage) {
        window.state.wastagePcs = Number(this.payload.wastage.pcs || 0);
        window.state.wastageValue = Number(this.payload.wastage.value || 0);
      }

      const header = this.payload.header || {};
      const frozenPcs = Number(header.frozen_pcs ?? this.payload.total_live_pcs ?? 0);
      if (typeof window.syncInventoryHeaderKpis === 'function') {
        window.syncInventoryHeaderKpis({
          liquid_pcs: Number(header.liquid_pcs ?? 0),
          frozen_pcs: frozenPcs,
          running_batches: Number(header.running_batches ?? 0),
          frozen_boxes: Number(header.frozen_boxes ?? this.payload.sidebar_boxes ?? Math.floor(frozenPcs / 432)),
        });
      } else {
        const badge = document.getElementById('sb-frozen');
        if (badge) {
          badge.textContent = `${Number(this.payload.sidebar_boxes ?? 0)} Box`;
        }
      }
      const franBadge = document.getElementById('sb-fran');
      if (franBadge) {
        franBadge.textContent = `${(this.payload.franchises || []).length} Active`;
      }
    },

    render() {
      if (!this.payload) return;
      const k = this.payload.kpis || {};
      const set = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
      };
      set('m5-kpi-df1', `${Number(k.df1_pcs || 0).toLocaleString('en-IN')} pcs`);
      set('m5-kpi-df1-sub', k.df1_sub || '0 Pkts + 0 pcs • 0 Box, 0 Pkt, 0 pc');
      set('m5-kpi-df1-badge', k.df1_badge || '40 ML Zone');
      set('m5-kpi-df2', `${Number(k.df2_pcs || 0).toLocaleString('en-IN')} pcs`);
      set('m5-kpi-df2-sub', k.df2_sub || '0 Pkts + 0 pcs • 0 Box, 0 Pkt, 0 pc');
      set('m5-kpi-df2-badge', k.df2_badge || '80 ML Zone');
      set('m5-kpi-unf', `${Number(k.unf_packs || 0).toLocaleString('en-IN')} packs`);
      set('m5-kpi-unf-badge', k.unf_badge || 'Ambient');
      set('m5-kpi-tot', `${Number(k.total_units || 0).toLocaleString('en-IN')} units`);
      set(
        'm5-kpi-tot-sub',
        `${Number(k.total_packets || 0)} Pkts • ${Number(k.total_boxes || 0)} Box • ${k.valuation_text || '₹0.00'}`
      );

      const counts = this.payload.sku_counts || {};
      const filterEl = document.getElementById('m5-zone-filter');
      if (filterEl) {
        const allOpt = filterEl.querySelector('option[value="ALL"]');
        if (allOpt) {
          allOpt.textContent = `All Zones (${this.skuLabel(counts.ALL ?? this.payload.sku_count)})`;
        }
        const df1Opt = filterEl.querySelector('option[value="DEEP FREEZE 1"]');
        if (df1Opt) df1Opt.textContent = `DEEP FREEZE 1 (40 ML) — ${this.skuLabel(counts['DEEP FREEZE 1'])}`;
        const df2Opt = filterEl.querySelector('option[value="DEEP FREEZE 2"]');
        if (df2Opt) df2Opt.textContent = `DEEP FREEZE 2 (80 ML) — ${this.skuLabel(counts['DEEP FREEZE 2'])}`;
        const unfOpt = filterEl.querySelector('option[value="UN-FREEZE"]');
        if (unfOpt) unfOpt.textContent = `UN-FREEZE (Family Pack) — ${this.skuLabel(counts['UN-FREEZE'])}`;
      }
      const filter = filterEl ? filterEl.value : 'ALL';
      const rows = (this.payload.zones || []).filter((z) => filter === 'ALL' || z.zone === filter);

      const body = document.getElementById('m5-frozen-body');
      if (body) {
        if (!rows.length) {
          body.innerHTML = `<tr><td class="td-left" colspan="9" style="padding:18px;color:var(--slate-500);">No frozen / ambient zone stock yet. Complete a freezing batch (Module 4) or Family Pack GRN to UN-FREEZE.</td></tr>`;
        } else {
          body.innerHTML = rows.map((item) => {
            const zBadge = item.zone === 'DEEP FREEZE 1' ? 'badge-sky' : item.zone === 'DEEP FREEZE 2' ? 'badge-indigo' : 'badge-emerald';
            const batches = (item.freezing_batches || [])
              .map((b) => {
                const rem = b.remaining_pcs != null ? b.remaining_pcs : b.ready_pcs;
                return `${b.batch_number} (${rem} pcs @ ₹${Number(b.unit_cost || 0).toFixed(2)})`;
              })
              .join(', ');
            const batchLine = batches
              ? `<div style="font-size:10.5px;color:var(--slate-500);margin-top:2px;">Layers: ${batches}</div>`
              : '';
            const expiryLine = item.expiry
              ? `<div style="font-size:10.5px;color:${item.expired ? 'var(--rose-600)' : 'var(--slate-500)'};">Exp ${item.expiry}${item.expired ? ' (expired)' : ''}</div>`
              : '';
            const valLine = `<div style="font-size:10.5px;color:var(--slate-500);">Cost ₹${Number(item.cost_per_piece || 0).toFixed(2)} • Val ₹${Number(item.valuation || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            return `
          <tr>
            <td class="td-left"><span class="badge ${zBadge}">${item.zone}</span></td>
            <td class="td-left"><strong>${item.flavour}</strong> (${item.size})${batchLine}${expiryLine}${valLine}</td>
            <td class="td-right">${Number(item.existing).toLocaleString('en-IN')}</td>
            <td class="td-right" style="color:var(--emerald-600);">+${Number(item.added).toLocaleString('en-IN')}</td>
            <td class="td-right" style="color:var(--amber-600);">-${Number(item.netSale).toLocaleString('en-IN')}</td>
            <td class="td-right"><strong>${Number(item.live).toLocaleString('en-IN')}</strong></td>
            <td class="td-right" style="color:var(--sky-700);">${item.pkts_text}</td>
            <td class="td-right" style="color:var(--emerald-600);">${item.boxes_text}</td>
            <td class="td-right">₹${item.mrp}</td>
          </tr>`;
          }).join('');
        }
      }

      const audit = document.getElementById('m5-audit-body');
      if (audit) {
        if (!rows.length) {
          audit.innerHTML = `<tr><td class="td-left" colspan="5" style="padding:18px;color:var(--slate-500);">No SKUs to reconcile.</td></tr>`;
        } else {
          audit.innerHTML = rows.map((item) => {
            const live = Number(item.live);
            return `
          <tr>
            <td class="td-left"><span class="badge badge-slate">${item.zone}</span></td>
            <td class="td-left"><strong>${item.flavour}</strong> (${item.size})</td>
            <td class="td-right">${live} pcs</td>
            <td class="td-right"><input type="number" class="control num phys-inp" data-id="${item.id}" data-sys="${live}" value="${live}" min="0" style="height:30px;width:95px;text-align:right;" oninput="previewPhys(this)" /></td>
            <td class="td-right" id="pvar-${item.id}" style="color:var(--emerald-600);">0 pcs</td>
          </tr>`;
          }).join('');
        }
      }

      const mov = document.getElementById('m5-movements-body');
      if (mov) {
        const rowsM = this.payload.movements || [];
        if (!rowsM.length) {
          mov.innerHTML = `<tr><td class="td-left" colspan="5" style="padding:14px;color:var(--slate-500);">No frozen stock movements yet.</td></tr>`;
        } else {
          mov.innerHTML = rowsM.map((m) => `
            <tr>
              <td class="td-left">${m.number || '—'}</td>
              <td class="td-left">${m.type || '—'}</td>
              <td class="td-right">${Number(m.qty_pcs || 0).toLocaleString('en-IN')}</td>
              <td class="td-right">₹${Number(m.total_cost || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
              <td class="td-left" style="font-size:11px;">${m.notes || ''} <span style="color:var(--slate-400);">${m.at || ''}</span></td>
            </tr>`).join('');
        }
      }
    },

    async openDispatch(type) {
      this.stickyDispatchKey = this.uuid();
      this.dispatchBusy = false;
      this.setConfirmBusy(false);

      if (type === 'FRANCHISE') {
        try {
          const partnerPayload = await this.api('/inventory/franchises/payload');
          this.payload.franchises = (partnerPayload.franchises || [])
            .filter((franchise) => franchise.is_active !== false)
            .map((franchise) => ({
              id: franchise.id,
              code: franchise.code,
              name: franchise.name,
              partner: franchise.partner,
              stock_pcs: franchise.stock_pcs,
              turnover: franchise.turnover,
              receivable: franchise.receivable,
              label: `${franchise.code} — ${franchise.name} (${franchise.partner || ''})`,
            }));
          this.syncState();
        } catch (error) {
          if (typeof toast === 'function') toast('Franchise Load Error', error.message, 'warn');
          return;
        }
      }

      const typeEl = document.getElementById('frz-disp-type');
      if (typeEl) typeEl.value = type;
      if (typeof toggleFrozenDispFields === 'function') toggleFrozenDispFields();

      const liveZones = (this.payload?.zones || []).filter((z) => {
        if (Number(z.live) <= 0) return false;
        if (type === 'FRANCHISE') return Number(z.distributable_pcs ?? 0) > 0;
        return true; // MELT / expiry write-off may include expired layers
      });
      const batchSel = document.getElementById('frz-disp-batch');
      if (batchSel) {
        batchSel.innerHTML = liveZones.length
          ? liveZones.map((i) => {
              const batches = (i.freezing_batches || [])
                .map((b) => {
                  const rem = b.remaining_pcs != null ? b.remaining_pcs : b.ready_pcs;
                  return `${b.batch_number}:${rem}`;
                })
                .join('/');
              const batchHint = batches ? ` [${batches}]` : '';
              const dist = Number(i.distributable_pcs ?? i.live);
              const exp = Number(i.expired_pcs || 0);
              const availHint = type === 'FRANCHISE'
                ? `Distributable: ${dist} pcs`
                : `Live: ${i.live} pcs${exp ? ` (expired ${exp})` : ''}`;
              return `<option value="${i.id}">[${i.zone}] ${i.flavour} (${i.size}) — ${availHint}${batchHint}</option>`;
            }).join('')
          : `<option value="">${type === 'FRANCHISE' ? 'No distributable (non-expired) stock' : 'No live stock available'}</option>`;
      }

      const franSel = document.getElementById('frz-disp-fran');
      if (franSel) {
        franSel.innerHTML = (this.payload?.franchises || [])
          .map((f) => `<option value="${f.id}">${f.label || (f.code + ' — ' + f.name)}</option>`)
          .join('') || '<option value="">No franchise outlets</option>';
      }

      if (typeof openModal === 'function') openModal('frozen-dispatch-modal');
    },

    async handleDispatch(e) {
      e.preventDefault();
      if (this.dispatchBusy) return;

      const action = document.getElementById('frz-disp-type')?.value || 'MELT';
      const zoneId = document.getElementById('frz-disp-batch')?.value;
      const qty = Math.max(1, Number(document.getElementById('frz-disp-qty')?.value) || 0);
      const franchiseId = document.getElementById('frz-disp-fran')?.value || null;

      if (!zoneId) {
        toast('Insufficient Stock', 'No SKU selected.', 'warn');
        return;
      }

      if (action === 'FRANCHISE' && !this.permissions.dispatch_franchise) {
        toast('Unauthorized', 'You cannot allocate to franchise.', 'warn');
        return;
      }
      if (action === 'FRANCHISE' && !franchiseId) {
        toast('Franchise Required', 'Register an active franchise outlet before issuing stock. Do not create dummy masters on the live database for testing.', 'warn');
        return;
      }
      if (action === 'MELT' && !this.permissions.writeoff_melt) {
        toast('Unauthorized', 'You cannot write off melt/expiry.', 'warn');
        return;
      }

      if (!this.stickyDispatchKey) this.stickyDispatchKey = this.uuid();

      this.dispatchBusy = true;
      this.setConfirmBusy(true);
      try {
        const data = await this.api('/inventory/frozen/dispatch', {
          method: 'POST',
          body: JSON.stringify({
            action_type: action,
            frozen_zone_stock_id: Number(zoneId),
            franchise_id: action === 'FRANCHISE' ? Number(franchiseId) : null,
            qty_pcs: qty,
            idempotency_key: this.stickyDispatchKey,
          }),
        });
        this.stickyDispatchKey = null;
        this.payload = { ...this.payload, ...data.payload, permissions: this.permissions };
        this.syncState();
        this.render();
        toast('Stock Updated', data.message || `Processed ${qty} pcs.`, 'ok');
        if (typeof closeModal === 'function') closeModal('frozen-dispatch-modal');
        if (window.M4?.boot) await window.M4.boot();
        if (window.M8?.boot) await window.M8.boot();
      } catch (err) {
        toast('Dispatch Failed', err.message, 'warn');
      } finally {
        this.dispatchBusy = false;
        this.setConfirmBusy(false);
      }
    },

    async reconcile() {
      if (this.reconcileBusy) return;
      if (!this.permissions.reconcile) {
        toast('Unauthorized', 'You cannot reconcile physical counts.', 'warn');
        return;
      }
      const lines = [];
      document.querySelectorAll('.phys-inp').forEach((inp) => {
        lines.push({
          id: Number(inp.dataset.id),
          physical_pcs: Math.max(0, Number(inp.value) || 0),
        });
      });
      if (!lines.length) {
        toast('Audit Complete', 'No SKUs to reconcile.', 'ok');
        return;
      }

      if (!this.stickyReconcileKey) this.stickyReconcileKey = this.uuid();

      const btn = document.querySelector('button[onclick="reconcilePhysicalFrozen()"]');
      this.reconcileBusy = true;
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Reconciling…';
      }
      try {
        const data = await this.api('/inventory/frozen/reconcile', {
          method: 'POST',
          body: JSON.stringify({
            lines,
            idempotency_key: this.stickyReconcileKey,
          }),
        });
        this.stickyReconcileKey = null;
        this.payload = { ...this.payload, ...data.payload, permissions: this.permissions };
        this.syncState();
        this.render();
        toast('Audit Complete', data.message, 'ok');
        if (window.M4?.boot) await window.M4.boot();
      } catch (err) {
        toast('Reconcile Failed', err.message, 'warn');
      } finally {
        this.reconcileBusy = false;
        if (btn) {
          btn.disabled = false;
          btn.textContent = 'Reconcile Physical Count';
        }
      }
    },
  };

  window.M5 = M5;

  window.renderModule5 = function () {
    if (M5.payload) M5.render();
    else M5.boot();
  };

  window.openFrozenDispatch = function (type) {
    M5.openDispatch(type);
  };

  window.handleFrozenDispatch = function (e) {
    M5.handleDispatch(e);
  };

  window.reconcilePhysicalFrozen = function () {
    M5.reconcile();
  };

  window.previewPhys = function (el) {
    const diff = (Number(el.value) || 0) - Number(el.dataset.sys);
    const cell = document.getElementById(`pvar-${el.dataset.id}`);
    if (!cell) return;
    cell.textContent = diff === 0 ? '0 pcs' : diff > 0 ? `+${diff} pcs` : `${diff} pcs`;
    cell.style.color = diff === 0 ? 'var(--emerald-600)' : 'var(--rose-600)';
  };

  const prevOnload = window.onload;
  window.onload = async function () {
    if (typeof prevOnload === 'function') prevOnload();
    await M5.boot();
  };

  const prevSwitch = window.switchModule;
  window.switchModule = function (mod) {
    if (typeof prevSwitch === 'function') prevSwitch(mod);
    if (mod === 'mod5') M5.boot();
  };

  if (window.M4) {
    const origBoot = window.M4.boot.bind(window.M4);
    window.M4.boot = async function () {
      await origBoot();
      if (document.getElementById('view-mod5') && !document.getElementById('view-mod5').classList.contains('hidden')) {
        await M5.boot();
      }
    };
  }
})();
