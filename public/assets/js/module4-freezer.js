/* Phase 4 — Freezer & Freezing Management (Laravel-backed) */
(function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  const M4 = {
    payload: null,
    permissions: {},
    busy: false,
    startIdempotencyKey: null,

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
      return 'frz-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    },

    async boot() {
      try {
        this.payload = await this.api('/inventory/freezer-payload');
        this.permissions = this.payload.permissions || {};
        this.render();
        this.syncState();
      } catch (e) {
        console.error(e);
        if (typeof toast === 'function') toast('Module 4 Load Error', e.message, 'warn');
      }
      if (window.lucide) lucide.createIcons();
    },

    syncState() {
      if (!window.state) return;
      window.state.freezers = (this.payload.freezers || []).map((f) => ({
        id: f.code,
        dbId: f.id,
        dedicated: f.dedicated,
        location: f.location,
        capacityPcs: f.capacity_pcs,
        tempC: f.temp_c,
        maintenance: f.maintenance,
      }));
      window.state.freezingBatches = (this.payload.freezing_batches || []).map((b) => ({
        id: b.batch_number,
        dbId: b.id,
        freezerId: b.freezer,
        flavour: b.flavour,
        size: b.size,
        pcs: b.pcs,
        window: b.window,
        status: b.status_label,
        status_value: b.status,
      }));
      // Keep prototype liquid/frozen mirrors aligned with Module 4 payload (incl. empty arrays → 0).
      window.state.liquidInventory = (this.payload.liquid_batches || []).map((b) => ({
        id: String(b.id),
        flavour: b.flavour,
        size: b.size,
        batch: b.batch,
        expiry: b.expiry,
        location: b.location,
        pcs: Number(b.pcs || 0),
        rate: Number(b.rate || 0),
      }));
      window.state.frozenZones = (this.payload.frozen_zone_stock || []).map((z, idx) => ({
        id: String(z.zone + '-' + (z.flavour || idx)),
        zone: z.zone,
        flavour: z.flavour,
        size: z.size,
        live: Number(z.live_pcs || 0),
        existing: 0,
        added: Number(z.live_pcs || 0),
        netSale: 0,
        cost_per_piece: Number(z.cost || 0),
        rate: Number(z.cost || 0),
      }));

      const header = this.payload.header || {};
      const liquidPcs = Object.prototype.hasOwnProperty.call(header, 'liquid_pcs')
        ? Number(header.liquid_pcs)
        : (this.payload.liquid_batches || []).reduce((s, b) => s + Number(b.pcs || 0), 0);
      const frozenPcs = Object.prototype.hasOwnProperty.call(header, 'frozen_pcs')
        ? Number(header.frozen_pcs)
        : (this.payload.frozen_zone_stock || []).reduce((s, z) => s + Number(z.live_pcs || 0), 0);
      const running = Object.prototype.hasOwnProperty.call(header, 'running_batches')
        ? Number(header.running_batches)
        : (this.payload.freezing_batches || []).filter((b) => b.status !== 'ready').length;

      if (typeof window.syncInventoryHeaderKpis === 'function') {
        window.syncInventoryHeaderKpis({
          liquid_pcs: liquidPcs,
          frozen_pcs: frozenPcs,
          running_batches: running,
          frozen_boxes: Object.prototype.hasOwnProperty.call(header, 'frozen_boxes')
            ? Number(header.frozen_boxes)
            : Math.floor(frozenPcs / 432),
        });
      } else {
        const badge = document.getElementById('sb-frz');
        if (badge) badge.textContent = `${running} Run`;
        const liqEl = document.getElementById('top-liq-pcs');
        if (liqEl) liqEl.textContent = `${liquidPcs.toLocaleString('en-IN')} pcs`;
        const frzEl = document.getElementById('top-frz-pcs');
        if (frzEl) frzEl.textContent = `${frozenPcs.toLocaleString('en-IN')} pcs`;
      }
    },

    render() {
      this.renderFreezers();
      this.renderSources();
      this.renderBatches();
      this.syncStartFormEnabled();
      const regBtn = document.getElementById('m4-register-btn');
      if (regBtn) regBtn.style.display = this.permissions.create_freezer ? '' : 'none';
    },

    syncStartFormEnabled() {
      const liq = this.payload?.liquid_batches || [];
      const tgt = document.getElementById('frz-target-select');
      const qty = document.getElementById('frz-qty-input');
      const startBtn = document.querySelector('#view-mod4 form button[type="submit"]');
      const hasLiquid = liq.length > 0;
      const hasTarget = !!(tgt && tgt.value);
      const canStart = !!(this.permissions.start && hasLiquid && hasTarget);
      if (qty) {
        qty.disabled = !canStart;
        if (!hasLiquid) qty.value = '';
      }
      if (startBtn) {
        startBtn.disabled = !canStart;
        startBtn.style.opacity = canStart ? '1' : '0.5';
        startBtn.title = hasLiquid
          ? (hasTarget ? 'Start freezing batch' : 'Select a compatible target freezer')
          : 'No eligible liquid stock available';
      }
    },

    /**
     * Utilization from backend occupied_pcs (already live stored + in-process; do not add again).
     * Zero capacity → 0% safely.
     */
    capacityUtilization(f) {
      const cap = Math.max(0, Number(f.capacity_pcs) || 0);
      const occ = Math.max(0, Number(f.occupied_pcs) || 0);
      const pct = cap > 0 ? Math.round((occ / cap) * 100) : 0;
      const tone = pct >= 100 ? 'is-full' : (pct >= 80 ? 'is-warn' : '');
      return { cap, occ, pct, barPct: Math.min(100, Math.max(0, pct)), tone };
    },

    renderFreezers() {
      const body = document.getElementById('m4-frz-body');
      if (!body) return;
      const rows = this.payload?.freezers || [];
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="7" class="td-left" style="color:var(--text-muted);">No freezers registered. Use Register Freezer to create DEEP FREEZE 1 / 2 / UN-FREEZE.</td></tr>';
        return;
      }
      body.innerHTML = rows.map((f) => {
        const boxes = Math.floor(Number(f.capacity_pcs) / 432);
        const util = this.capacityUtilization(f);
        const logBtn = f.is_ambient
          ? '<span style="color:var(--text-muted);font-size:11px;">Ambient</span>'
          : (this.permissions.log_temp
            ? `<button class="btn btn-xs btn-outline" type="button" onclick="M4.openLogTemp(${f.id})">Log Temp</button>`
            : '—');
        return `<tr>
          <td class="td-left num"><strong>${f.code}</strong></td>
          <td class="td-left"><strong>${f.dedicated}</strong><div style="font-size:11px;color:var(--text-muted);">${f.location || ''}</div></td>
          <td class="td-right">${Number(f.capacity_pcs).toLocaleString('en-IN')} pcs (${boxes} Box)</td>
          <td class="td-right"><span class="cap-bar-bg" title="${util.occ.toLocaleString('en-IN')} / ${util.cap.toLocaleString('en-IN')} pcs"><span class="cap-bar-fill ${util.tone}" style="width:${util.barPct}%;"></span></span><span class="cap-bar-pct num ${util.tone}">${util.pct}%</span> <strong>${util.occ.toLocaleString('en-IN')} pcs</strong></td>
          <td class="td-center"><span class="badge badge-sky num" title="Manual reading">${f.temp_c}°C</span><div style="font-size:10px;color:var(--text-muted);">manual</div></td>
          <td class="td-left" style="font-size:11px;color:var(--text-sub);">${f.maintenance || ''}</td>
          <td class="td-center">${logBtn}</td>
        </tr>`;
      }).join('');
    },

    zoneForSize(sizeName) {
      const s = String(sizeName || '');
      if (s.includes('80')) return 'DEEP FREEZE 2';
      if (s.includes('70')) return 'UN-FREEZE';
      return 'DEEP FREEZE 1';
    },

    renderSources() {
      const src = document.getElementById('frz-source-select');
      const tgt = document.getElementById('frz-target-select');
      if (src) {
        const liq = this.payload?.liquid_batches || [];
        src.innerHTML = liq.length
          ? liq.map((i) => `<option value="${i.id}">${i.flavour} (${i.size}) — ${i.batch} [Avail: ${i.pcs} pcs @ ₹${Number(i.rate || 0).toFixed(2)}]</option>`).join('')
          : '<option value="">No available liquid batches</option>';
        src.onchange = () => this.syncTargetFreezers();
      }
      this.syncTargetFreezers();
    },

    syncTargetFreezers() {
      const src = document.getElementById('frz-source-select');
      const tgt = document.getElementById('frz-target-select');
      if (!tgt) return;
      const liq = this.payload?.liquid_batches || [];
      if (!liq.length) {
        tgt.innerHTML = '<option value="">No freezer — no liquid stock</option>';
        this.syncStartFormEnabled();
        return;
      }
      const selected = liq.find((i) => String(i.id) === String(src?.value));
      const required = this.zoneForSize(selected?.size);
      const frz = (this.payload?.freezers || []).filter((f) => !f.is_ambient && f.code === required);
      tgt.innerHTML = frz.length
        ? frz.map((f) => `<option value="${f.id}">${f.code} — ${f.dedicated} (rem ${f.remaining_pcs} pcs)</option>`).join('')
        : `<option value="">No freezer for ${required}</option>`;
      this.syncStartFormEnabled();
    },

    renderBatches() {
      const body = document.getElementById('m4-batch-body');
      if (!body) return;
      const rows = this.payload?.freezing_batches || [];
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="5" class="td-left" style="color:var(--text-muted);">No freezing batches yet.</td></tr>';
        return;
      }
      body.innerHTML = rows.map((b) => {
        let btn = '—';
        if (b.status === 'pending' && this.permissions.start) {
          btn = `<button class="btn btn-xs btn-primary" type="button" onclick="M4.advance(${b.id})">Start</button>`;
        } else if (b.status === 'in_process' && this.permissions.complete) {
          btn = `<button class="btn btn-xs btn-success" type="button" onclick="M4.openComplete(${b.id})">Mark Ready</button>`;
        } else if (b.status === 'ready') {
          btn = '<span style="color:var(--text-muted);font-size:11px;">In Freezer</span>';
        }
        return `<tr>
          <td class="td-left num"><strong>${b.batch_number}</strong><div style="font-size:11px;color:var(--sky-700);">${b.freezer} • ${b.window}</div></td>
          <td class="td-left"><strong>${b.flavour}</strong> (${b.size})</td>
          <td class="td-right"><strong>${b.pcs}</strong></td>
          <td class="td-center"><span class="badge ${b.badge}">${b.status_label}</span></td>
          <td class="td-center">${btn}</td>
        </tr>`;
      }).join('');
    },

    openLogTemp(id) {
      const f = (this.payload?.freezers || []).find((x) => Number(x.id) === Number(id));
      if (!f) return;
      document.getElementById('log-temp-freezer-id').value = String(f.id);
      document.getElementById('log-temp-c').value = String(f.temp_c ?? -20);
      document.getElementById('log-temp-info').textContent =
        `${f.code}: enter observed °C (manual operator reading — not a live sensor).`;
      openModal('log-temp-modal');
    },

    async logTemp(e) {
      e.preventDefault();
      if (this.busy) return;
      this.busy = true;
      try {
        const id = document.getElementById('log-temp-freezer-id').value;
        const temp = Number(document.getElementById('log-temp-c').value);
        const data = await this.api(`/inventory/freezers/${id}/log-temp`, {
          method: 'POST',
          body: JSON.stringify({ temp_c: temp }),
        });
        toast('Temp Logged', `${data.data.code} manual reading ${data.data.temp_c}°C saved.`, 'info');
        closeModal('log-temp-modal');
        await this.boot();
      } catch (err) {
        toast('Temp Log Failed', err.message, 'warn');
      } finally {
        this.busy = false;
      }
    },

    async register(e) {
      e.preventDefault();
      if (this.busy) return;
      this.busy = true;
      const submit = document.getElementById('reg-frz-submit');
      if (submit) submit.disabled = true;
      try {
        await this.api('/inventory/freezers', {
          method: 'POST',
          body: JSON.stringify({
            code: document.getElementById('reg-frz-id').value.trim(),
            dedicated_sku_zone: document.getElementById('reg-frz-loc').value,
            capacity_boxes: Number(document.getElementById('reg-frz-boxes').value || 1),
            temp_c: Number(document.getElementById('reg-frz-temp').value || -20),
          }),
        });
        toast('Freezer Registered', 'Saved to database.', 'ok');
        closeModal('register-freezer-modal');
        await this.boot();
      } catch (err) {
        toast('Register Failed', err.message, 'warn');
      } finally {
        this.busy = false;
        if (submit) submit.disabled = false;
      }
    },

    async start(e) {
      e.preventDefault();
      if (this.busy) return;
      const liq = this.payload?.liquid_batches || [];
      const sourceId = Number(document.getElementById('frz-source-select')?.value || 0);
      const freezerId = Number(document.getElementById('frz-target-select')?.value || 0);
      if (!liq.length || !sourceId || !freezerId) {
        toast('Freezing Failed', 'No eligible liquid stock or target freezer selected.', 'warn');
        this.syncStartFormEnabled();
        return;
      }
      this.busy = true;
      if (!this.startIdempotencyKey) this.startIdempotencyKey = this.uuid();
      try {
        const data = await this.api('/inventory/freezing-batches', {
          method: 'POST',
          body: JSON.stringify({
            liquid_stock_batch_id: sourceId,
            freezer_id: freezerId,
            quantity: Number(document.getElementById('frz-qty-input').value || 0),
            start_time: document.getElementById('frz-start-time').value,
            end_time: document.getElementById('frz-end-time').value,
            idempotency_key: this.startIdempotencyKey,
            start_immediately: true,
          }),
        });
        this.startIdempotencyKey = null;
        document.getElementById('frz-qty-input').value = '';
        toast('Freezing Started', `${data.data.batch_number} is now In Process.`, 'ok');
        await this.boot();
        if (window.M3?.boot) await window.M3.boot();
        if (window.M5?.boot) await window.M5.boot();
      } catch (err) {
        toast('Freezing Failed', err.message, 'warn');
      } finally {
        this.busy = false;
      }
    },

    async advance(id) {
      if (this.busy) return;
      this.busy = true;
      try {
        await this.api(`/inventory/freezing-batches/${id}/advance`, { method: 'POST', body: '{}' });
        toast('Started', 'Batch is now In Process.', 'ok');
        await this.boot();
        if (window.M3?.boot) await window.M3.boot();
      } catch (e) {
        toast('Start Failed', e.message, 'warn');
      } finally {
        this.busy = false;
      }
    },

    openComplete(id) {
      const b = (this.payload?.freezing_batches || []).find((x) => Number(x.id) === Number(id));
      if (!b) return;
      document.getElementById('comp-frz-id').value = String(b.id);
      document.getElementById('comp-frz-loss').value = 0;
      document.getElementById('comp-frz-info').textContent =
        `${b.batch_number} (${b.freezer}): ${b.flavour} ${b.size} — ${b.pcs} pcs`;
      openModal('complete-freezing-modal');
    },

    async complete(e) {
      e.preventDefault();
      if (this.busy) return;
      this.busy = true;
      const submit = document.getElementById('comp-frz-submit');
      if (submit) submit.disabled = true;
      const id = document.getElementById('comp-frz-id').value;
      const loss = Number(document.getElementById('comp-frz-loss').value || 0);
      try {
        const data = await this.api(`/inventory/freezing-batches/${id}/complete`, {
          method: 'POST',
          body: JSON.stringify({ loss_pcs: loss }),
        });
        const ready = data.data.ready_pcs;
        toast('Freezing Complete', `+${ready} pcs credited to zone live stock.`, 'ok');
        closeModal('complete-freezing-modal');
        await this.boot();
        if (window.M5?.boot) await window.M5.boot();
        if (window.M3?.boot) await window.M3.boot();
      } catch (err) {
        toast('Complete Failed', err.message, 'warn');
      } finally {
        this.busy = false;
        if (submit) submit.disabled = false;
      }
    },
  };

  window.M4 = M4;

  window.renderModule4 = function () {
    if (M4.payload) M4.render();
  };

  window.logTemp = function (codeOrId) {
    const f = (M4.payload?.freezers || []).find((x) => x.code === codeOrId || String(x.id) === String(codeOrId));
    if (f) M4.openLogTemp(f.id);
  };

  window.handleLogTemp = function (e) {
    M4.logTemp(e);
  };

  window.handleRegisterFreezer = function (e) {
    M4.register(e);
  };

  window.handleStartFreezing = function (e) {
    M4.start(e);
  };

  window.advanceFreezing = function (id) {
    const b = (M4.payload?.freezing_batches || []).find((x) => x.batch_number === id || String(x.id) === String(id));
    if (b) M4.advance(b.id);
  };

  window.openCompleteFreezing = function (id) {
    const b = (M4.payload?.freezing_batches || []).find((x) => x.batch_number === id || String(x.id) === String(id));
    if (b) M4.openComplete(b.id);
  };

  window.handleCompleteFreezing = function (e) {
    M4.complete(e);
  };

  const prevOnload = window.onload;
  window.onload = async function () {
    if (typeof prevOnload === 'function') prevOnload();
    await M4.boot();
  };

  const prevSwitch = window.switchModule;
  window.switchModule = function (mod) {
    if (typeof prevSwitch === 'function') prevSwitch(mod);
    if (mod === 'mod4') M4.boot();
  };
})();
