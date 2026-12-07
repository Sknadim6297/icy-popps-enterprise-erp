/* Phase 6 — Cart & Field Sales (Laravel-backed) */
(function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  const M6 = {
    payload: null,
    permissions: {},
    activeCartId: null,
    sticky: {},
    busy: {},
    historyPage: 1,
    currentShiftDetail: null,
    localCollection: { cashBrought: null, bankCredited: null },

    async api(url, options = {}) {
      const res = await fetch(url, {
        headers: {
          Accept: 'application/json',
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

    uuid(prefix) {
      return `${prefix || 'c6'}-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    },

    fmtINR(n) {
      if (n === null || n === undefined || Number.isNaN(Number(n))) return '—';
      return '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },

    setBusy(key, btnId, busy, idleLabel) {
      this.busy[key] = !!busy;
      const btn = document.getElementById(btnId);
      if (!btn) return;
      btn.disabled = !!busy;
      if (busy) btn.textContent = 'Processing…';
      else if (idleLabel) btn.innerHTML = idleLabel;
    },

    async boot(preferredCartId) {
      try {
        const historyBody = document.getElementById('m6-history-tbody');
        const historyPagination = document.getElementById('m6-history-pagination');
        if (historyBody) historyBody.innerHTML = '<tr><td class="td-left" colspan="13">Loading settlement history…</td></tr>';
        if (historyPagination) historyPagination.innerHTML = '';
        const q = preferredCartId ? `?cart_id=${preferredCartId}` : (this.activeCartId ? `?cart_id=${this.activeCartId}` : '');
        this.payload = await this.api('/inventory/cart-payload' + q);
        this.permissions = this.payload.permissions || {};
        if (this.payload.active_cart?.id) this.activeCartId = this.payload.active_cart.id;
        this.localCollection = { cashBrought: null, bankCredited: null };
        this.syncHeader();
        this.render();
      } catch (e) {
        console.error(e);
        const historyBody = document.getElementById('m6-history-tbody');
        if (historyBody) historyBody.innerHTML = '<tr><td class="td-left" colspan="13"><div class="m6-empty-state"><strong>Settlement history could not be loaded.</strong><span>Refresh to try again.</span></div></td></tr>';
        if (typeof toast === 'function') toast('Module 6 Load Error', e.message, 'warn');
      }
      if (window.lucide) lucide.createIcons();
    },

    syncHeader() {
      const h = this.payload?.header || {};
      const badge = document.getElementById('sb-carts');
      if (badge) {
        const n = Number(h.cart_count ?? (this.payload?.carts || []).length);
        badge.textContent = `${n} VID${n === 1 ? '' : 's'}`;
      }
      // Always sync Liquid/Frozen chips (including zeros).
      if (typeof window.syncInventoryHeaderKpis === 'function') {
        window.syncInventoryHeaderKpis({
          liquid_pcs: Number(h.liquid_pcs ?? 0),
          frozen_pcs: Number(h.frozen_pcs ?? 0),
          running_batches: Number(h.running_batches ?? 0),
          frozen_boxes: Number(h.frozen_boxes ?? 0),
        });
      }
    },

    activeCart() {
      const carts = this.payload?.carts || [];
      return carts.find((c) => c.id === this.activeCartId) || this.payload?.active_cart || carts[0] || null;
    },

    collectionPreview() {
      const shift = this.payload?.open_shift;
      const k = this.payload?.kpis || {};
      const opening = Number(shift?.opening_cash ?? k.opening_cash ?? 0);
      const cashSales = Number(shift?.cash_sale_amount ?? k.cash_sale_amount ?? 0);
      const upiSales = Number(shift?.upi_sale_amount ?? k.upi_sale_amount ?? 0);
      const cashBrought = this.localCollection.cashBrought;
      const bank = this.localCollection.bankCredited;
      const ready = cashBrought !== null && bank !== null && cashBrought !== '' && bank !== '';
      if (!ready) {
        return {
          status: shift ? 'pending' : 'none',
          opening,
          cashSales,
          upiSales,
          cashBrought: null,
          bank: null,
          actualCash: null,
          cashVar: null,
          upiVar: null,
          totalVar: null,
        };
      }
      const actualCash = Number(cashBrought) - opening;
      const cashVar = actualCash - cashSales;
      const upiVar = Number(bank) - upiSales;
      return {
        status: 'preview',
        opening,
        cashSales,
        upiSales,
        cashBrought: Number(cashBrought),
        bank: Number(bank),
        actualCash,
        cashVar,
        upiVar,
        totalVar: cashVar + upiVar,
      };
    },

    renderVarianceUi(preview) {
      const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
      const defKpi = document.getElementById('m6-kpi-deficit');
      const defBadge = document.getElementById('m6-kpi-defbadge');
      const defInp = document.getElementById('m6-deficit-disp');
      const cashDisp = document.getElementById('m6-actual-cash-disp');
      const coll = document.getElementById('m6-kpi-coll');
      const split = document.getElementById('m6-kpi-split');
      const broughtFoot = document.getElementById('m6-kpi-brought');

      if (preview.status === 'none') {
        set('m6-kpi-coll', '—');
        if (split) split.textContent = 'No active shift';
        if (broughtFoot) broughtFoot.textContent = 'Cash Brought: —';
        if (cashDisp) cashDisp.value = '—';
        if (defKpi) defKpi.textContent = '—';
        if (defBadge) { defBadge.textContent = 'No Shift'; defBadge.className = 'badge badge-slate'; }
        if (defInp) defInp.value = 'No active shift';
        return;
      }

      if (preview.status === 'pending') {
        set('m6-kpi-coll', 'Pending');
        if (split) split.textContent = `Cash sales ${this.fmtINR(preview.cashSales)} · UPI sales ${this.fmtINR(preview.upiSales)} (uncollected)`;
        if (broughtFoot) broughtFoot.textContent = 'Cash Brought: Pending entry';
        if (cashDisp) cashDisp.value = 'Pending Settlement';
        if (defKpi) defKpi.textContent = '—';
        if (defBadge) { defBadge.textContent = 'Pending Settlement'; defBadge.className = 'badge badge-slate'; }
        if (defInp) defInp.value = 'Pending Settlement — enter cash brought & UPI to preview';
        return;
      }

      if (coll) coll.textContent = this.fmtINR((preview.actualCash || 0) + (preview.bank || 0));
      if (split) split.textContent = `Cash ${this.fmtINR(preview.actualCash)} + UPI ${this.fmtINR(preview.bank)}`;
      if (broughtFoot) broughtFoot.textContent = `Cash Brought: ${this.fmtINR(preview.cashBrought)}`;
      if (cashDisp) cashDisp.value = this.fmtINR(preview.actualCash);

      const total = Number(preview.totalVar || 0);
      if (defKpi && defBadge && defInp) {
        const label = preview.status === 'settled' ? 'Settled' : 'Settlement Preview';
        if (total === 0) {
          defKpi.textContent = this.fmtINR(0);
          defKpi.style.color = 'var(--emerald-600)';
          defBadge.textContent = label + ' · Balanced';
          defBadge.className = 'badge badge-emerald';
          defInp.value = `${this.fmtINR(0)} (Cash ${this.fmtINR(preview.cashVar)} · UPI ${this.fmtINR(preview.upiVar)})`;
        } else if (total > 0) {
          defKpi.textContent = '+' + this.fmtINR(total);
          defKpi.style.color = 'var(--amber-600)';
          defBadge.textContent = label + ' · Excess';
          defBadge.className = 'badge badge-amber';
          defInp.value = `Cash ${this.fmtINR(preview.cashVar)} · UPI ${this.fmtINR(preview.upiVar)}`;
        } else {
          defKpi.textContent = '-' + this.fmtINR(Math.abs(total));
          defKpi.style.color = 'var(--rose-600)';
          defBadge.textContent = label + ' · Shortage';
          defBadge.className = 'badge badge-rose';
          defInp.value = `Cash ${this.fmtINR(preview.cashVar)} · UPI ${this.fmtINR(preview.upiVar)} (not auto payroll)`;
        }
      }
    },

    render() {
      if (!this.payload) return;
      const carts = this.payload.carts || [];
      const sel = document.getElementById('m6-vid-select');
      if (sel) {
        if (!carts.length) {
          sel.innerHTML = '<option value="">No cart vehicles registered</option>';
        } else {
          sel.innerHTML = carts.map((c) => {
            const selected = String(c.id) === String(this.activeCartId || this.payload.active_cart?.id) ? 'selected' : '';
            return `<option value="${c.id}" ${selected}>${c.vid} — ${c.operator_name || c.name}${c.open_shift ? ' (Open shift)' : ''}</option>`;
          }).join('');
          if (!this.activeCartId && carts[0]) this.activeCartId = carts[0].id;
        }
      }
      const historyCart = document.getElementById('m6-hist-cart');
      if (historyCart) {
        const selectedVid = historyCart.value;
        historyCart.innerHTML = '<option value="">All carts</option>' + carts.map((c) =>
          `<option value="${this.escapeHtml(c.vid)}">${this.escapeHtml(c.vid)} — ${this.escapeHtml(c.name || c.operator_name || '')}</option>`
        ).join('');
        historyCart.value = carts.some((c) => c.vid === selectedVid) ? selectedVid : '';
      }

      const wh = document.getElementById('cart-warehouse');
      if (wh && this.payload.warehouses) {
        wh.innerHTML = (this.payload.warehouses || []).map((w) => `<option value="${w.id}">${w.name}</option>`).join('')
          || '<option value="">No warehouse</option>';
      }

      const k = this.payload.kpis || {};
      const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
      set('m6-kpi-units', k.units_text || '0 → 0');
      set('m6-kpi-ret', k.return_text || 'Unsold Returned: 0 pcs');
      set('m6-kpi-sale', this.fmtINR(k.sale_amount || 0));
      set('m6-kpi-dispval', `Cost Value: ${this.fmtINR(k.dispatch_value || 0)} · ${k.available_text || ''}`);
      set('m6-kpi-open', this.fmtINR(k.opening_cash || 0));

      const avail = document.getElementById('m6-available-disp');
      if (avail) avail.value = `${Number(k.cart_live_pcs || 0)} pcs`;
      const valDisp = document.getElementById('m6-valuation-disp');
      if (valDisp) valDisp.value = this.fmtINR(k.cart_valuation || 0);
      const cashSales = document.getElementById('m6-cash-sales-disp');
      if (cashSales) cashSales.value = this.fmtINR(k.cash_sale_amount || 0);
      const upiSales = document.getElementById('m6-upi-sales-disp');
      if (upiSales) upiSales.value = this.fmtINR(k.upi_sale_amount || 0);

      const shift = this.payload.open_shift;
      if (shift) {
        const emp = document.getElementById('m6-emp');
        if (emp) emp.value = shift.operator_name || '';
        const sh = document.getElementById('m6-shift');
        if (sh) sh.value = shift.shift_type || 'MORNING';
        const zone = document.getElementById('m6-zone');
        if (zone) zone.value = shift.route_zone || '';
        const date = document.getElementById('m6-date');
        if (date) date.value = shift.shift_date || '';
        const time = document.getElementById('m6-time');
        if (time) time.value = shift.dispatch_time || '';
        const oc = document.getElementById('m6-open-cash');
        if (oc) oc.value = Number(shift.opening_cash || 0);
      }

      let preview;
      if (shift?.status === 'settled' || k.collection_status === 'settled') {
        preview = {
          status: 'settled',
          cashSales: Number(k.cash_sale_amount || 0),
          upiSales: Number(k.upi_sale_amount || 0),
          cashBrought: k.cash_brought,
          bank: k.bank_credited,
          actualCash: k.actual_cash,
          cashVar: k.cash_variance,
          upiVar: k.upi_variance,
          totalVar: k.total_variance,
        };
      } else {
        preview = this.collectionPreview();
      }
      this.renderVarianceUi(preview);

      const statusBadge = document.getElementById('m6-status-badge');
      const settleBtn = document.getElementById('m6-settle-btn');
      if (statusBadge) {
        if (shift) {
          statusBadge.textContent = 'Active Shift';
          statusBadge.className = 'badge badge-amber';
        } else {
          statusBadge.textContent = 'No Active Shift';
          statusBadge.className = 'badge badge-slate';
        }
      }
      if (settleBtn) settleBtn.disabled = !shift;

      const rows = this.payload.sku_rows || [];
      const body = document.getElementById('m6-sku-tbody');
      if (body) {
        if (!rows.length) {
          body.innerHTML = `<tr><td class="td-left" colspan="12" style="padding:18px;color:var(--slate-500);">No cart stock yet. Register a cart and allocate frozen stock from DEEP FREEZE zones.</td></tr>`;
        } else {
          let totOut = 0, totRet = 0, totMelt = 0, totMiss = 0, totSold = 0, totAvail = 0, totVal = 0, totSale = 0;
          const html = rows.map((r) => {
            totOut += Number(r.stock_out || 0);
            totRet += Number(r.returned || 0);
            totMelt += Number(r.melt || 0) + Number(r.damage || 0);
            totMiss += Number(r.missing || 0);
            totSold += Number(r.sold || 0);
            totAvail += Number(r.available || 0);
            totVal += Number(r.valuation || 0);
            totSale += Number(r.sale_amount || 0);
            const batchBits = (r.batches || []).map((b) => `${b.batch || '—'} exp ${b.expiry || '—'}`).join('; ');
            const zBadge = r.zone === 'DEEP FREEZE 1' ? 'badge-sky' : r.zone === 'DEEP FREEZE 2' ? 'badge-indigo' : 'badge-emerald';
            return `<tr>
              <td class="td-left"><span class="badge ${zBadge}">${r.zone || '—'}</span></td>
              <td class="td-left"><strong>${r.flavour || ''}</strong><div style="font-size:11px;color:var(--slate-500);">${batchBits || '—'}</div></td>
              <td class="td-center num">${r.size || ''}</td>
              <td class="td-right">₹${Number(r.selling_price || 0).toFixed(2)}</td>
              <td class="td-right">${Number(r.stock_out || 0)}</td>
              <td class="td-right">${Number(r.returned || 0)}</td>
              <td class="td-right">${Number(r.melt || 0) + Number(r.damage || 0)}</td>
              <td class="td-right">${Number(r.missing || 0)}</td>
              <td class="td-right"><strong>${Number(r.sold || 0)}</strong></td>
              <td class="td-right"><strong>${Number(r.available || 0)}</strong></td>
              <td class="td-right">${this.fmtINR(r.valuation || 0)}</td>
              <td class="td-right" style="color:var(--emerald-600);"><strong>${this.fmtINR(r.sale_amount || 0)}</strong></td>
            </tr>`;
          }).join('');
          body.innerHTML = html + `<tr style="background:#0f172a;color:#ffffff;font-weight:800;">
            <td class="td-left" colspan="4">SHIFT TOTAL</td>
            <td class="td-right">${totOut}</td>
            <td class="td-right">${totRet}</td>
            <td class="td-right">${totMelt}</td>
            <td class="td-right">${totMiss}</td>
            <td class="td-right" style="color:#38bdf8;">${totSold}</td>
            <td class="td-right">${totAvail}</td>
            <td class="td-right">${this.fmtINR(totVal)}</td>
            <td class="td-right" style="color:#34d399;">${this.fmtINR(totSale)}</td>
          </tr>`;
        }
      }

      this.renderShiftHistory();
    },

    escapeHtml(value) {
      return String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
      }[char]));
    },

    varianceClass(value) {
      const amount = Number(value);
      return !Number.isFinite(amount) || Math.abs(amount) < 0.005
        ? 'm6-variance-neutral'
        : amount < 0 ? 'm6-variance-negative' : 'm6-variance-positive';
    },

    varianceText(value) {
      const amount = Number(value);
      if (!Number.isFinite(amount)) return '—';
      if (Math.abs(amount) < 0.005) return this.fmtINR(0);
      return `${amount < 0 ? '−' : '+'}${this.fmtINR(Math.abs(amount))}`;
    },

    renderShiftHistory() {
      const body = document.getElementById('m6-history-tbody');
      if (!body) return;
      const from = document.getElementById('m6-hist-from')?.value || '';
      const to = document.getElementById('m6-hist-to')?.value || '';
      const vid = document.getElementById('m6-hist-cart')?.value || '';
      let rows = this.payload?.shift_history || [];
      if (from) rows = rows.filter((r) => (r.shift_date || '') >= from);
      if (to) rows = rows.filter((r) => (r.shift_date || '') <= to);
      if (vid) rows = rows.filter((r) => r.vid === vid);
      this.historyPage = Math.min(this.historyPage, Math.max(1, Math.ceil(rows.length / 10)));
      const pages = Math.max(1, Math.ceil(rows.length / 10));
      const pageRows = rows.slice((this.historyPage - 1) * 10, this.historyPage * 10);
      if (!pageRows.length) {
        body.innerHTML = `<tr><td class="td-left" colspan="13"><div class="m6-empty-state"><strong>No settlement records found.</strong><span>Adjust the date range or cart filter.</span></div></td></tr>`;
        this.renderHistoryPagination(0, 0);
        return;
      }
      body.innerHTML = pageRows.map((r) => `<tr>
        <td class="td-left"><strong>${this.escapeHtml(r.shift_number)}</strong></td>
        <td class="td-left">${this.escapeHtml(r.shift_date || '—')}</td>
        <td class="td-left">${this.escapeHtml(r.vid || '—')}</td>
        <td class="td-left">${this.escapeHtml(r.operator_name || '—')}</td>
        <td class="td-center">${this.escapeHtml(this.operationLabel(r.shift_type || ''))}</td>
        <td class="td-right">${r.sold_pcs ?? 0}</td>
        <td class="td-right">${this.fmtINR(r.sale_amount)}</td>
        <td class="td-right ${this.varianceClass(r.cash_variance)}">${this.varianceText(r.cash_variance)}</td>
        <td class="td-right ${this.varianceClass(r.upi_variance)}">${this.varianceText(r.upi_variance)}</td>
        <td class="td-right ${this.varianceClass(r.total_variance)}">${this.varianceText(r.total_variance)}</td>
        <td class="td-right">${r.closing_stock_pcs ?? 0}</td>
        <td class="td-center"><span class="badge ${this.statusClass(r)}">${this.escapeHtml(this.statusLabel(r))}</span></td>
        <td class="td-center"><button type="button" class="btn btn-xs btn-outline m6-view-detail" aria-label="View settlement details for ${this.escapeHtml(r.shift_number)}" onclick="viewCartShiftDetail(${Number(r.id)})"><i data-lucide="eye"></i> View details</button></td>
      </tr>`).join('');
      this.renderHistoryPagination(rows.length, pages);
      if (window.lucide) lucide.createIcons();
    },

    renderHistoryPagination(total, pages) {
      const pagination = document.getElementById('m6-history-pagination');
      if (!pagination) return;
      const start = total ? (this.historyPage - 1) * 10 + 1 : 0;
      const end = Math.min(this.historyPage * 10, total);
      pagination.innerHTML = `<span>Showing ${start}–${end} of ${total} settlements</span>
        <div><button type="button" class="btn btn-xs btn-outline" onclick="setShiftHistoryPage(${this.historyPage - 1})" ${this.historyPage <= 1 ? 'disabled' : ''} aria-label="Previous history page"><i data-lucide="chevron-left"></i></button>
        <span>Page ${this.historyPage} of ${pages}</span>
        <button type="button" class="btn btn-xs btn-outline" onclick="setShiftHistoryPage(${this.historyPage + 1})" ${this.historyPage >= pages ? 'disabled' : ''} aria-label="Next history page"><i data-lucide="chevron-right"></i></button></div>`;
      if (window.lucide) lucide.createIcons();
    },

    operationLabel(value) {
      const labels = {
        MORNING: 'Morning', EVENING: 'Evening', ALLOCATE: 'Stock allocation',
        RETURN: 'Return to warehouse', MELT: 'Melt loss', DAMAGE: 'Damaged stock',
        MISSING: 'Missing stock', TRANSFER: 'Cart transfer', CASH: 'Cash', UPI: 'UPI', OTHER: 'Other',
      };
      return labels[value] || String(value || '').toLowerCase().replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
    },

    statusLabel(shift) {
      const cash = Number(shift.cash_variance || 0);
      const upi = Number(shift.upi_variance || 0);
      if (Math.abs(cash) < 0.005 && Math.abs(upi) < 0.005) return 'Settled · Balanced';
      if (Math.abs(cash + upi) < 0.005) return 'Settled · Offsetting';
      return cash + upi < 0 ? 'Settled · Shortage' : 'Settled · Excess';
    },

    statusClass(shift) {
      const cash = Number(shift.cash_variance || 0);
      const upi = Number(shift.upi_variance || 0);
      if (Math.abs(cash) < 0.005 && Math.abs(upi) < 0.005) return 'badge-emerald';
      if (Math.abs(cash + upi) < 0.005) return 'badge-amber';
      return cash + upi < 0 ? 'badge-rose' : 'badge-sky';
    },

    renderShiftDetail(shift) {
      const data = this.currentShiftDetail;
      const body = document.getElementById('cart-shift-detail-body');
      const corrections = data.settlement_corrections || [];
      const firstCorrection = corrections[0];
      const originalCash = Number(shift.original_cash_brought ?? firstCorrection?.original_cash_brought ?? shift.cash_brought ?? 0);
      const originalBank = Number(shift.original_bank_credited ?? firstCorrection?.original_bank_credited ?? shift.bank_credited ?? 0);
      const originalCashVar = Number(shift.original_cash_variance ?? firstCorrection?.original_cash_variance ?? shift.cash_variance ?? 0);
      const originalUpiVar = Number(shift.original_upi_variance ?? firstCorrection?.original_upi_variance ?? shift.upi_variance ?? 0);
      const originalTotalVar = Number(shift.original_total_variance ?? firstCorrection?.original_total_variance ?? shift.total_variance ?? 0);
      const revenue = Number(shift.sale_amount || 0);
      const cogs = Number(shift.cogs_amount || 0);
      const grossProfit = revenue - cogs;
      const expectedCash = Number(shift.cash_sale_amount || 0);
      const expectedUpi = Number(shift.upi_sale_amount || 0);
      const totalStock = Number(shift.opening_stock_pcs || 0) + Number(shift.allocated_pcs || 0);
      const dispositions = [
        { label: 'Sold', key: 'sold_pcs', color: 'sold', value: Number(shift.sold_pcs || 0) },
        { label: 'Returned', key: 'returned_pcs', color: 'returned', value: Number(shift.returned_pcs || 0) },
        { label: 'Melted', key: 'melt_pcs', color: 'melted', value: Number(shift.melt_pcs || 0) },
        { label: 'Damaged', key: 'damage_pcs', color: 'damaged', value: Number(shift.damage_pcs || 0) },
        { label: 'Missing', key: 'missing_pcs', color: 'missing', value: Number(shift.missing_pcs || 0) },
        { label: 'Closing stock', key: 'closing_stock_pcs', color: 'closing', value: Number(shift.closing_stock_pcs || 0) },
      ];
      const accountedStock = dispositions.reduce((sum, item) => sum + item.value, 0);
      const stockGap = totalStock - accountedStock;
      if (stockGap > 0) dispositions.push({ label: 'Unreconciled', color: 'unreconciled', value: stockGap });
      const dispositionTotal = dispositions.reduce((sum, item) => sum + item.value, 0);
      const physicalCount = (data.physical_counts || []).length
        ? data.physical_counts.reduce((sum, line) => sum + Number(line.physical_pcs || 0), 0)
        : shift.physical_closing_pcs;
      const stockVariance = physicalCount == null ? null : Number(physicalCount) - Number(shift.closing_stock_pcs || 0);
      const stockSegments = dispositions.filter((item) => item.value > 0).map((item) =>
        `<span class="m6-stock-segment m6-stock-${item.color}" style="width:${dispositionTotal ? (item.value / dispositionTotal * 100) : 0}%" role="img" aria-label="${this.escapeHtml(item.label)}: ${item.value} pieces" title="${this.escapeHtml(item.label)}: ${item.value} pcs"></span>`
      ).join('');
      const stockLegend = dispositions.map((item) =>
        `<div class="m6-stock-legend-item"><span class="m6-stock-dot m6-stock-${item.color}"></span><span>${this.escapeHtml(item.label)}</span><strong class="num">${item.value} pcs</strong></div>`
      ).join('');
      const status = (cash, upi) => {
        const c = Number(cash || 0), u = Number(upi || 0);
        if (Math.abs(c) < 0.005 && Math.abs(u) < 0.005) return 'Balanced';
        if (Math.abs(c + u) < 0.005) return 'Offsetting variances';
        return c + u < 0 ? 'Shortage' : 'Excess';
      };
      const finRows = [
        ['Opening cash float', this.fmtINR(shift.opening_cash)],
        ['Expected cash sales', this.fmtINR(expectedCash)],
        ['Expected UPI sales', this.fmtINR(expectedUpi)],
        ['Expected total cash brought back', this.fmtINR(Number(shift.opening_cash || 0) + expectedCash)],
        ['Original recorded cash brought back', this.fmtINR(originalCash), 'm6-history-value'],
        ['Original recorded UPI collection', this.fmtINR(originalBank), 'm6-history-value'],
        ['Current effective cash brought back', this.fmtINR(shift.cash_brought)],
        ['Actual sales cash (cash brought back − float)', this.fmtINR(shift.actual_sales_cash)],
        ['Actual UPI collection', this.fmtINR(shift.bank_credited)],
        ['Cash variance · effective', this.varianceText(shift.cash_variance), this.varianceClass(shift.cash_variance)],
        ['UPI variance · effective', this.varianceText(shift.upi_variance), this.varianceClass(shift.upi_variance)],
        ['Combined variance · effective', this.varianceText(shift.total_variance), this.varianceClass(shift.total_variance)],
        ['Original recorded cash variance', this.varianceText(originalCashVar), `${this.varianceClass(originalCashVar)} m6-history-value`],
        ['Original recorded UPI variance', this.varianceText(originalUpiVar), `${this.varianceClass(originalUpiVar)} m6-history-value`],
        ['Original recorded combined variance', this.varianceText(originalTotalVar), `${this.varianceClass(originalTotalVar)} m6-history-value`],
      ];
      const info = [
        ['Assigned operator', shift.operator_name || '—'],
        ['Shift type', this.operationLabel(shift.shift_type || '') || '—'],
        ['Opened date / time', shift.opened_at || '—'],
        ['Settled date / time', shift.settled_at || '—'],
        ['Opened by', shift.opened_by || '—'],
        ['Settled by', shift.settled_by || '—'],
        ['Cart VID', shift.vid || '—'],
        ['Business date', shift.shift_date || '—'],
      ];
      body.innerHTML = `
        <section class="m6-detail-section">
          <div class="m6-financial-kpis">
            <article class="m6-financial-kpi"><div class="m6-kpi-heading"><span>Total sales revenue</span><i data-lucide="banknote"></i></div><strong class="num">${this.fmtINR(revenue)}</strong><small>Recorded sales transactions</small></article>
            <article class="m6-financial-kpi"><div class="m6-kpi-heading"><span>Gross profit before losses &amp; expenses</span><i data-lucide="trending-up"></i></div><strong class="num">${this.fmtINR(grossProfit)}</strong><small>Revenue ${this.fmtINR(revenue)} less historical COGS ${this.fmtINR(cogs)}</small></article>
            <article class="m6-financial-kpi"><div class="m6-kpi-heading"><span>Closing inventory</span><i data-lucide="package-check"></i></div><strong class="num">${Number(shift.closing_stock_pcs || 0)} pcs</strong><small>Physical count ${physicalCount == null ? 'not recorded' : `${physicalCount} pcs`}</small></article>
            <article class="m6-financial-kpi ${this.varianceClass(shift.total_variance)}"><div class="m6-kpi-heading"><span>Settlement variance · effective</span><i data-lucide="scale"></i></div><strong class="num">${this.varianceText(shift.total_variance)}</strong><small>Original recorded variance ${this.varianceText(originalTotalVar)}</small></article>
          </div>
        </section>
        <section class="m6-detail-section">
          <div class="m6-detail-section-heading"><div><h3>Shift information</h3><p>Operational context recorded at opening and settlement.</p></div><span class="badge badge-slate">${this.escapeHtml(shift.route_zone || 'Route not recorded')}</span></div>
          <div class="m6-info-grid">${info.map(([label, value]) => `<div class="m6-info-item"><span>${this.escapeHtml(label)}</span><strong>${this.escapeHtml(value)}</strong></div>`).join('')}</div>
        </section>
        <section class="m6-detail-section">
          <div class="m6-detail-section-heading"><div><h3>Stock reconciliation</h3><p>Disposition of opening stock and in-shift allocations.</p></div><span class="m6-reconciliation-total num">${totalStock} pcs issued</span></div>
          <div class="m6-stock-summary-grid">
            <div class="m6-info-item"><span>Opening stock</span><strong class="num">${Number(shift.opening_stock_pcs || 0)} pcs</strong></div>
            <div class="m6-info-item"><span>In-shift allocation</span><strong class="num">${Number(shift.allocated_pcs || 0)} pcs</strong></div>
            <div class="m6-info-item"><span>Physical count</span><strong class="num">${physicalCount == null ? 'Not recorded' : `${physicalCount} pcs`}</strong></div>
            <div class="m6-info-item"><span>Stock variance</span><strong class="num ${this.varianceClass(stockVariance)}">${stockVariance == null ? '—' : `${stockVariance > 0 ? '+' : ''}${stockVariance} pcs`}</strong></div>
          </div>
          <div class="m6-stock-bar" role="img" aria-label="Stock disposition: ${dispositions.map((item) => `${item.label} ${item.value}`).join(', ')}">${stockSegments || '<span class="m6-stock-empty"></span>'}</div>
          <div class="m6-stock-legend">${stockLegend}</div>
          ${stockGap < 0 ? `<div class="m6-inline-notice">Recorded dispositions exceed opening stock and allocations by ${Math.abs(stockGap)} pcs. Review stock operation records.</div>` : ''}
        </section>
        <section class="m6-detail-section">
          <div class="m6-detail-section-heading"><div><h3>Financial reconciliation</h3><p>Original recorded amounts remain distinct from corrected effective amounts.</p></div><span class="badge ${this.statusClass({ cash_variance: shift.cash_variance, upi_variance: shift.upi_variance })}">${status(shift.cash_variance, shift.upi_variance)}</span></div>
          <div class="table-wrap m6-detail-table-wrap"><table class="m6-reconciliation-table"><thead><tr><th class="th-left">Reconciliation item</th><th class="th-right">Amount</th></tr></thead><tbody>${finRows.map(([label, value, cls = '']) => `<tr><td class="td-left">${this.escapeHtml(label)}</td><td class="td-right ${cls}">${value}</td></tr>`).join('')}</tbody></table></div>
          ${Math.abs(Number(shift.cash_variance || 0)) > 0.005 && Math.abs(Number(shift.upi_variance || 0)) > 0.005 && Math.abs(Number(shift.total_variance || 0)) < 0.005 ? '<p class="m6-inline-notice">Cash and UPI variances offset in total; the settlement is not balanced by payment channel.</p>' : ''}
        </section>
        <section class="m6-detail-section m6-tab-section">
          <div class="m6-detail-section-heading"><div><h3>Transaction records</h3><p>Historical records for this settlement.</p></div></div>
          <div class="m6-detail-tabs" role="tablist" aria-label="Shift settlement record sections">
            <button type="button" class="m6-detail-tab is-active" role="tab" id="m6-tab-sales" aria-controls="m6-detail-tab-panel" aria-selected="true" onclick="selectShiftDetailTab('sales')">Sales Transactions <span>${(data.sales || []).length}</span></button>
            <button type="button" class="m6-detail-tab" role="tab" id="m6-tab-stock" aria-controls="m6-detail-tab-panel" aria-selected="false" onclick="selectShiftDetailTab('stock')">Stock Operations <span>${(data.operations || []).length}</span></button>
            <button type="button" class="m6-detail-tab" role="tab" id="m6-tab-counts" aria-controls="m6-detail-tab-panel" aria-selected="false" onclick="selectShiftDetailTab('counts')">Physical Counts <span>${(data.physical_counts || []).length}</span></button>
            <button type="button" class="m6-detail-tab" role="tab" id="m6-tab-audit" aria-controls="m6-detail-tab-panel" aria-selected="false" onclick="selectShiftDetailTab('audit')">Settlement Audit <span>${corrections.length}</span></button>
          </div>
          <div id="m6-detail-tab-panel" class="m6-detail-tab-panel" role="tabpanel" aria-labelledby="m6-tab-sales" tabindex="0"></div>
        </section>`;
      window.selectShiftDetailTab('sales');
    },

    renderShiftDetailTab(tab) {
      const panel = document.getElementById('m6-detail-tab-panel');
      const data = this.currentShiftDetail;
      if (!panel || !data) return;
      const table = (headers, rows, empty, emptySpan) => `<div class="table-wrap m6-detail-table-wrap"><table><thead><tr>${headers.map((header) => `<th class="${header[1]}">${header[0]}</th>`).join('')}</tr></thead><tbody>${rows || `<tr><td colspan="${emptySpan}" class="m6-table-empty">${empty}</td></tr>`}</tbody></table></div>`;
      if (tab === 'sales') {
        const rows = (data.sales || []).map((sale) => `<tr>
          <td class="td-left"><strong>${this.escapeHtml(sale.sale_number)}</strong></td>
          <td class="td-left">${this.escapeHtml(this.operationLabel(sale.payment_mode || ''))}</td>
          <td class="td-right">${Number(sale.qty_pcs || 0)} pcs</td>
          <td class="td-right">${this.fmtINR(sale.unit_price)}</td>
          <td class="td-right">${this.fmtINR(sale.sale_amount)}</td>
          <td class="td-right">${this.fmtINR(sale.cogs_amount)}</td>
          <td class="td-right ${this.varianceClass(Number(sale.sale_amount || 0) - Number(sale.cogs_amount || 0))}">${this.fmtINR(Number(sale.sale_amount || 0) - Number(sale.cogs_amount || 0))}</td>
        </tr>`).join('');
        panel.innerHTML = table([
          ['Transaction reference', 'th-left'], ['Payment mode', 'th-left'], ['Quantity', 'th-right'],
          ['Unit selling price', 'th-right'], ['Sale amount', 'th-right'], ['Historical COGS', 'th-right'], ['Gross margin', 'th-right'],
        ], rows, 'No sales transactions were recorded for this shift.', 7);
      } else if (tab === 'stock') {
        const rows = (data.operations || []).map((operation) => `<tr>
          <td class="td-left"><strong>${this.escapeHtml(operation.operation_number)}</strong></td>
          <td class="td-left">${this.escapeHtml(this.operationLabel(operation.operation_type))}</td>
          <td class="td-left">${this.escapeHtml(`${operation.flavor_name || ''} ${operation.size_name || ''}`.trim() || '—')}</td>
          <td class="td-right">${Number(operation.qty_pcs || 0)} pcs</td>
          <td class="td-right">${this.fmtINR(operation.total_cost)}</td>
          <td class="td-left m6-notes-cell">${this.escapeHtml(operation.notes || '—')}</td>
          <td class="td-left">${this.escapeHtml(operation.created_at || '—')}</td>
        </tr>`).join('');
        panel.innerHTML = table([
          ['Reference', 'th-left'], ['Operation type', 'th-left'], ['Product', 'th-left'],
          ['Quantity', 'th-right'], ['Historical cost', 'th-right'], ['Remarks', 'th-left'], ['Date / time', 'th-left'],
        ], rows, 'No stock operation records were found for this shift.', 7);
      } else if (tab === 'counts') {
        const rows = (data.physical_counts || []).map((count) => `<tr>
          <td class="td-left"><strong>${this.escapeHtml(`${count.flavor_name || ''} ${count.size_name || ''}`.trim() || '—')}</strong><div class="m6-table-secondary">${this.escapeHtml(count.zone_code || count.batch_number || '')}</div></td>
          <td class="td-right">${Number(count.system_pcs || 0)} pcs</td>
          <td class="td-right">${Number(count.physical_pcs || 0)} pcs</td>
          <td class="td-right ${this.varianceClass(count.variance_pcs)}">${Number(count.variance_pcs || 0)} pcs</td>
          <td class="td-right ${this.varianceClass(count.variance_value)}">${this.fmtINR(count.variance_value)}</td>
          <td class="td-left m6-notes-cell">${this.escapeHtml(count.reason || '—')}</td>
        </tr>`).join('');
        panel.innerHTML = table([
          ['Product', 'th-left'], ['System quantity', 'th-right'], ['Physical quantity', 'th-right'],
          ['Variance', 'th-right'], ['Variance value', 'th-right'], ['Reason', 'th-left'],
        ], rows, 'No individual physical count lines were stored for this historical settlement.', 6);
      } else {
        const corrections = data.settlement_corrections || [];
        const effective = data.shift || {};
        const rows = corrections.map((correction) => `<tr>
          <td class="td-left"><strong>${this.escapeHtml(correction.correction_number)}</strong></td>
          <td class="td-right">${this.fmtINR(correction.original_cash_brought)}</td>
          <td class="td-right">${this.fmtINR(correction.original_bank_credited)}</td>
          <td class="td-right ${this.varianceClass(correction.original_cash_variance)}">${this.varianceText(correction.original_cash_variance)}</td>
          <td class="td-right ${this.varianceClass(correction.original_upi_variance)}">${this.varianceText(correction.original_upi_variance)}</td>
          <td class="td-right ${this.varianceClass(correction.original_total_variance)}">${this.varianceText(correction.original_total_variance)}</td>
          <td class="td-right">${this.fmtINR(correction.corrected_cash_brought)}</td>
          <td class="td-right">${this.fmtINR(correction.corrected_bank_credited)}</td>
          <td class="td-right ${this.varianceClass(correction.corrected_cash_variance)}">${this.varianceText(correction.corrected_cash_variance)}</td>
          <td class="td-right ${this.varianceClass(correction.corrected_upi_variance)}">${this.varianceText(correction.corrected_upi_variance)}</td>
          <td class="td-right ${this.varianceClass(correction.corrected_total_variance)}">${this.varianceText(correction.corrected_total_variance)}</td>
          <td class="td-left m6-notes-cell">${this.escapeHtml(correction.reason || '—')}</td>
          <td class="td-left m6-notes-cell">${this.escapeHtml(correction.notes || '—')}</td>
          <td class="td-left">${this.escapeHtml(correction.corrected_by || '—')}<div class="m6-table-secondary">${this.escapeHtml(correction.corrected_at || '—')}</div></td>
        </tr>`).join('');
        panel.innerHTML = `
          <div class="m6-audit-snapshot">
            <div><span>Current effective cash brought back</span><strong class="num">${this.fmtINR(effective.cash_brought)}</strong></div>
            <div><span>Current effective UPI collection</span><strong class="num">${this.fmtINR(effective.bank_credited)}</strong></div>
            <div><span>Current effective total variance</span><strong class="num ${this.varianceClass(effective.total_variance)}">${this.varianceText(effective.total_variance)}</strong></div>
          </div>
          ${table([
            ['Correction reference', 'th-left'], ['Original cash', 'th-right'], ['Original UPI', 'th-right'],
            ['Original cash variance', 'th-right'], ['Original UPI variance', 'th-right'], ['Original combined variance', 'th-right'],
            ['Corrected cash', 'th-right'], ['Corrected UPI', 'th-right'], ['Cash variance', 'th-right'],
            ['UPI variance', 'th-right'], ['Combined variance', 'th-right'], ['Reason', 'th-left'],
            ['Additional notes', 'th-left'], ['Authorized by / timestamp', 'th-left'],
          ], rows, 'No financial corrections have been authorized for this settlement.', 14)}`;
      }
    },

    fillCartSelects(...ids) {
      const carts = this.payload?.carts || [];
      ids.forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.innerHTML = carts.map((c) => `<option value="${c.id}" ${String(c.id) === String(this.activeCartId) ? 'selected' : ''}>${c.vid} — ${c.name}</option>`).join('')
          || '<option value="">No carts</option>';
      });
    },

    fillLayerSelect(id) {
      const el = document.getElementById(id);
      if (!el) return;
      const layers = this.payload?.layers || [];
      el.innerHTML = layers.filter((l) => l.qty_pcs > 0).map((l) =>
        `<option value="${l.id}" data-price="${l.selling_price}">[${l.zone}] ${l.flavour} (${l.size}) — ${l.qty_pcs} pcs @ ₹${Number(l.unit_cost).toFixed(2)} · sell ₹${Number(l.selling_price).toFixed(2)} · ${l.freezing_batch_number || ''} exp ${l.expiry || ''}</option>`
      ).join('') || '<option value="">No cart stock</option>';
    },

    fillZoneSelect() {
      const el = document.getElementById('alloc-zone-id');
      if (!el) return;
      const zones = (this.payload?.frozen_sources || []).filter((z) => Number(z.distributable_pcs || z.live || 0) > 0);
      el.innerHTML = zones.map((z) =>
        `<option value="${z.id}">[${z.zone}] ${z.flavour} (${z.size}) — ${z.distributable_pcs || z.live} pcs</option>`
      ).join('') || '<option value="">No distributable frozen stock</option>';
    },
  };

  window.M6 = M6;
  window.renderShiftHistory = () => { M6.historyPage = 1; M6.renderShiftHistory(); };
  window.setShiftHistoryPage = (page) => {
    const total = M6.payload?.shift_history?.length || 0;
    const filteredPageCount = Math.max(1, Math.ceil(total / 10));
    M6.historyPage = Math.max(1, Math.min(Number(page) || 1, filteredPageCount));
    M6.renderShiftHistory();
  };
  window.selectShiftDetailTab = function (tab) {
    const tabs = { sales: 'm6-tab-sales', stock: 'm6-tab-stock', counts: 'm6-tab-counts', audit: 'm6-tab-audit' };
    Object.entries(tabs).forEach(([name, id]) => {
      const button = document.getElementById(id);
      if (!button) return;
      const active = name === tab;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-selected', String(active));
      button.tabIndex = active ? 0 : -1;
    });
    const panel = document.getElementById('m6-detail-tab-panel');
    if (panel) panel.setAttribute('aria-labelledby', tabs[tab] || tabs.sales);
    M6.renderShiftDetailTab(tab);
    if (window.lucide) lucide.createIcons();
  };

  window.switchCartVehicle = async function (id) {
    M6.activeCartId = id ? Number(id) : null;
    await M6.boot(M6.activeCartId);
  };

  window.updateCartHeader = function (field, val) {
    if (!M6.payload?.open_shift) return;
    if (field === 'cashBrought') {
      M6.localCollection.cashBrought = val;
      M6.renderVarianceUi(M6.collectionPreview());
      return;
    }
    if (field === 'bankCredited') {
      M6.localCollection.bankCredited = val;
      M6.renderVarianceUi(M6.collectionPreview());
      return;
    }
    const map = {
      emp: 'operator_name',
      shift: 'shift_type',
      zone: 'route_zone',
      date: 'shift_date',
      dispatchTime: 'dispatch_time',
    };
    const key = map[field] || field;
    M6.payload.open_shift[key] = val;
  };

  window.openCartAllocateModal = function () {
    M6.sticky.alloc = M6.uuid('alloc');
    M6.fillCartSelects('alloc-cart-id');
    M6.fillZoneSelect();
    if (typeof openModal === 'function') openModal('cart-allocate-modal');
  };

  window.openCartShiftModal = function () {
    M6.sticky.shift = M6.uuid('shift');
    M6.fillCartSelects('shift-cart-id');
    const cart = M6.activeCart();
    const op = document.getElementById('shift-operator');
    if (op) op.value = cart?.operator_name || '';
    const route = document.getElementById('shift-route');
    if (route) route.value = cart?.route_zone || '';
    const date = document.getElementById('shift-date');
    if (date && !date.value) date.value = new Date().toISOString().slice(0, 10);
    if (typeof openModal === 'function') openModal('cart-shift-modal');
  };

  window.openCartSaleModal = function () {
    M6.sticky.sale = M6.uuid('sale');
    M6.fillLayerSelect('sale-layer-id');
    const layerSel = document.getElementById('sale-layer-id');
    const price = document.getElementById('sale-price');
    const applyPrice = () => {
      const opt = layerSel?.selectedOptions?.[0];
      if (price && opt) {
        price.value = opt.getAttribute('data-price') || '';
        price.readOnly = !M6.permissions.price_override;
        price.title = M6.permissions.price_override
          ? 'Price override authorized'
          : 'Locked to approved selling price';
      }
    };
    if (layerSel) layerSel.onchange = applyPrice;
    applyPrice();
    if (typeof openModal === 'function') openModal('cart-sale-modal');
  };

  window.openCartReturnModal = function () {
    M6.sticky.ret = M6.uuid('ret');
    M6.fillLayerSelect('return-layer-id');
    if (typeof openModal === 'function') openModal('cart-return-modal');
  };

  window.openCartLossModal = function () {
    M6.sticky.loss = M6.uuid('loss');
    M6.fillLayerSelect('loss-layer-id');
    if (typeof openModal === 'function') openModal('cart-loss-modal');
  };

  window.openCartTransferModal = function () {
    M6.sticky.xfer = M6.uuid('xfer');
    M6.fillLayerSelect('xfer-layer-id');
    const dest = document.getElementById('xfer-dest-cart-id');
    if (dest) {
      const carts = (M6.payload?.carts || []).filter((c) => String(c.id) !== String(M6.activeCartId));
      dest.innerHTML = carts.map((c) => `<option value="${c.id}">${c.vid} — ${c.name}</option>`).join('')
        || '<option value="">No destination cart</option>';
    }
    if (typeof openModal === 'function') openModal('cart-transfer-modal');
  };

  window.openCartSettleModal = function () {
    if (!M6.payload?.open_shift) {
      toast('No Open Shift', 'Open a shift before settling.', 'warn');
      return;
    }
    M6.sticky.settle = M6.uuid('settle');
    const shift = M6.payload.open_shift;
    const k = M6.payload.kpis || {};
    const cashBrought = document.getElementById('settle-cash-brought');
    const bank = document.getElementById('settle-bank-credited');
    if (cashBrought) cashBrought.value = M6.localCollection.cashBrought != null ? M6.localCollection.cashBrought : '';
    if (bank) bank.value = M6.localCollection.bankCredited != null ? M6.localCollection.bankCredited : '';
    document.getElementById('settle-cash-sales').value = M6.fmtINR(shift.cash_sale_amount ?? k.cash_sale_amount ?? 0);
    document.getElementById('settle-upi-sales').value = M6.fmtINR(shift.upi_sale_amount ?? k.upi_sale_amount ?? 0);
    ['settle-physical-confirm', 'settle-final-confirm', 'settle-zero-confirm'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.checked = false;
    });
    const zeroReason = document.getElementById('settle-zero-reason');
    const varReason = document.getElementById('settle-variance-reason');
    if (zeroReason) zeroReason.value = '';
    if (varReason) varReason.value = '';

    const tbody = document.getElementById('settle-physical-tbody');
    const lines = M6.payload.closing_preview || [];
    tbody.innerHTML = lines.length
      ? lines.map((l) => `<tr data-layer-id="${l.cart_stock_layer_id}" data-cost="${l.unit_cost}" data-system="${l.system_pcs}">
          <td class="td-left"><strong>${l.flavour}</strong> ${l.size}<div style="font-size:11px;color:var(--slate-500);">${l.zone}</div></td>
          <td class="td-left num">${l.batch || '—'} / ${l.expiry || '—'}</td>
          <td class="td-right">${l.system_pcs}</td>
          <td class="td-right"><input type="number" class="control num settle-phys" min="0" value="${l.system_pcs}" style="width:90px;" oninput="previewSettlePhysical(); refreshSettlePreview && refreshSettlePreview()" /></td>
          <td class="td-right settle-var">0</td>
          <td class="td-right settle-var-val">₹0.00</td>
          <td class="td-left"><input type="text" class="control settle-reason" placeholder="Required if variance" /></td>
        </tr>`).join('')
      : `<tr><td colspan="7" style="padding:12px;color:var(--slate-500);">No remaining cart layers — system closing is 0.</td></tr>`;

    window.refreshSettlePreview = function () {
      const opening = Number(shift.opening_cash || 0);
      const cashSales = Number(shift.cash_sale_amount ?? k.cash_sale_amount ?? 0);
      const upiSales = Number(shift.upi_sale_amount ?? k.upi_sale_amount ?? 0);
      const cashRaw = cashBrought?.value;
      const bankRaw = bank?.value;
      const cashBlank = cashRaw === '' || cashRaw == null;
      const bankBlank = bankRaw === '' || bankRaw == null;
      const brought = cashBlank ? null : Number(cashRaw);
      const credited = bankBlank ? null : Number(bankRaw);
      const actual = brought == null ? null : brought - opening;
      const cashVar = actual == null ? null : actual - cashSales;
      const upiVar = credited == null ? null : credited - upiSales;
      const totVar = cashVar == null || upiVar == null ? null : cashVar + upiVar;
      document.getElementById('settle-actual-cash').value = actual == null ? '—' : M6.fmtINR(actual);
      const actualUpi = document.getElementById('settle-actual-upi');
      if (actualUpi) actualUpi.value = credited == null ? '—' : M6.fmtINR(credited);
      document.getElementById('settle-cash-var').value = cashVar == null ? '—' : M6.fmtINR(cashVar);
      document.getElementById('settle-upi-var').value = upiVar == null ? '—' : M6.fmtINR(upiVar);
      document.getElementById('settle-total-var').value = totVar == null ? '—' : M6.fmtINR(totVar);

      const zeroBlock = document.getElementById('settle-zero-block');
      const showZero = (!cashBlank && brought === 0) || (!bankBlank && credited === 0);
      if (zeroBlock) zeroBlock.style.display = showZero ? 'block' : 'none';

      const varBlock = document.getElementById('settle-variance-block');
      const showVar = cashVar != null && upiVar != null && (Math.abs(cashVar) >= 0.01 || Math.abs(upiVar) >= 0.01);
      if (varBlock) varBlock.style.display = showVar ? 'block' : 'none';

      const summary = document.getElementById('settle-final-summary');
      if (summary) {
        summary.innerHTML = `
          <strong>Final confirmation summary</strong><br>
          Expected cash ${M6.fmtINR(cashSales)} · Expected UPI ${M6.fmtINR(upiSales)}<br>
          Actual cash ${actual == null ? '—' : M6.fmtINR(actual)} · Actual UPI ${credited == null ? '—' : M6.fmtINR(credited)}<br>
          Cash variance ${cashVar == null ? '—' : M6.fmtINR(cashVar)} · UPI variance ${upiVar == null ? '—' : M6.fmtINR(upiVar)} · Total ${totVar == null ? '—' : M6.fmtINR(totVar)}<br>
          Physical lines: ${document.querySelectorAll('#settle-physical-tbody tr[data-layer-id]').length}
        `;
      }
    };
    cashBrought?.addEventListener('input', window.refreshSettlePreview);
    bank?.addEventListener('input', window.refreshSettlePreview);
    window.refreshSettlePreview();
    if (typeof openModal === 'function') openModal('cart-settle-modal');
  };

  window.previewSettlePhysical = function () {
    document.querySelectorAll('#settle-physical-tbody tr[data-layer-id]').forEach((tr) => {
      const system = Number(tr.getAttribute('data-system') || 0);
      const cost = Number(tr.getAttribute('data-cost') || 0);
      const phys = Number(tr.querySelector('.settle-phys')?.value || 0);
      const v = phys - system;
      tr.querySelector('.settle-var').textContent = String(v);
      tr.querySelector('.settle-var-val').textContent = M6.fmtINR(v * cost);
    });
  };

  window.openRegisterCartModal = function () {
    document.getElementById('register-cart-title').textContent = 'Register Cart / Vehicle (VID)';
    document.getElementById('cart-edit-id').value = '';
    document.getElementById('cart-vid').value = '';
    document.getElementById('cart-name').value = '';
    document.getElementById('cart-operator').value = '';
    document.getElementById('cart-phone').value = '';
    document.getElementById('cart-route').value = '';
    document.getElementById('cart-capacity').value = '432';
    document.getElementById('cart-reg-confirm').textContent = 'Register Cart';
    openModal('register-cart-modal');
  };

  window.openEditCartModal = function () {
    const cart = (M6.payload?.carts || []).find((item) => String(item.id) === String(M6.activeCartId));
    if (!cart) { toast('Cart Required', 'Select an active cart first.', 'warn'); return; }
    document.getElementById('register-cart-title').textContent = 'Edit Cart / Vehicle';
    document.getElementById('cart-edit-id').value = String(cart.id);
    document.getElementById('cart-vid').value = cart.vid || '';
    document.getElementById('cart-name').value = cart.name || '';
    document.getElementById('cart-operator').value = cart.operator_name || '';
    document.getElementById('cart-phone').value = cart.contact_phone || '';
    document.getElementById('cart-route').value = cart.route_zone || '';
    document.getElementById('cart-capacity').value = String(cart.capacity_pcs || 432);
    document.getElementById('cart-warehouse').value = String(cart.warehouse_id || '');
    document.getElementById('cart-reg-confirm').textContent = 'Save Cart Changes';
    openModal('register-cart-modal');
  };

  window.deactivateSelectedCart = async function () {
    const cart = (M6.payload?.carts || []).find((item) => String(item.id) === String(M6.activeCartId));
    if (!cart) { toast('Cart Required', 'Select a cart first.', 'warn'); return; }
    if (!window.confirm(`Deactivate ${cart.vid}? The cart must have no active shift or available stock.`)) return;
    try {
      const data = await M6.api(`/inventory/carts/${cart.id}`, { method: 'DELETE' });
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.activeCartId = null;
      M6.syncHeader(); M6.render();
      toast('Cart Deactivated', data.message || 'Cart deactivated.', 'ok');
    } catch (err) { toast('Deactivation Failed', err.message, 'warn'); }
  };

  window.handleRegisterCart = async function (e) {
    e.preventDefault();
    if (M6.busy.reg) return;
    if (!M6.sticky.reg) M6.sticky.reg = M6.uuid('reg');
    M6.setBusy('reg', 'cart-reg-confirm', true);
    const editId = document.getElementById('cart-edit-id')?.value;
    try {
      const data = await M6.api(editId ? `/inventory/carts/${editId}` : '/inventory/carts', {
        method: editId ? 'PUT' : 'POST',
        body: JSON.stringify({
          vid: document.getElementById('cart-vid')?.value?.trim(),
          name: document.getElementById('cart-name')?.value?.trim(),
          operator_name: document.getElementById('cart-operator')?.value?.trim(),
          contact_phone: document.getElementById('cart-phone')?.value?.trim() || null,
          route_zone: document.getElementById('cart-route')?.value?.trim() || null,
          capacity_pcs: Number(document.getElementById('cart-capacity')?.value) || 432,
          warehouse_id: Number(document.getElementById('cart-warehouse')?.value),
          idempotency_key: M6.sticky.reg,
        }),
      });
      M6.sticky.reg = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      if (data.data?.id) M6.activeCartId = data.data.id;
      M6.syncHeader(); M6.render();
      toast(editId ? 'Cart Updated' : 'Cart Registered', data.message || 'Cart saved.', 'ok');
      if (typeof closeModal === 'function') closeModal('register-cart-modal');
    } catch (err) {
      toast(editId ? 'Update Failed' : 'Register Failed', err.message, 'warn');
    } finally {
      M6.setBusy('reg', 'cart-reg-confirm', false, editId ? 'Save Cart Changes' : 'Register Cart');
    }
  };

  window.handleCartAllocate = async function (e) {
    e.preventDefault();
    if (M6.busy.alloc) return;
    if (!M6.sticky.alloc) M6.sticky.alloc = M6.uuid('alloc');
    M6.setBusy('alloc', 'alloc-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/allocate', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: Number(document.getElementById('alloc-cart-id')?.value),
          frozen_zone_stock_id: Number(document.getElementById('alloc-zone-id')?.value),
          qty_pcs: Number(document.getElementById('alloc-qty')?.value),
          notes: document.getElementById('alloc-notes')?.value || null,
          idempotency_key: M6.sticky.alloc,
        }),
      });
      M6.sticky.alloc = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.syncHeader();
      M6.render();
      toast('Allocated', data.message || 'Stock moved to cart.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-allocate-modal');
      if (window.M5?.boot) await window.M5.boot();
      if (window.M4?.boot) await window.M4.boot();
    } catch (err) {
      toast('Allocation Failed', err.message, 'warn');
    } finally {
      M6.setBusy('alloc', 'alloc-confirm', false, 'Confirm Allocation');
    }
  };

  window.handleOpenCartShift = async function (e) {
    e.preventDefault();
    if (M6.busy.shift) return;
    if (!M6.sticky.shift) M6.sticky.shift = M6.uuid('shift');
    M6.setBusy('shift', 'shift-open-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/shifts/open', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: Number(document.getElementById('shift-cart-id')?.value),
          shift_date: document.getElementById('shift-date')?.value,
          shift_type: document.getElementById('shift-type')?.value || 'MORNING',
          operator_name: document.getElementById('shift-operator')?.value?.trim(),
          opening_cash: Number(document.getElementById('shift-opening-cash')?.value) || 0,
          route_zone: document.getElementById('shift-route')?.value || null,
          dispatch_time: document.getElementById('shift-time')?.value || null,
          idempotency_key: M6.sticky.shift,
        }),
      });
      M6.sticky.shift = null;
      M6.localCollection = { cashBrought: null, bankCredited: null };
      M6.activeCartId = Number(document.getElementById('shift-cart-id')?.value);
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.render();
      toast('Shift Opened', data.message || 'Operating session started.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-shift-modal');
    } catch (err) {
      toast('Open Shift Failed', err.message, 'warn');
    } finally {
      M6.setBusy('shift', 'shift-open-confirm', false, 'Open Shift');
    }
  };

  window.handleCartSale = async function (e) {
    e.preventDefault();
    if (M6.busy.sale) return;
    if (!M6.sticky.sale) M6.sticky.sale = M6.uuid('sale');
    M6.setBusy('sale', 'sale-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/sales', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: M6.activeCartId,
          cart_stock_layer_id: Number(document.getElementById('sale-layer-id')?.value),
          qty_pcs: Number(document.getElementById('sale-qty')?.value),
          unit_price: Number(document.getElementById('sale-price')?.value),
          payment_mode: document.getElementById('sale-pay-mode')?.value || 'CASH',
          idempotency_key: M6.sticky.sale,
        }),
      });
      M6.sticky.sale = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.render();
      toast('Sale Recorded', data.message || 'Cart stock deducted.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-sale-modal');
    } catch (err) {
      toast('Sale Failed', err.message, 'warn');
    } finally {
      M6.setBusy('sale', 'sale-confirm', false, 'Confirm Sale');
    }
  };

  window.handleCartReturn = async function (e) {
    e.preventDefault();
    if (M6.busy.ret) return;
    if (!M6.sticky.ret) M6.sticky.ret = M6.uuid('ret');
    M6.setBusy('ret', 'return-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/return', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: M6.activeCartId,
          cart_stock_layer_id: Number(document.getElementById('return-layer-id')?.value),
          qty_pcs: Number(document.getElementById('return-qty')?.value),
          quality_ok: !!document.getElementById('return-quality-ok')?.checked,
          idempotency_key: M6.sticky.ret,
        }),
      });
      M6.sticky.ret = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.syncHeader();
      M6.render();
      toast('Returned', data.message || 'Stock returned to warehouse.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-return-modal');
      if (window.M5?.boot) await window.M5.boot();
      if (window.M4?.boot) await window.M4.boot();
    } catch (err) {
      toast('Return Failed', err.message, 'warn');
    } finally {
      M6.setBusy('ret', 'return-confirm', false, 'Confirm Return');
    }
  };

  window.handleCartLoss = async function (e) {
    e.preventDefault();
    if (M6.busy.loss) return;
    if (!M6.sticky.loss) M6.sticky.loss = M6.uuid('loss');
    M6.setBusy('loss', 'loss-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/loss', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: M6.activeCartId,
          cart_stock_layer_id: Number(document.getElementById('loss-layer-id')?.value),
          qty_pcs: Number(document.getElementById('loss-qty')?.value),
          operation_type: document.getElementById('loss-type')?.value || 'MELT',
          notes: document.getElementById('loss-reason')?.value || null,
          idempotency_key: M6.sticky.loss,
        }),
      });
      M6.sticky.loss = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.render();
      toast('Loss Recorded', data.message || 'Cart stock written off.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-loss-modal');
    } catch (err) {
      toast('Loss Failed', err.message, 'warn');
    } finally {
      M6.setBusy('loss', 'loss-confirm', false, 'Confirm Loss');
    }
  };

  window.handleCartTransfer = async function (e) {
    e.preventDefault();
    if (M6.busy.xfer) return;
    if (!M6.sticky.xfer) M6.sticky.xfer = M6.uuid('xfer');
    M6.setBusy('xfer', 'xfer-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/transfer', {
        method: 'POST',
        body: JSON.stringify({
          cart_id: M6.activeCartId,
          destination_cart_id: Number(document.getElementById('xfer-dest-cart-id')?.value),
          cart_stock_layer_id: Number(document.getElementById('xfer-layer-id')?.value),
          qty_pcs: Number(document.getElementById('xfer-qty')?.value || 0),
          idempotency_key: M6.sticky.xfer,
        }),
      });
      M6.sticky.xfer = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.render();
      toast('Transfer Complete', data.message || 'Transferred', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-transfer-modal');
    } catch (err) {
      toast('Transfer Failed', err.message, 'warn');
    } finally {
      M6.setBusy('xfer', 'xfer-confirm', false, 'Confirm Transfer');
    }
  };

  window.handleCartSettle = async function (e) {
    e.preventDefault();
    if (M6.busy.settle) return;
    if (!M6.payload?.open_shift) return;
    const cashRaw = document.getElementById('settle-cash-brought')?.value;
    const bankRaw = document.getElementById('settle-bank-credited')?.value;
    if (cashRaw === '' || cashRaw == null || bankRaw === '' || bankRaw == null) {
      toast('Collection Required', 'Enter cash brought and bank/UPI amounts. Blank is not zero.', 'warn');
      return;
    }
    if (!document.getElementById('settle-physical-confirm')?.checked) {
      toast('Physical Confirm', 'Confirm physical closing stock before settling.', 'warn');
      return;
    }
    if (!document.getElementById('settle-final-confirm')?.checked) {
      toast('Final Confirm', 'Confirm the final settlement summary before posting.', 'warn');
      return;
    }
    const cashBrought = Number(cashRaw);
    const bankCredited = Number(bankRaw);
    if ((cashBrought === 0 || bankCredited === 0) && !document.getElementById('settle-zero-confirm')?.checked) {
      toast('Zero Confirm', 'Confirm intentional zero collection (and provide a reason).', 'warn');
      return;
    }
    if (!M6.sticky.settle) M6.sticky.settle = M6.uuid('settle');
    M6.setBusy('settle', 'settle-confirm', true);
    try {
      const physical_lines = [];
      document.querySelectorAll('#settle-physical-tbody tr[data-layer-id]').forEach((tr) => {
        physical_lines.push({
          cart_stock_layer_id: Number(tr.getAttribute('data-layer-id')),
          physical_pcs: Number(tr.querySelector('.settle-phys')?.value || 0),
          reason: tr.querySelector('.settle-reason')?.value || null,
          approved: true,
        });
      });
      const data = await M6.api('/inventory/carts/shifts/settle', {
        method: 'POST',
        body: JSON.stringify({
          cart_shift_id: M6.payload.open_shift.id,
          cash_brought: cashBrought,
          bank_credited: bankCredited,
          physical_confirmed: true,
          confirm_final_summary: true,
          zero_collection_confirmed: !!document.getElementById('settle-zero-confirm')?.checked,
          zero_collection_reason: document.getElementById('settle-zero-reason')?.value || null,
          variance_reason: document.getElementById('settle-variance-reason')?.value || null,
          physical_lines,
          idempotency_key: M6.sticky.settle,
        }),
      });
      M6.sticky.settle = null;
      M6.localCollection = { cashBrought: null, bankCredited: null };
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.syncHeader();
      M6.render();
      toast('Shift Settled', data.message || 'Cart settlement saved (GL deferred).', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-settle-modal');
    } catch (err) {
      toast('Settle Failed', err.message, 'warn');
    } finally {
      M6.setBusy('settle', 'settle-confirm', false, 'Confirm Cart Settlement');
    }
  };

  window.openCartSettleCorrectModal = function (shiftSummary) {
    if (!M6.permissions?.correct_settlement) {
      toast('Not Authorized', 'Settlement correction requires Business Owner / authorized role.', 'warn');
      return;
    }
    const detail = M6.currentShiftDetail?.shift?.id === shiftSummary?.id ? M6.currentShiftDetail : null;
    const shift = detail?.shift || shiftSummary;
    const firstCorrection = detail?.settlement_corrections?.[0];
    const originalCash = shift.original_cash_brought ?? firstCorrection?.original_cash_brought ?? shift.cash_brought ?? 0;
    const originalBank = shift.original_bank_credited ?? firstCorrection?.original_bank_credited ?? shift.bank_credited ?? 0;
    const expectedCash = Number(shift.cash_sale_amount || 0);
    const expectedUpi = Number(shift.upi_sale_amount || 0);
    M6.sticky.correct = M6.uuid('correct');
    document.getElementById('correct-shift-id').value = shift.id;
    document.getElementById('correct-shift-context').textContent = `${shift.shift_number || ''} · ${shift.operator_name || 'Operator not recorded'} · ${shift.vid || ''}`;
    document.getElementById('correct-orig-cash').textContent = M6.fmtINR(originalCash);
    document.getElementById('correct-orig-bank').textContent = M6.fmtINR(originalBank);
    document.getElementById('correct-current-cash').textContent = M6.fmtINR(shift.cash_brought ?? 0);
    document.getElementById('correct-current-bank').textContent = M6.fmtINR(shift.bank_credited ?? 0);
    document.getElementById('correct-expected-cash').textContent = M6.fmtINR(expectedCash);
    document.getElementById('correct-expected-upi').textContent = M6.fmtINR(expectedUpi);
    document.getElementById('correct-cash').value = '';
    document.getElementById('correct-bank').value = '';
    document.getElementById('correct-reason').value = '';
    document.getElementById('correct-notes').value = '';
    document.getElementById('correct-zero-confirm').checked = false;
    document.getElementById('correct-final-confirm').checked = false;
    document.getElementById('correct-cash').dataset.openingCash = String(Number(shift.opening_cash || 0));
    document.getElementById('correct-cash').dataset.expectedCash = String(expectedCash);
    document.getElementById('correct-bank').dataset.expectedUpi = String(expectedUpi);
    window.previewCartSettleCorrect();
    if (typeof openModal === 'function') openModal('cart-settle-correct-modal');
    if (window.lucide) lucide.createIcons();
  };

  window.previewCartSettleCorrect = function () {
    const cashInput = document.getElementById('correct-cash');
    const bankInput = document.getElementById('correct-bank');
    const cashRaw = cashInput?.value;
    const bankRaw = bankInput?.value;
    const opening = Number(cashInput?.dataset.openingCash || 0);
    const expectedCash = Number(cashInput?.dataset.expectedCash || 0);
    const expectedUpi = Number(bankInput?.dataset.expectedUpi || 0);
    const cashVar = cashRaw === '' || cashRaw == null ? null : Number(cashRaw) - opening - expectedCash;
    const upiVar = bankRaw === '' || bankRaw == null ? null : Number(bankRaw) - expectedUpi;
    const total = cashVar == null || upiVar == null ? null : cashVar + upiVar;
    const preview = (value) => value == null ? '—' : M6.varianceText(value);
    const cash = document.getElementById('correct-cash-preview');
    const upi = document.getElementById('correct-upi-preview');
    const combined = document.getElementById('correct-total-preview');
    if (cash) { cash.textContent = preview(cashVar); cash.className = `num ${M6.varianceClass(cashVar)}`; }
    if (upi) { upi.textContent = preview(upiVar); upi.className = `num ${M6.varianceClass(upiVar)}`; }
    if (combined) { combined.textContent = preview(total); combined.className = `num ${M6.varianceClass(total)}`; }
  };

  window.handleCartSettleCorrect = async function (e) {
    e.preventDefault();
    if (M6.busy.correct) return;
    const cashRaw = document.getElementById('correct-cash')?.value;
    const bankRaw = document.getElementById('correct-bank')?.value;
    if (cashRaw === '' || cashRaw == null || bankRaw === '' || bankRaw == null) {
      toast('Amounts Required', 'Enter corrected cash and UPI. Blank is not zero.', 'warn');
      return;
    }
    if (!document.getElementById('correct-reason')?.value?.trim()) {
      toast('Reason Required', 'Enter a correction reason before confirming.', 'warn');
      return;
    }
    if (!document.getElementById('correct-final-confirm')?.checked) {
      toast('Final Confirmation Required', 'Confirm the correction and its financial-only impact.', 'warn');
      return;
    }
    const cash = Number(cashRaw);
    const bank = Number(bankRaw);
    if ((cash === 0 || bank === 0) && !document.getElementById('correct-zero-confirm')?.checked) {
      toast('Zero Confirm', 'Confirm intentional zero on correction.', 'warn');
      return;
    }
    if (!M6.sticky.correct) M6.sticky.correct = M6.uuid('correct');
    M6.setBusy('correct', 'correct-confirm', true);
    try {
      const data = await M6.api('/inventory/carts/shifts/correct-settlement', {
        method: 'POST',
        body: JSON.stringify({
          cart_shift_id: Number(document.getElementById('correct-shift-id')?.value),
          corrected_cash_brought: cash,
          corrected_bank_credited: bank,
          reason: document.getElementById('correct-reason')?.value?.trim(),
          notes: document.getElementById('correct-notes')?.value?.trim() || null,
          zero_collection_confirmed: !!document.getElementById('correct-zero-confirm')?.checked,
          idempotency_key: M6.sticky.correct,
        }),
      });
      M6.sticky.correct = null;
      M6.payload = { ...M6.payload, ...data.payload, permissions: M6.permissions };
      M6.render();
      toast('Correction Saved', data.message || 'Financial correction posted.', 'ok');
      if (typeof closeModal === 'function') closeModal('cart-settle-correct-modal');
      if (data.detail) {
        // Refresh detail view if open
        const id = Number(document.getElementById('correct-shift-id')?.value);
        if (id) viewCartShiftDetail(id);
      }
    } catch (err) {
      toast('Correction Failed', err.message, 'warn');
    } finally {
      M6.setBusy('correct', 'correct-confirm', false, 'Confirm Correction');
    }
  };

  window.viewCartShiftDetail = async function (id) {
    const body = document.getElementById('cart-shift-detail-body');
    body.innerHTML = '<div class="m6-loading-state"><span class="m6-loading-indicator"></span><strong>Loading settlement details…</strong></div>';
    if (typeof openModal === 'function') openModal('cart-shift-detail-modal');
    try {
      const data = await M6.api('/inventory/carts/shifts/' + id);
      const s = data.shift || {};
      M6.currentShiftDetail = data;
      document.getElementById('cart-shift-detail-ref').textContent = s.shift_number || 'Shift reference unavailable';
      document.getElementById('cart-shift-detail-vid').textContent = s.vid ? `Cart VID ${s.vid}` : 'Cart VID unavailable';
      document.getElementById('cart-shift-detail-date').textContent = `Business date ${s.shift_date || '—'}`;
      const status = document.getElementById('cart-shift-detail-status');
      status.textContent = M6.statusLabel(s);
      status.className = `badge ${M6.statusClass(s)}`;
      const correctButton = document.getElementById('cart-shift-detail-correct');
      correctButton.hidden = !M6.permissions?.correct_settlement;
      correctButton.onclick = () => window.openCartSettleCorrectModal(s);
      M6.renderShiftDetail(s);
      if (window.lucide) lucide.createIcons();
    } catch (err) {
      body.innerHTML = `<div class="m6-empty-state m6-error-state"><strong>Shift details could not be loaded.</strong><span>${M6.escapeHtml(err.message || 'Please try again.')}</span></div>`;
      toast('Detail Failed', err.message, 'warn');
    }
  };

  // Backward-compatible alias used by older onclick handlers
  window.settleCartShift = function () { openCartSettleModal(); };

  window.renderModule6 = function () {
    if (M6.payload) M6.render();
    else M6.boot();
  };

  const prevOnload = window.onload;
  window.onload = async function () {
    if (typeof prevOnload === 'function') prevOnload();
    await M6.boot();
  };

  const prevSwitch = window.switchModule;
  window.switchModule = function (mod) {
    if (typeof prevSwitch === 'function') prevSwitch(mod);
    if (mod === 'mod6') M6.boot();
  };

  if (window.M5) {
    window.M5.navigateToCart = function () {
      if (typeof switchModule === 'function') switchModule('mod6');
      setTimeout(() => openCartAllocateModal(), 200);
    };
  }
})();
