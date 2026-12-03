/* Phase 2 — real Supplier & Purchase Management (Laravel-backed) */
(function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const fmtINR = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const M2 = {
    products: [],
    suppliers: [],
    warehouses: [],
    flavors: [],
    sizes: [],
    categories: [],
    permissions: {},
    lines: [],
    payload: null,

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
      return 'idem-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    },

    showTab(name) {
      document.querySelectorAll('.m2-tab-panel').forEach((el) => { el.style.display = 'none'; });
      const panel = document.getElementById('m2-tab-' + name);
      if (panel) panel.style.display = 'flex';
      document.querySelectorAll('[data-m2-tab]').forEach((btn) => {
        btn.classList.toggle('btn-primary', btn.getAttribute('data-m2-tab') === name);
        btn.classList.toggle('btn-outline', btn.getAttribute('data-m2-tab') !== name);
      });
      if (window.lucide) lucide.createIcons();
    },

    openReceiveGrn(poId) {
      if (poId) {
        try { sessionStorage.setItem('erp.pendingGrnPoId', String(poId)); } catch (e) { /* ignore */ }
      }
      if (typeof switchModule === 'function') switchModule('mod3');
    },

    async boot() {
      try {
        const [payload, master] = await Promise.all([
          this.api('/procurement/module-payload'),
          this.api('/master/bootstrap'),
        ]);
        this.payload = payload;
        this.permissions = payload.permissions || {};
        this.suppliers = (master.products && payload.suppliers) ? payload.suppliers : payload.suppliers;
        this.warehouses = master.warehouses || [];
        this.flavors = master.flavors || [];
        this.sizes = master.sizes || [];
        this.categories = master.categories || [];
        this.products = (master.products?.data || master.products || []);

        this.fillSelects();
        this.renderOrders(payload.purchase_orders || []);
        this.renderSupplierPerf(payload.suppliers || []);
        this.renderClaims(payload.claims || []);
        await this.renderSupplierDir();
        this.renderSizeDir();
        this.renderCategoryDir();
        this.renderProductDir();
        await this.refreshMappings();
        const idem = document.getElementById('po-idempotency');
        if (idem) idem.value = this.uuid();
        if (document.getElementById('m2-map-effective')) {
          document.getElementById('m2-map-effective').value = new Date().toISOString().slice(0, 10);
        }
        if (!this.permissions.export) {
          const ex = document.getElementById('m2-export-link');
          if (ex) ex.style.display = 'none';
        }
        this.syncPrototypeState(payload);
        if (typeof updatePOPreview === 'function') {
          try { updatePOPreview(); } catch (e) { /* ignore */ }
        }
      } catch (e) {
        console.error(e);
        if (typeof toast === 'function') toast('Module 2 Load Error', e.message, 'warn');
      }
      if (window.lucide) lucide.createIcons();
    },

    syncPrototypeState(payload) {
      if (!window.state) return;
      window.state.purchaseOrders = (payload.purchase_orders || []).map((p) => ({
        id: p.po_number,
        dbId: p.id,
        supplier: p.supplier,
        warehouse: p.warehouse,
        flavour: p.flavour || 'Multi',
        size: p.size || '',
        orderedPcs: p.orderedPcs,
        rate: p.rate,
        status: p.status_label,
      }));
      window.state.suppliers = (payload.suppliers || []).map((s) => ({
        name: s.name,
        onTime: s.onTime,
        payable: Number(s.payable || 0),
      }));
      window.state.claims = payload.claims || [];
      const badge = document.getElementById('sb-pos');
      if (badge) badge.textContent = String(window.state.purchaseOrders.length);
    },

    fillSelects() {
      const setOpts = (el, rows, labelFn, valueFn) => {
        if (!el) return;
        el.innerHTML = rows.map((r) => `<option value="${valueFn(r)}">${labelFn(r)}</option>`).join('');
      };
      const activeFlavors = (this.flavors || []).filter((f) => f.is_active !== false);
      const activeSizes = (this.sizes || []).filter((s) => s.is_active !== false);
      const activeCategories = (this.categories || []).filter((c) => c.is_active !== false);
      setOpts(document.getElementById('po-supplier'), this.payload?.suppliers || [], (s) => s.name, (s) => s.id);
      setOpts(document.getElementById('po-warehouse'), this.warehouses, (w) => w.name, (w) => w.id);
      setOpts(document.getElementById('po-flavour'), activeFlavors, (f) => f.name, (f) => f.name);
      setOpts(document.getElementById('po-size'), activeSizes, (s) => s.label || s.name, (s) => s.name);
      setOpts(document.getElementById('m2-prod-flavor'), activeFlavors, (f) => f.name, (f) => f.id);
      setOpts(document.getElementById('m2-prod-size'), activeSizes, (s) => s.label || s.name, (s) => s.id);
      setOpts(document.getElementById('m2-prod-category'), [{ id: '', name: '— None —' }, ...activeCategories], (c) => c.name, (c) => c.id);
      setOpts(document.getElementById('m2-map-supplier'), this.payload?.suppliers || [], (s) => s.name, (s) => s.id);
      setOpts(document.getElementById('m2-map-product'), this.products, (p) => `${p.sku} — ${p.name}`, (p) => p.id);
      const pay = document.getElementById('sp-pay-name');
      if (pay) {
        const suppliers = this.payload?.suppliers || [];
        pay.innerHTML = suppliers.length
          ? suppliers.map((s) => `<option value="${s.name}">${s.name}</option>`).join('')
          : '<option value="">No suppliers in database</option>';
      }
    },

    findProductByFlavourSize(flavourName, sizeName) {
      return this.products.find((p) => {
        const f = p.flavor?.name || '';
        const s = p.size?.name || '';
        return f === flavourName && s === sizeName;
      }) || null;
    },

    packagingForSelection() {
      const flavour = document.getElementById('po-flavour')?.value;
      const size = document.getElementById('po-size')?.value;
      const product = this.findProductByFlavourSize(flavour, size);
      return {
        product,
        pieces_per_packet: Number(product?.pieces_per_packet || 36),
        packets_per_box: Number(product?.packets_per_box || 12),
      };
    },

    async buildPayloadFromClassicForm(submit) {
      const pack = this.packagingForSelection();
      if (!pack.product) {
        throw new Error('No active product matches the selected flavour and size. Create the product first.');
      }
      const unit = document.getElementById('po-unit').value;
      const qty = Math.max(1, Number(document.getElementById('po-qty').value) || 0);
      const rate = Number(document.getElementById('po-rate').value) || 0;
      const preview = await this.api('/procurement/preview-conversion', {
        method: 'POST',
        body: JSON.stringify({
          quantity: qty,
          unit,
          pieces_per_packet: pack.pieces_per_packet,
          packets_per_box: pack.packets_per_box,
          unit_rate: rate,
        }),
      });
      return {
        supplier_id: Number(document.getElementById('po-supplier').value),
        warehouse_id: Number(document.getElementById('po-warehouse').value),
        idempotency_key: document.getElementById('po-idempotency')?.value || this.uuid(),
        submit: !!submit,
        items: [{
          product_id: Number(pack.product.id),
          quantity: qty,
          order_unit: unit,
          unit_rate: rate,
          pieces_per_packet: pack.pieces_per_packet,
          packets_per_box: pack.packets_per_box,
          client_total_pieces: Number(preview.total_pieces),
        }],
      };
    },

    async saveDraftFromForm() {
      try {
        const data = await this.api('/procurement/purchase-orders', {
          method: 'POST',
          body: JSON.stringify(await this.buildPayloadFromClassicForm(false)),
        });
        toast('Draft Saved', `${data.data.po_number} saved. Inventory unchanged.`, 'ok');
        document.getElementById('po-idempotency').value = this.uuid();
        await this.boot();
        if (typeof refreshAll === 'function') refreshAll();
      } catch (e) {
        toast('Save Failed', e.message, 'warn');
      }
    },

    async submitClassicForm() {
      try {
        const data = await this.api('/procurement/purchase-orders', {
          method: 'POST',
          body: JSON.stringify(await this.buildPayloadFromClassicForm(true)),
        });
        toast('PO Submitted', `${data.data.po_number} queued for approval. Stock unchanged.`, 'info');
        document.getElementById('po-idempotency').value = this.uuid();
        await this.boot();
        if (typeof refreshAll === 'function') refreshAll();
      } catch (e) {
        toast('Submit Failed', e.message, 'warn');
      }
    },

    renderClaims(rows) {
      const body = document.getElementById('m2-claim-body');
      if (!body) return;
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="4" class="td-left" style="color:var(--text-muted);">No debit notes yet. Claims appear after GRN (Module 3).</td></tr>';
        return;
      }
      body.innerHTML = rows.map((c) => `<tr><td class="td-left num"><strong>${c.id}</strong></td><td class="td-left">${c.supplier}<div style="font-size:11px;color:var(--text-muted);">${c.item}</div></td><td class="td-right">${c.pcs} pcs</td><td class="td-right" style="color:var(--rose-600);"><strong>${fmtINR(c.amount)}</strong></td></tr>`).join('');
    },

    productById(id) {
      return this.products.find((p) => String(p.id) === String(id));
    },

    addLine() {
      this.lines.push({ product_id: this.products[0]?.id || '', order_unit: 'pcs', quantity: 36, unit_rate: 5.5, total_pieces: 0, amount: 0 });
      this.renderLines();
    },

    removeLine(idx) {
      this.lines.splice(idx, 1);
      if (!this.lines.length) this.addLine();
      else this.renderLines();
    },

    renderLines() {
      const body = document.getElementById('m2-po-lines');
      if (!body) return;
      body.innerHTML = this.lines.map((line, idx) => {
        const opts = this.products.map((p) => `<option value="${p.id}" ${String(p.id) === String(line.product_id) ? 'selected' : ''}>${p.sku} — ${p.name}</option>`).join('');
        return `<tr>
          <td class="td-left"><select class="control" onchange="M2.lineChange(${idx},'product_id',this.value)">${opts}</select></td>
          <td class="td-left"><select class="control" onchange="M2.lineChange(${idx},'order_unit',this.value)">
            <option value="pcs" ${line.order_unit==='pcs'?'selected':''}>pcs</option>
            <option value="packets" ${line.order_unit==='packets'?'selected':''}>packets</option>
            <option value="boxes" ${line.order_unit==='boxes'?'selected':''}>boxes</option>
          </select></td>
          <td class="td-right"><input class="control num" type="number" min="1" value="${line.quantity}" oninput="M2.lineChange(${idx},'quantity',this.value)"></td>
          <td class="td-right"><input class="control num" type="number" min="0.0001" step="0.0001" value="${line.unit_rate}" oninput="M2.lineChange(${idx},'unit_rate',this.value)"></td>
          <td class="td-right num" id="m2-line-pcs-${idx}">${Number(line.total_pieces||0).toLocaleString('en-IN')}</td>
          <td class="td-right num" id="m2-line-amt-${idx}">${fmtINR(line.amount||0)}</td>
          <td class="td-center"><button type="button" class="btn btn-xs btn-outline" onclick="M2.removeLine(${idx})">✕</button></td>
        </tr>`;
      }).join('');
      this.lines.forEach((_, idx) => this.previewLine(idx));
    },

    async lineChange(idx, field, value) {
      const line = this.lines[idx];
      if (!line) return;
      if (field === 'product_id') {
        line.product_id = value;
        const p = this.productById(value);
        if (p) line.unit_rate = Number(p.purchase_rate);
      } else if (field === 'quantity') line.quantity = Math.max(1, parseInt(value || '1', 10));
      else if (field === 'unit_rate') line.unit_rate = Number(value || 0);
      else if (field === 'order_unit') line.order_unit = value;
      await this.previewLine(idx);
      this.renderLinesAmounts();
      this.recalcHeader();
    },

    async previewLine(idx) {
      const line = this.lines[idx];
      const p = this.productById(line.product_id);
      if (!p || !line.quantity) return;
      try {
        const res = await this.api('/procurement/preview-conversion', {
          method: 'POST',
          body: JSON.stringify({
            quantity: Number(line.quantity),
            unit: line.order_unit,
            pieces_per_packet: Number(p.pieces_per_packet),
            packets_per_box: Number(p.packets_per_box),
            unit_rate: Number(line.unit_rate),
          }),
        });
        line.total_pieces = res.total_pieces;
        line.amount = Number(res.line_amount || 0);
        line.breakdown = res.breakdown;
        line.pieces_per_packet = Number(p.pieces_per_packet);
        line.packets_per_box = Number(p.packets_per_box);
      } catch (e) {
        console.error(e);
      }
    },

    renderLinesAmounts() {
      this.lines.forEach((line, idx) => {
        const pcs = document.getElementById('m2-line-pcs-' + idx);
        const amt = document.getElementById('m2-line-amt-' + idx);
        if (pcs) pcs.textContent = Number(line.total_pieces || 0).toLocaleString('en-IN');
        if (amt) amt.textContent = fmtINR(line.amount || 0);
      });
    },

    recalcHeader() {
      const totalPcs = this.lines.reduce((s, l) => s + Number(l.total_pieces || 0), 0);
      const subtotal = this.lines.reduce((s, l) => s + Number(l.amount || 0), 0);
      const discount = Number(document.getElementById('po-discount')?.value || 0);
      const transport = Number(document.getElementById('po-transport')?.value || 0);
      const other = Number(document.getElementById('po-other')?.value || 0);
      const total = Math.max(0, subtotal - discount + transport + other);
      const el = document.getElementById('po-total-display');
      if (el) el.value = fmtINR(total);
      const ppp = this.lines[0]?.pieces_per_packet || 36;
      const ppb = this.lines[0]?.packets_per_box || 12;
      const pcsPerBox = ppp * ppb;
      const boxes = Math.floor(totalPcs / pcsPerBox);
      const rem = totalPcs % pcsPerBox;
      const pkts = Math.floor(totalPcs / ppp);
      const remPcs = totalPcs % ppp;
      const pktsInRem = Math.floor(rem / ppp);
      const pcsInRem = rem % ppp;
      document.getElementById('po-prev-pcs').textContent = totalPcs.toLocaleString('en-IN') + ' pcs';
      document.getElementById('po-prev-pkts').textContent = `${pkts} Pkts + ${remPcs} pcs`;
      document.getElementById('po-prev-boxes').textContent = `${boxes} Box, ${pktsInRem} Pkt, ${pcsInRem} pc`;
    },

    buildPayload(submit) {
      return {
        supplier_id: Number(document.getElementById('po-supplier').value),
        warehouse_id: Number(document.getElementById('po-warehouse').value),
        expected_delivery_date: document.getElementById('po-eta').value || null,
        payment_terms: document.getElementById('po-terms').value || null,
        discount_amount: Number(document.getElementById('po-discount').value || 0),
        transport_charges: Number(document.getElementById('po-transport').value || 0),
        other_charges: Number(document.getElementById('po-other').value || 0),
        idempotency_key: document.getElementById('po-idempotency').value,
        submit: !!submit,
        items: this.lines.map((l) => ({
          product_id: Number(l.product_id),
          quantity: Number(l.quantity),
          order_unit: l.order_unit,
          unit_rate: Number(l.unit_rate),
          pieces_per_packet: Number(l.pieces_per_packet || 36),
          packets_per_box: Number(l.packets_per_box || 12),
          client_total_pieces: Number(l.total_pieces),
        })),
      };
    },

    async saveDraft() {
      try {
        await Promise.all(this.lines.map((_, i) => this.previewLine(i)));
        const data = await this.api('/procurement/purchase-orders', {
          method: 'POST',
          body: JSON.stringify(this.buildPayload(false)),
        });
        toast('Draft Saved', `${data.data.po_number} saved. Inventory unchanged.`, 'ok');
        document.getElementById('po-idempotency').value = this.uuid();
        await this.boot();
      } catch (e) {
        toast('Save Failed', e.message, 'warn');
      }
    },

    async saveAndSubmit() {
      try {
        await Promise.all(this.lines.map((_, i) => this.previewLine(i)));
        const data = await this.api('/procurement/purchase-orders', {
          method: 'POST',
          body: JSON.stringify(this.buildPayload(true)),
        });
        toast('Submitted', `${data.data.po_number} pending approval. No stock impact.`, 'ok');
        document.getElementById('po-idempotency').value = this.uuid();
        await this.boot();
      } catch (e) {
        toast('Submit Failed', e.message, 'warn');
      }
    },

    renderOrders(orders) {
      const body = document.getElementById('m2-po-body');
      if (!body) return;
      if (!orders.length) {
        body.innerHTML = '<tr><td colspan="9" class="td-left" style="color:var(--text-muted);">No purchase orders yet.</td></tr>';
        return;
      }
      body.innerHTML = orders.map((po) => {
        // Match original Module 2 actions: Approve | Receive GRN → | Posted | —
        let btn = '—';
        if (po.status === 'pending_approval') {
          btn = this.permissions.approve
            ? `<button class="btn btn-xs btn-success" onclick="M2.approve(${po.id})">Approve</button>`
            : `<span style="color:var(--text-muted);font-size:11px;">Awaiting approval</span>`;
        } else if (po.status === 'approved' || po.status === 'sent_to_supplier' || po.status === 'confirmed' || po.status === 'partially_received') {
          btn = `<button class="btn btn-xs btn-dark" onclick="M2.openReceiveGrn(${po.id})">Receive GRN →</button>`;
        } else if (po.status === 'fully_received') {
          btn = `<span style="color:var(--text-muted);font-size:11px;">Posted</span>`;
        } else if (po.status === 'rejected') {
          btn = '—';
        } else if (po.status === 'draft' && this.permissions.create) {
          btn = `<button class="btn btn-xs btn-primary" onclick="M2.submit(${po.id})">Submit</button>`;
        }
        const productLabel = po.items_count > 1 ? `${po.flavour || 'Multi'} (+${po.items_count - 1})` : `${po.flavour || '—'} (${po.size || ''})`;
        return `<tr>
          <td class="td-left num"><strong>${po.po_number}</strong></td>
          <td class="td-left"><strong>${po.supplier || ''}</strong><div style="font-size:11px;color:var(--text-muted);">${po.warehouse || ''}</div></td>
          <td class="td-left"><strong>${productLabel}</strong></td>
          <td class="td-right"><strong>${Number(po.orderedPcs||0).toLocaleString('en-IN')}</strong></td>
          <td class="td-right">${po.pktsText || ''}</td>
          <td class="td-right">${po.boxesText || ''}</td>
          <td class="td-right"><strong>${fmtINR(po.amount)}</strong></td>
          <td class="td-center"><span class="badge ${po.badge}">${po.status_label}</span></td>
          <td class="td-center">${btn}</td>
        </tr>`;
      }).join('');
      if (window.lucide) lucide.createIcons();
    },

    renderSupplierPerf(rows) {
      const body = document.getElementById('m2-sup-body');
      if (!body) return;
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="3" class="td-left" style="color:var(--text-muted);">No suppliers.</td></tr>';
        return;
      }
      body.innerHTML = rows.map((s) => `<tr><td class="td-left"><strong>${s.name}</strong></td><td class="td-right"><span class="badge badge-emerald">${s.onTime}</span></td><td class="td-right"><strong>${fmtINR(s.payable)}</strong></td></tr>`).join('');
    },

    async afterMutation() {
      await this.boot();
      if (typeof refreshAll === 'function') {
        try { refreshAll(); } catch (e) { /* ignore */ }
      }
    },

    async approve(id) {
      try {
        const data = await this.api(`/procurement/purchase-orders/${id}/approve`, { method: 'POST', body: '{}' });
        toast('PO Approved', `${data.data.po_number} ready for GRN verification. Inventory unchanged.`, 'ok');
        await this.afterMutation();
      } catch (e) { toast('Approve Failed', e.message, 'warn'); }
    },
    async reject(id) {
      const reason = prompt('Rejection reason?');
      if (!reason) return;
      try {
        const data = await this.api(`/procurement/purchase-orders/${id}/reject`, { method: 'POST', body: JSON.stringify({ reason }) });
        toast('Rejected', data.data.po_number, 'warn');
        await this.afterMutation();
      } catch (e) { toast('Reject Failed', e.message, 'warn'); }
    },
    async submit(id) {
      try {
        const data = await this.api(`/procurement/purchase-orders/${id}/submit`, { method: 'POST', body: '{}' });
        toast('Submitted', data.data.po_number, 'ok');
        await this.afterMutation();
      } catch (e) { toast('Submit Failed', e.message, 'warn'); }
    },
    async send(id) {
      try {
        await this.api(`/procurement/purchase-orders/${id}/send`, { method: 'POST', body: '{}' });
        toast('Sent', 'Marked sent to supplier', 'ok');
        await this.boot();
      } catch (e) { toast('Failed', e.message, 'warn'); }
    },
    async confirm(id) {
      try {
        await this.api(`/procurement/purchase-orders/${id}/confirm`, { method: 'POST', body: '{}' });
        toast('Confirmed', 'Supplier confirmation recorded', 'ok');
        await this.boot();
      } catch (e) { toast('Failed', e.message, 'warn'); }
    },
    async cancel(id) {
      const reason = prompt('Cancellation reason?');
      if (!reason) return;
      try {
        await this.api(`/procurement/purchase-orders/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) });
        toast('Cancelled', 'PO cancelled', 'warn');
        await this.boot();
      } catch (e) { toast('Cancel Failed', e.message, 'warn'); }
    },

    toggleSupplierForm(show) {
      document.getElementById('m2-supplier-form-wrap').style.display = show ? 'block' : 'none';
    },

    async saveSupplier(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      body.opening_balance = Number(body.opening_balance || 0);
      try {
        await this.api('/procurement/suppliers', { method: 'POST', body: JSON.stringify(body) });
        toast('Supplier Saved', body.name, 'ok');
        e.target.reset();
        this.toggleSupplierForm(false);
        await this.boot();
      } catch (err) { toast('Supplier Error', err.message, 'warn'); }
    },

    async renderSupplierDir() {
      const body = document.getElementById('m2-supplier-dir');
      if (!body) return;
      try {
        const page = await this.api('/procurement/suppliers');
        const rows = page.data || [];
        body.innerHTML = rows.length ? rows.map((s) => `<tr>
          <td class="td-left num">${s.code || ''}</td>
          <td class="td-left"><strong>${s.name}</strong></td>
          <td class="td-left">${s.contact_person || s.mobile || '—'}</td>
          <td class="td-right">${fmtINR(s.opening_balance || 0)}</td>
          <td class="td-center"><span class="badge ${s.is_active ? 'badge-emerald' : 'badge-rose'}">${s.is_active ? 'Active' : 'Inactive'}</span></td>
        </tr>`).join('') : '<tr><td colspan="5" class="td-left" style="color:var(--text-muted);">No suppliers.</td></tr>';
      } catch (e) {
        body.innerHTML = `<tr><td colspan="5" class="td-left" style="color:var(--rose-600);">${e.message}</td></tr>`;
      }
    },

    async saveFlavor(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        await this.api('/master/flavors', { method: 'POST', body: JSON.stringify(Object.fromEntries(fd.entries())) });
        toast('Flavor Saved', 'Created', 'ok');
        e.target.reset();
        await this.boot();
      } catch (err) { toast('Flavor Error', err.message, 'warn'); }
    },

    async saveWarehouse(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        await this.api('/master/warehouses', { method: 'POST', body: JSON.stringify(Object.fromEntries(fd.entries())) });
        toast('Warehouse Saved', 'Created', 'ok');
        e.target.reset();
        await this.boot();
      } catch (err) { toast('Warehouse Error', err.message, 'warn'); }
    },

    resetSizeForm() {
      const form = document.getElementById('m2-size-form');
      if (form) form.reset();
      const id = document.getElementById('m2-size-id');
      if (id) id.value = '';
      const submit = document.getElementById('m2-size-submit');
      if (submit) submit.textContent = 'Save Size';
      const cancel = document.getElementById('m2-size-cancel');
      if (cancel) cancel.style.display = 'none';
    },

    editSize(id) {
      const size = (this.sizes || []).find((s) => Number(s.id) === Number(id));
      if (!size) return;
      document.getElementById('m2-size-id').value = size.id;
      document.getElementById('m2-size-code').value = size.code || '';
      document.getElementById('m2-size-name').value = size.name || '';
      document.getElementById('m2-size-volume').value = size.volume_ml ?? '';
      document.getElementById('m2-size-submit').textContent = 'Update Size';
      document.getElementById('m2-size-cancel').style.display = '';
      document.getElementById('m2-size-form')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    },

    async saveSize(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      const id = body.id ? Number(body.id) : null;
      delete body.id;
      if (body.volume_ml === '' || body.volume_ml === null || body.volume_ml === undefined) {
        body.volume_ml = null;
      } else {
        body.volume_ml = Number(body.volume_ml);
      }
      try {
        if (id) {
          await this.api('/master/sizes/' + id, { method: 'PUT', body: JSON.stringify(body) });
          toast('Size Updated', body.code, 'ok');
        } else {
          await this.api('/master/sizes', { method: 'POST', body: JSON.stringify(body) });
          toast('Size Saved', body.code, 'ok');
        }
        this.resetSizeForm();
        await this.boot();
      } catch (err) { toast('Size Error', err.message, 'warn'); }
    },

    async toggleSizeActive(id, makeActive) {
      const size = (this.sizes || []).find((s) => Number(s.id) === Number(id));
      if (!size) return;
      try {
        await this.api('/master/sizes/' + id, {
          method: 'PUT',
          body: JSON.stringify({
            code: size.code,
            name: size.name,
            volume_ml: size.volume_ml,
            label: size.label,
            mrp_default: size.mrp_default,
            is_active: !!makeActive,
          }),
        });
        toast(makeActive ? 'Size Activated' : 'Size Deactivated', size.code, 'ok');
        await this.boot();
      } catch (err) { toast('Size Error', err.message, 'warn'); }
    },

    renderSizeDir() {
      const body = document.getElementById('m2-size-dir');
      if (!body) return;
      const rows = this.sizes || [];
      body.innerHTML = rows.length ? rows.map((s) => `<tr>
        <td class="td-left num"><strong>${s.code || ''}</strong></td>
        <td class="td-left">${s.name || ''}</td>
        <td class="td-right num">${s.volume_ml != null ? s.volume_ml + ' ML' : '—'}</td>
        <td class="td-center"><span class="badge ${s.is_active ? 'badge-emerald' : 'badge-rose'}">${s.is_active ? 'Active' : 'Inactive'}</span></td>
        <td class="td-center" style="white-space:nowrap;">
          <button type="button" class="btn btn-outline" style="padding:4px 8px;font-size:12px;" onclick="M2.editSize(${s.id})">Edit</button>
          <button type="button" class="btn btn-outline" style="padding:4px 8px;font-size:12px;" onclick="M2.toggleSizeActive(${s.id}, ${s.is_active ? 'false' : 'true'})">${s.is_active ? 'Deactivate' : 'Activate'}</button>
        </td>
      </tr>`).join('') : '<tr><td colspan="5" class="td-left" style="color:var(--text-muted);">No sizes in the database yet. Create a size to populate product dropdowns.</td></tr>';
    },

    resetCategoryForm() {
      const form = document.getElementById('m2-category-form');
      if (form) form.reset();
      const id = document.getElementById('m2-category-id');
      if (id) id.value = '';
      const submit = document.getElementById('m2-category-submit');
      if (submit) submit.textContent = 'Save Category';
      const cancel = document.getElementById('m2-category-cancel');
      if (cancel) cancel.style.display = 'none';
    },

    editCategory(id) {
      const cat = (this.categories || []).find((c) => Number(c.id) === Number(id));
      if (!cat) return;
      document.getElementById('m2-category-id').value = cat.id;
      document.getElementById('m2-category-code').value = cat.code || '';
      document.getElementById('m2-category-name').value = cat.name || '';
      document.getElementById('m2-category-submit').textContent = 'Update Category';
      document.getElementById('m2-category-cancel').style.display = '';
      document.getElementById('m2-category-form')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    },

    async saveCategory(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      const id = body.id ? Number(body.id) : null;
      delete body.id;
      try {
        if (id) {
          await this.api('/master/categories/' + id, { method: 'PUT', body: JSON.stringify(body) });
          toast('Category Updated', body.code, 'ok');
        } else {
          await this.api('/master/categories', { method: 'POST', body: JSON.stringify(body) });
          toast('Category Saved', body.code, 'ok');
        }
        this.resetCategoryForm();
        await this.boot();
      } catch (err) { toast('Category Error', err.message, 'warn'); }
    },

    async toggleCategoryActive(id, makeActive) {
      const cat = (this.categories || []).find((c) => Number(c.id) === Number(id));
      if (!cat) return;
      try {
        await this.api('/master/categories/' + id, {
          method: 'PUT',
          body: JSON.stringify({
            code: cat.code,
            name: cat.name,
            description: cat.description,
            is_active: !!makeActive,
          }),
        });
        toast(makeActive ? 'Category Activated' : 'Category Deactivated', cat.code, 'ok');
        await this.boot();
      } catch (err) { toast('Category Error', err.message, 'warn'); }
    },

    renderCategoryDir() {
      const body = document.getElementById('m2-category-dir');
      if (!body) return;
      const rows = this.categories || [];
      body.innerHTML = rows.length ? rows.map((c) => `<tr>
        <td class="td-left num"><strong>${c.code || ''}</strong></td>
        <td class="td-left">${c.name || ''}</td>
        <td class="td-center"><span class="badge ${c.is_active ? 'badge-emerald' : 'badge-rose'}">${c.is_active ? 'Active' : 'Inactive'}</span></td>
        <td class="td-center" style="white-space:nowrap;">
          <button type="button" class="btn btn-outline" style="padding:4px 8px;font-size:12px;" onclick="M2.editCategory(${c.id})">Edit</button>
          <button type="button" class="btn btn-outline" style="padding:4px 8px;font-size:12px;" onclick="M2.toggleCategoryActive(${c.id}, ${c.is_active ? 'false' : 'true'})">${c.is_active ? 'Deactivate' : 'Activate'}</button>
        </td>
      </tr>`).join('') : '<tr><td colspan="4" class="td-left" style="color:var(--text-muted);">No categories in the database yet. Create a category to populate product dropdowns.</td></tr>';
    },

    async saveProduct(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      ['selling_price','mrp','purchase_rate','cost_per_piece'].forEach((k) => body[k] = Number(body[k]));
      ['pieces_per_packet','packets_per_box','reorder_level','flavor_id','size_id'].forEach((k) => body[k] = Number(body[k]));
      if (!body.category_id) delete body.category_id; else body.category_id = Number(body.category_id);
      try {
        await this.api('/master/products', { method: 'POST', body: JSON.stringify(body) });
        toast('Product Saved', body.sku, 'ok');
        e.target.reset();
        await this.boot();
      } catch (err) { toast('Product Error', err.message, 'warn'); }
    },

    renderProductDir() {
      const body = document.getElementById('m2-product-dir');
      if (!body) return;
      body.innerHTML = this.products.length ? this.products.map((p) => `<tr>
        <td class="td-left num"><strong>${p.sku}</strong></td>
        <td class="td-left">${p.name}</td>
        <td class="td-right">${fmtINR(p.mrp)}</td>
        <td class="td-right num">${p.pieces_per_packet}×${p.packets_per_box}=${p.pieces_per_packet * p.packets_per_box}</td>
        <td class="td-center"><span class="badge ${p.is_active ? 'badge-emerald' : 'badge-rose'}">${p.is_active ? 'Active' : 'Inactive'}</span></td>
      </tr>`).join('') : '<tr><td colspan="5" class="td-left" style="color:var(--text-muted);">No products in the database yet. Create a product to populate this directory.</td></tr>';
    },

    syncMapRates() {
      const rate = Number(document.getElementById('m2-map-rate').value || 0);
      const ppp = Number(document.getElementById('m2-map-ppp').value || 1);
      const ppb = Number(document.getElementById('m2-map-ppb').value || 1);
      document.getElementById('m2-map-rate-pkt').value = (rate * ppp).toFixed(4);
      document.getElementById('m2-map-rate-box').value = (rate * ppp * ppb).toFixed(4);
    },

    async saveMapping(e) {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      ['supplier_id','product_id','pieces_per_packet','packets_per_box','min_order_qty','lead_time_days'].forEach((k) => body[k] = Number(body[k] || 0));
      ['rate_per_piece','rate_per_packet','rate_per_box'].forEach((k) => body[k] = Number(body[k]));
      try {
        await this.api('/procurement/supplier-products', { method: 'POST', body: JSON.stringify(body) });
        toast('Mapping Saved', 'Supplier product rate stored', 'ok');
        e.target.reset();
        this.syncMapRates();
        await this.refreshMappings();
      } catch (err) { toast('Mapping Error', err.message, 'warn'); }
    },

    async refreshMappings() {
      try {
        const data = await this.api('/procurement/supplier-products');
        const rows = data.data || [];
        const body = document.getElementById('m2-map-dir');
        if (!body) return;
        body.innerHTML = rows.length ? rows.map((m) => `<tr>
          <td class="td-left">${m.supplier?.name || ''}</td>
          <td class="td-left">${m.product?.name || ''}</td>
          <td class="td-right num">${m.rate_per_piece}</td>
          <td class="td-right num">${m.pieces_per_packet}/${m.packets_per_box}</td>
          <td class="td-center"><span class="badge ${m.is_active ? 'badge-emerald' : 'badge-rose'}">${m.is_active ? 'Active' : 'Inactive'}</span></td>
        </tr>`).join('') : '<tr><td colspan="5" class="td-left" style="color:var(--text-muted);">No mappings.</td></tr>';
      } catch (e) { console.error(e); }
    },
  };

  window.M2 = M2;

  // Override prototype Module-2 handlers — real Laravel backend.
  window.renderModule2 = function () {
    if (M2.payload) {
      M2.renderOrders(M2.payload.purchase_orders || []);
      M2.renderSupplierPerf(M2.payload.suppliers || []);
      M2.renderClaims(M2.payload.claims || []);
    }
  };

  window.syncPOSizeOptions = function () {
    const flav = document.getElementById('po-flavour')?.value;
    const sizeSel = document.getElementById('po-size');
    if (!sizeSel) return;
    if (flav === 'FAMILY PACK (11 PCS)') {
      const fam = Array.from(sizeSel.options).find((o) => o.value.includes('70'));
      if (fam) sizeSel.value = fam.value;
      const rate = document.getElementById('po-rate');
      if (rate) rate.value = 85.0;
    } else if (sizeSel.value === '70 ML' || sizeSel.value.includes('70')) {
      const forty = Array.from(sizeSel.options).find((o) => o.value.includes('40'));
      if (forty) sizeSel.value = forty.value;
      const rate = document.getElementById('po-rate');
      if (rate) rate.value = 5.5;
    }
    const product = M2.findProductByFlavourSize(flav, sizeSel.value);
    if (product && document.getElementById('po-rate')) {
      document.getElementById('po-rate').value = Number(product.purchase_rate);
    }
    updatePOPreview();
  };

  window.getPOPieces = function () {
    const pack = M2.packagingForSelection();
    const unit = document.getElementById('po-unit')?.value || 'pcs';
    const qty = Math.max(1, Number(document.getElementById('po-qty')?.value) || 0);
    const ppp = pack.pieces_per_packet;
    const ppb = pack.packets_per_box;
    return unit === 'packets' ? qty * ppp : unit === 'boxes' ? qty * ppp * ppb : Math.floor(qty);
  };

  window.updatePOPreview = async function () {
    const pcsEl = document.getElementById('po-prev-pcs');
    if (!pcsEl) return;
    try {
      const pack = M2.packagingForSelection();
      const unit = document.getElementById('po-unit')?.value || 'pcs';
      const qty = Math.max(1, Number(document.getElementById('po-qty')?.value) || 0);
      const rate = Number(document.getElementById('po-rate')?.value) || 0;
      const res = await M2.api('/procurement/preview-conversion', {
        method: 'POST',
        body: JSON.stringify({
          quantity: qty,
          unit,
          pieces_per_packet: pack.pieces_per_packet,
          packets_per_box: pack.packets_per_box,
          unit_rate: rate,
        }),
      });
      const b = res.breakdown || {};
      document.getElementById('po-prev-pcs').textContent = `${Number(res.total_pieces || 0).toLocaleString('en-IN')} pcs`;
      document.getElementById('po-prev-pkts').textContent = b.pkts_text || '';
      document.getElementById('po-prev-boxes').textContent = b.boxes_text || '';
      document.getElementById('po-total-display').value = fmtINR(res.line_amount || 0);
    } catch (e) {
      // Fallback local conversion if API unavailable
      const pcs = getPOPieces();
      const rate = Number(document.getElementById('po-rate')?.value) || 0;
      const pack = M2.packagingForSelection();
      const ppp = pack.pieces_per_packet;
      const box = ppp * pack.packets_per_box;
      const boxes = Math.floor(pcs / box);
      const rem = pcs % box;
      const pkts = Math.floor(pcs / ppp);
      const remPcs = pcs % ppp;
      document.getElementById('po-prev-pcs').textContent = `${pcs.toLocaleString('en-IN')} pcs`;
      document.getElementById('po-prev-pkts').textContent = `${pkts} Pkts + ${remPcs} pcs`;
      document.getElementById('po-prev-boxes').textContent = `${boxes} Box, ${Math.floor(rem / ppp)} Pkt, ${rem % ppp} pc`;
      document.getElementById('po-total-display').value = fmtINR(pcs * rate);
    }
  };

  window.handleCreatePO = function (e) {
    e.preventDefault();
    M2.submitClassicForm();
  };

  window.approvePO = function (id) {
    if (!M2.permissions?.approve) {
      toast('RBAC Denied', 'Your account cannot approve purchase orders.', 'warn');
      return;
    }
    const row = (M2.payload?.purchase_orders || []).find((p) => p.po_number === id || String(p.id) === String(id));
    if (!row) {
      toast('PO Not Found', 'Refresh Module 2 data, then retry approval.', 'warn');
      return;
    }
    M2.approve(row.id);
  };

  window.rejectPO = function (id) {
    if (!M2.permissions?.approve) {
      toast('RBAC Denied', 'Your account cannot reject purchase orders.', 'warn');
      return;
    }
    const row = (M2.payload?.purchase_orders || []).find((p) => p.po_number === id || String(p.id) === String(id));
    if (!row) {
      toast('PO Not Found', 'Refresh Module 2 data, then retry rejection.', 'warn');
      return;
    }
    M2.reject(row.id);
  };

  // Do not simulate Accounts double-entry from Module 2.
  window.handleSupplierPayment = function (e) {
    e.preventDefault();
    toast(
      'Accounts Module Required',
      'Supplier invoice payment posting is deferred until Accounts is implemented. No fake ledger entry was created.',
      'warn'
    );
    closeModal('supplier-pay-modal');
  };

  const __prevOnload = window.onload;
  window.onload = async function () {
    if (typeof __prevOnload === 'function') {
      __prevOnload();
    }
    await M2.boot();
    if (typeof refreshAll === 'function') {
      try { refreshAll(); } catch (e) { /* ignore */ }
    }
  };
})();
