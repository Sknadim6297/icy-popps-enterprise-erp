(() => {
  const state = {
    payload: null, counterId: null, cart: [], sale: null, busy: false, shiftMode: 'open',
    paymentDraft: {}, checkoutKey: null, checkoutBody: null, returnKey: null, page: 1, historyFilterKey: null,
  };
  const money = (value) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(Number(value || 0));
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const idempotencyKey = () => crypto.randomUUID();

  async function api(url, options = {}) {
    const response = await fetch(url, {
      ...options,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), ...(options.headers || {}) },
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
      const detail = body.errors ? Object.values(body.errors).flat().join(' ') : body.message;
      const error = new Error(detail || `Request failed (${response.status}).`);
      error.status = response.status;
      throw error;
    }
    return body;
  }

  function showModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.style.display = 'flex';
    modal.classList.add('open');
    const dialog = modal.querySelector('.m7-dialog');
    if (dialog) dialog.style.display = 'flex';
    if (window.lucide) lucide.createIcons();
  }

  function setFeedback(message, error = false) {
    const node = document.getElementById('m7-feedback');
    if (!node) return;
    node.textContent = message;
    node.className = `m7-feedback${error ? ' is-error' : ''}`;
  }

  const CounterPOS = {
    async boot() {
      if (this.loading) return;
      this.loading = true;
      try { await this.refresh(); }
      catch (error) {
        setFeedback(error.message, true);
        const grid = document.getElementById('m7-product-grid');
        if (grid) grid.innerHTML = `<div class="m7-state">Counter POS data could not be loaded. <button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.boot()">Retry</button></div>`;
      }
      finally { this.loading = false; }
    },

    async refresh() {
      const params = new URLSearchParams();
      if (state.counterId) params.set('counter_id', state.counterId);
      const historyFilters = [['m7-from', 'from'], ['m7-to', 'to'], ['m7-history-payment', 'payment_method'], ['m7-history-status', 'status'], ['m7-history-search', 'search']];
      const filterKey = JSON.stringify(historyFilters.map(([id]) => document.getElementById(id)?.value?.trim() || ''));
      if (state.historyFilterKey !== null && state.historyFilterKey !== filterKey) state.page = 1;
      state.historyFilterKey = filterKey;
      for (const [id, key] of historyFilters) {
        const value = document.getElementById(id)?.value?.trim();
        if (value) params.set(key, value);
      }
      if (state.page > 1) params.set('page', String(state.page));
      const data = await api(`/inventory/pos/payload?${params}`);
      state.payload = data;
      state.counterId = String(data.selected_counter_id || state.counterId || '');
      this.render();
    },

    async syncInventoryViews() {
      if (window.M5?.boot) await window.M5.boot();
      if (window.M4?.boot) await window.M4.boot();
    },

    render() {
      const data = state.payload;
      if (!data) return;
      this.renderCounters();
      this.renderFilters();
      this.renderProducts();
      this.renderCart();
      this.renderHistory();
      this.renderShiftHistory();
      this.renderKpis();
      this.renderShift();
      const manage = !!data.permissions?.manage;
      ['m7-register-counter', 'm7-edit-counter', 'm7-deactivate-counter'].forEach((id) => { const el = document.getElementById(id); if (el) el.hidden = !manage; });
      const selectedCounter = data.counters?.find((item) => String(item.id) === String(state.counterId));
      const activeToggle = document.getElementById('m7-deactivate-counter');
      if (activeToggle && selectedCounter) activeToggle.innerHTML = `<i data-lucide="${selectedCounter.is_active ? 'circle-slash' : 'circle-check'}"></i> ${selectedCounter.is_active ? 'Deactivate' : 'Activate'}`;
      if (window.lucide) lucide.createIcons();
    },

    renderCounters() {
      const select = document.getElementById('m7-counter');
      if (!select) return;
      select.innerHTML = (state.payload.counters || []).map((counter) =>
        `<option value="${counter.id}" ${String(counter.id) === String(state.counterId) ? 'selected' : ''}>${escapeHtml(counter.code)} · ${escapeHtml(counter.name)}${counter.is_active ? '' : ' (Inactive)'}</option>`
      ).join('') || '<option value="">No counters registered</option>';
      select.disabled = !(state.payload.counters || []).length;
    },

    renderFilters() {
      const filters = state.payload?.filters || {};
      for (const [id, values, label] of [['m7-category', filters.categories, 'All categories'], ['m7-flavor', filters.flavors, 'All flavours'], ['m7-size', filters.sizes, 'All sizes']]) {
        const select = document.getElementById(id);
        if (!select) continue;
        const current = select.value;
        select.innerHTML = `<option value="">${label}</option>${(values || []).map((value) => `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`).join('')}`;
        select.value = current;
      }
    },

    renderProducts() {
      const grid = document.getElementById('m7-product-grid');
      if (!grid || !state.payload) return;
      const query = document.getElementById('m7-search')?.value?.trim().toLowerCase() || '';
      const category = document.getElementById('m7-category')?.value || '';
      const flavor = document.getElementById('m7-flavor')?.value || '';
      const size = document.getElementById('m7-size')?.value || '';
      const products = (state.payload.products || []).filter((product) =>
        (!query || `${product.name} ${product.code || ''} ${product.flavor} ${product.size} ${product.zone}`.toLowerCase().includes(query))
        && (!category || product.category === category) && (!flavor || product.flavor === flavor) && (!size || product.size === size)
      );
      if (!products.length) {
        grid.innerHTML = `<div class="m7-state">${state.counterId ? 'No matching non-expired frozen stock is available.' : 'Register or select an active counter.'}</div>`;
        return;
      }
      grid.innerHTML = products.map((product) => `
        <button type="button" class="m7-product" onclick="CounterPOS.addProduct(${product.product_id},${product.zone_stock_id})" ${!state.payload.active_shift || state.checkoutKey ? 'disabled' : ''}>
          <span class="m7-product-zone">${escapeHtml(product.zone)}</span>
          <strong>${escapeHtml(product.name)}</strong>
          <span>${escapeHtml(product.flavor)} · ${escapeHtml(product.size)}</span>
          <span class="m7-product-bottom"><b>${money(product.price_per_piece)} / pc</b><em>${product.available_pcs} pcs</em></span>
        </button>`).join('');
    },

    addProduct(productId, zoneId) {
      const product = (state.payload?.products || []).find((item) => item.product_id === productId && item.zone_stock_id === zoneId);
      if (!product || !state.payload?.active_shift || state.checkoutKey) return;
      const line = state.cart.find((item) => item.product_id === productId && item.zone_stock_id === zoneId);
      if (line) line.quantity_units += 1;
      else state.cart.push({ ...product, unit_code: 'PIECE', quantity_units: 1 });
      this.renderCart();
      setFeedback('Product added. Frozen stock is unchanged until checkout.');
    },

    updateLine(index, field, value) {
      if (state.checkoutKey) return;
      const line = state.cart[index];
      if (!line) return;
      if (field === 'unit_code') line.unit_code = value;
      else line.quantity_units = Math.max(1, Math.floor(Number(value) || 1));
      this.renderCart();
    },

    unitPieces(line) {
      if (line.unit_code === 'PACKET') return line.pieces_per_packet;
      if (line.unit_code === 'BOX') return line.pieces_per_packet * line.packets_per_box;
      return 1;
    },

    renderCart() {
      const root = document.getElementById('m7-cart-lines');
      if (!root) return;
      if (!state.cart.length) root.innerHTML = '<div class="m7-state">Choose a product to begin.</div>';
      else root.innerHTML = state.cart.map((line, index) => {
        const pieces = this.unitPieces(line);
        const unitsAvailable = Math.max(1, Math.floor(line.available_pcs / pieces));
        const quantity = Math.min(line.quantity_units, unitsAvailable);
        line.quantity_units = quantity;
        const rate = line.price_per_piece * pieces;
        return `<div class="m7-cart-line">
          <div class="m7-cart-line-title"><div><strong>${escapeHtml(line.name)}</strong><small>${escapeHtml(line.zone)} · ${escapeHtml(line.flavor)} ${escapeHtml(line.size)}</small></div><button type="button" class="btn btn-xs btn-outline" aria-label="Remove ${escapeHtml(line.name)}" ${state.checkoutKey ? 'disabled' : ''} onclick="CounterPOS.removeLine(${index})"><i data-lucide="x"></i></button></div>
          <div class="m7-cart-line-controls"><select class="control" aria-label="Selling unit" ${state.checkoutKey ? 'disabled' : ''} onchange="CounterPOS.updateLine(${index},'unit_code',this.value)"><option value="PIECE" ${line.unit_code === 'PIECE' ? 'selected' : ''}>Piece</option><option value="PACKET" ${line.pieces_per_packet > 0 ? '' : 'disabled'} ${line.unit_code === 'PACKET' ? 'selected' : ''}>Packet (${line.pieces_per_packet} pcs)</option><option value="BOX" ${line.pieces_per_packet * line.packets_per_box > 0 ? '' : 'disabled'} ${line.unit_code === 'BOX' ? 'selected' : ''}>Box (${line.pieces_per_packet * line.packets_per_box} pcs)</option></select><button type="button" class="btn btn-xs btn-outline" aria-label="Decrease quantity" ${state.checkoutKey || quantity <= 1 ? 'disabled' : ''} onclick="CounterPOS.updateLine(${index},'quantity_units',${quantity - 1})"><i data-lucide="minus"></i></button><input class="control num" type="number" min="1" max="${unitsAvailable}" value="${quantity}" aria-label="Quantity" ${state.checkoutKey ? 'disabled' : ''} onchange="CounterPOS.updateLine(${index},'quantity_units',this.value)"><button type="button" class="btn btn-xs btn-outline" aria-label="Increase quantity" ${state.checkoutKey || quantity >= unitsAvailable ? 'disabled' : ''} onclick="CounterPOS.updateLine(${index},'quantity_units',${quantity + 1})"><i data-lucide="plus"></i></button><strong>${money(rate * quantity)}</strong></div>
          <small class="m7-availability">${quantity * pieces} pcs · ${line.available_pcs} available · ${money(rate)} / ${line.unit_code.toLowerCase()}</small>
        </div>`;
      }).join('');
      const subtotal = state.cart.reduce((sum, line) => sum + line.price_per_piece * this.unitPieces(line) * line.quantity_units, 0);
      const discountPercent = Math.min(50, Math.max(0, Number(document.getElementById('m7-discount')?.value) || 0));
      const discountAmount = Math.round(subtotal * discountPercent) / 100;
      const total = Math.max(0, Math.round((subtotal - discountAmount) * 100) / 100);
      document.getElementById('m7-cart-count').textContent = `${state.cart.length} line${state.cart.length === 1 ? '' : 's'}`;
      document.getElementById('m7-subtotal').textContent = money(subtotal);
      document.getElementById('m7-discount-amount').textContent = `−${money(discountAmount)}`;
      document.getElementById('m7-total').textContent = money(total);
      document.getElementById('m7-discount').disabled = !!state.checkoutKey;
      document.getElementById('m7-payment').disabled = !!state.checkoutKey;
      document.getElementById('m7-clear-cart').disabled = !!state.checkoutKey || state.busy;
      document.getElementById('m7-discount-notice').hidden = discountPercent <= 10;
      this.renderPaymentFields(total);
      const checkout = document.getElementById('m7-checkout');
      checkout.disabled = !state.cart.length || !state.payload?.active_shift || !state.payload?.permissions?.sell || state.busy;
      checkout.innerHTML = `<i data-lucide="${state.checkoutKey ? 'rotate-cw' : 'receipt'}"></i> ${state.checkoutKey ? 'Retry same invoice request' : 'Complete & Print Invoice'}`;
      if (window.lucide) lucide.createIcons();
    },

    renderPaymentFields(total = 0) {
      const method = document.getElementById('m7-payment')?.value || 'CASH';
      const fields = document.getElementById('m7-payment-fields');
      if (!fields) return;
      let amount = state.paymentDraft[method];
      if (amount === undefined || amount === '') amount = Number(total).toFixed(2);
      const reference = state.paymentDraft[`${method}_reference`] || '';
      const cash = method === 'CASH';
      fields.innerHTML = `<label class="form-group"><span class="form-label">${cash ? 'Cash received' : 'Collection recorded'}</span><input id="m7-payment-amount" class="control num" type="number" min="0" step="0.01" value="${escapeHtml(amount)}" oninput="CounterPOS.paymentChanged()" ${state.checkoutKey ? 'disabled' : ''} required></label>
        ${cash ? `<div class="m7-change">Change returned <strong id="m7-change">${money(Math.max(0, Number(amount) - total))}</strong></div>` : `<label class="form-group"><span class="form-label">${method} reference (optional)</span><input id="m7-payment-reference" class="control" maxlength="120" value="${escapeHtml(reference)}" oninput="CounterPOS.paymentChanged()" ${state.checkoutKey ? 'disabled' : ''}></label><small class="m7-muted">Collection is recorded manually; no payment gateway verification is claimed.</small>`}`;
      if (cash) {
        document.getElementById('m7-payment-amount').addEventListener('input', () => {
          document.getElementById('m7-change').textContent = money(Math.max(0, Number(document.getElementById('m7-payment-amount').value || 0) - total));
        });
      }
    },

    paymentChanged() {
      const method = document.getElementById('m7-payment')?.value || 'CASH';
      state.paymentDraft[method] = document.getElementById('m7-payment-amount')?.value ?? '';
      const reference = document.getElementById('m7-payment-reference');
      if (reference) state.paymentDraft[`${method}_reference`] = reference.value;
    },

    removeLine(index) { state.cart.splice(index, 1); this.renderCart(); },
    clearCart() { if (state.checkoutKey) return; state.cart = []; state.paymentDraft = {}; document.getElementById('m7-discount').value = '0'; this.renderCart(); setFeedback('Current bill cleared; inventory was not changed.'); },

    async checkout() {
      if (state.busy || !state.cart.length || !state.payload?.active_shift) return;
      if (!state.checkoutBody) {
        this.paymentChanged();
        const method = document.getElementById('m7-payment').value;
        const amount = document.getElementById('m7-payment-amount')?.value;
        if (amount === '' || amount == null) { setFeedback('Enter an amount. Blank is not zero.', true); return; }
        state.checkoutKey ||= idempotencyKey();
        state.checkoutBody = {
          counter_id: Number(state.counterId),
          items: state.cart.map((line) => ({ product_id: line.product_id, frozen_zone_stock_id: line.zone_stock_id, unit_code: line.unit_code, quantity_units: line.quantity_units })),
          discount_percent: Number(document.getElementById('m7-discount').value || 0), payment_method: method,
          amount_received: Number(amount), payment_reference: state.paymentDraft[`${method}_reference`] || null,
          idempotency_key: state.checkoutKey,
        };
      }
      state.busy = true;
      document.getElementById('m7-checkout').disabled = true;
      setFeedback('Completing invoice…');
      try {
        const result = await api('/inventory/pos/checkout', {
          method: 'POST',
          body: JSON.stringify(state.checkoutBody),
        });
        state.checkoutKey = null; state.checkoutBody = null; state.sale = result.sale; state.cart = []; state.paymentDraft = {};
        document.getElementById('m7-discount').value = '0';
        document.getElementById('m7-payment').value = 'CASH';
        this.renderInvoice(result.sale);
        showModal('m7-invoice-modal');
        setFeedback(`Invoice ${result.sale.invoice_number} completed.`);
        try {
          await this.refresh();
          await this.syncInventoryViews();
        } catch (refreshError) {
          setFeedback(`Invoice ${result.sale.invoice_number} completed; inventory refresh failed: ${refreshError.message}`, true);
        }
      } catch (error) {
        if (error.status === 422) { state.checkoutKey = null; state.checkoutBody = null; }
        setFeedback(error.message, true);
      }
      finally { state.busy = false; this.renderCart(); }
    },

    renderInvoice(sale) {
      state.sale = sale;
      const body = document.getElementById('m7-invoice-body');
      const items = (sale.items || []).map((item) => `<tr><td>${escapeHtml(item.product_name)}<small>${escapeHtml(item.flavor_name)} · ${escapeHtml(item.size_name)}</small></td><td>${item.quantity_units} ${escapeHtml(item.unit_code.toLowerCase())}<small>${item.quantity_pcs} pcs</small></td><td>${money(item.unit_price)}</td><td>${money(item.net_amount)}</td></tr>`).join('');
      const returns = (sale.returns || []).map((entry) => `<div class="m7-return-history-row"><strong>${escapeHtml(entry.return_number)}</strong><span>${money(entry.refund_amount)} · ${escapeHtml(entry.refund_method)}</span><small>${escapeHtml(entry.reason)}</small></div>`).join('');
      const refundTotal = (sale.returns || []).reduce((sum, entry) => sum + Number(entry.refund_amount || 0), 0);
      const netAmount = Math.max(0, Number(sale.total_amount || 0) - refundTotal);
      const currentStatus = refundTotal <= 0 ? sale.status : refundTotal + 0.005 >= Number(sale.total_amount) ? 'returned' : 'partially returned';
      body.innerHTML = `<div class="m7-invoice-paper"><div class="m7-invoice-brand"><strong>${escapeHtml(state.payload?.business?.name || 'Business')}</strong><span>Counter tax invoice</span></div><div class="m7-invoice-meta"><div><span>Invoice</span><strong>${escapeHtml(sale.invoice_number)}</strong></div><div><span>Date / time</span><strong>${escapeHtml(sale.sold_at || '')}</strong></div><div><span>Counter</span><strong>${escapeHtml(sale.counter || '')} (${escapeHtml(sale.counter_code || '')})</strong></div><div><span>Operator</span><strong>${escapeHtml(sale.operator_name || '')}</strong></div><div><span>Transaction status</span><strong>${escapeHtml(currentStatus)}</strong></div></div><div class="table-wrap m7-invoice-table-wrap"><table><thead><tr><th>Product</th><th>Quantity</th><th>Unit price</th><th>Net</th></tr></thead><tbody>${items}</tbody></table></div><div class="m7-invoice-totals"><div><span>Subtotal</span><strong>${money(sale.subtotal)}</strong></div><div><span>Discount (${Number(sale.discount_percent).toFixed(2)}%)</span><strong>−${money(sale.discount_amount)}</strong></div><div class="m7-invoice-original-total"><span>Original invoice total</span><strong>${money(sale.total_amount)}</strong></div><div class="m7-invoice-refunds"><span>Refund amount</span><strong>−${money(refundTotal)}</strong></div><div class="m7-invoice-net"><span>Net amount</span><strong>${money(netAmount)}</strong></div><div><span>Payment</span><strong>${escapeHtml(sale.payment_method)}${sale.payment_reference ? ` · ${escapeHtml(sale.payment_reference)}` : ''}</strong></div>${sale.payment_method === 'CASH' ? `<div><span>Cash received / change</span><strong>${money(sale.cash_received)} / ${money(sale.change_given)}</strong></div>` : ''}<div><span>Discount approval</span><strong>${escapeHtml(sale.discount_approval_status)}</strong></div></div>${returns ? `<section class="m7-return-history"><strong>Returns and refunds</strong>${returns}</section>` : ''}</div>`;
      document.getElementById('m7-return-open').hidden = !state.payload?.permissions?.return;
    },

    printInvoice() { if (state.sale?.id) window.open(`/inventory/pos/invoices/${state.sale.id}/print`, '_blank', 'noopener'); },

    async openSale(id) {
      try {
        const result = await api(`/inventory/pos/sales/${id}`);
        this.renderInvoice(result.sale);
        showModal('m7-invoice-modal');
      } catch (error) { setFeedback(error.message, true); }
    },

    openReturn() {
      const sale = state.sale;
      if (!sale) return;
      const rows = sale.items.flatMap((item) => (item.allocations || []).map((allocation) => {
        const remaining = Math.max(0, Number(allocation.qty_pcs) - Number(allocation.returned_pcs || 0));
        return remaining ? `<div class="m7-return-row"><strong>${escapeHtml(item.product_name)} · ${escapeHtml(item.size_name)}</strong><span>${escapeHtml(allocation.batch_number)} · expires ${escapeHtml(allocation.expiry_date || 'not recorded')} · ${remaining} pcs available</span><input class="control num" type="number" min="0" max="${remaining}" value="0" data-return-item="${item.id}" data-return-allocation="${allocation.id}" aria-label="Return quantity from batch ${escapeHtml(allocation.batch_number)}"><label><input type="checkbox" data-quality-allocation="${allocation.id}"> Quality approved for restock</label></div>` : '';
      })).join('');
      document.getElementById('m7-return-lines').innerHTML = rows;
      document.getElementById('m7-refund-method').value = sale.payment_method;
      document.getElementById('m7-return-reason').value = '';
      this.closeModal('m7-invoice-modal');
      showModal('m7-return-modal');
    },

    async submitReturn(event) {
      event.preventDefault();
      if (!state.sale) return;
      const items = [...document.querySelectorAll('[data-return-item]')].map((input) => ({
        sale_item_id: Number(input.dataset.returnItem), sale_allocation_id: Number(input.dataset.returnAllocation), qty_pcs: Number(input.value || 0),
        quality_approved: !!document.querySelector(`[data-quality-allocation="${input.dataset.returnAllocation}"]`)?.checked,
      })).filter((item) => item.qty_pcs > 0);
      if (!items.length) { setFeedback('Enter a return quantity for at least one invoice item.', true); return; }
      state.returnKey ||= idempotencyKey();
      try {
        const result = await api(`/inventory/pos/sales/${state.sale.id}/returns`, { method: 'POST', body: JSON.stringify({
          items, reason: document.getElementById('m7-return-reason').value.trim(), refund_method: document.getElementById('m7-refund-method').value,
          idempotency_key: state.returnKey,
        }) });
        state.returnKey = null;
        this.closeModal('m7-return-modal');
        await this.syncInventoryViews();
        await this.openSale(state.sale.id);
        await this.refresh();
        setFeedback(`${result.message} Refund ${money(result.return.refund_amount)}.`);
      } catch (error) { setFeedback(error.message, true); }
    },

    async approveDiscount(id) {
      try { await api(`/inventory/pos/sales/${id}/discount-approval`, { method: 'POST', body: '{}' }); await this.refresh(); }
      catch (error) { setFeedback(error.message, true); }
    },

    renderHistory() {
      const history = state.payload?.history;
      const body = document.getElementById('m7-history');
      if (!body || !history) return;
      const rows = history.data || [];
      body.innerHTML = rows.length ? rows.map((sale) => `<tr>
        <td><strong>${escapeHtml(sale.invoice_number)}</strong></td><td>${escapeHtml(sale.sold_at || '')}</td>
        <td>${escapeHtml(sale.counter || '')}<small>${escapeHtml(sale.operator_name || '')}</small></td><td>${escapeHtml(sale.payment_method)}</td>
        <td>${money(sale.gross_amount)}</td><td>${money(sale.refunds)}</td><td><strong>${money(sale.net_amount)}</strong></td>
        <td><span class="badge ${sale.display_status === 'returned' || sale.display_status === 'partially returned' ? 'badge-amber' : 'badge-emerald'}">${escapeHtml(sale.display_status)}</span>${sale.discount_approval_status === 'pending' ? '<small>Discount approval pending</small>' : ''}</td>
        <td class="m7-row-actions"><button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.openSale(${sale.id})">View / reprint</button>${sale.discount_approval_status === 'pending' && state.payload.permissions?.approve_discount ? `<button type="button" class="btn btn-xs btn-amber" onclick="CounterPOS.approveDiscount(${sale.id})">Approve discount</button>` : ''}</td>
      </tr>`).join('') : '<tr><td colspan="9" class="m7-state">No sales match these filters.</td></tr>';
      const pagination = document.getElementById('m7-pagination');
      pagination.innerHTML = `<span>${history.total || 0} invoices${history.last_page > 1 ? ` · Page ${history.current_page} of ${history.last_page}` : ''}</span>${history.last_page > 1 ? `<div><button type="button" class="btn btn-xs btn-outline" ${history.current_page <= 1 ? 'disabled' : ''} onclick="CounterPOS.goToPage(${history.current_page - 1})">Previous</button><button type="button" class="btn btn-xs btn-outline" ${history.current_page >= history.last_page ? 'disabled' : ''} onclick="CounterPOS.goToPage(${history.current_page + 1})">Next</button></div>` : ''}`;
    },

    async goToPage(page) { state.page = Math.max(1, Number(page) || 1); await this.refresh(); },

    renderShiftHistory() {
      const body = document.getElementById('m7-shift-history');
      const shifts = state.payload?.shift_history || [];
      if (!body) return;
      body.innerHTML = shifts.length ? shifts.map((shift) => `<tr><td>${escapeHtml(shift.counter_code || '')}</td><td>${escapeHtml(shift.operator_name)}</td><td>${escapeHtml(shift.opened_at || '')}<small>${escapeHtml(shift.closed_at || '')}</small></td><td>${money(shift.expected_cash)} / ${money(shift.cash_counted)}</td><td>${money(shift.cash_variance)}</td><td>${money(shift.expected_upi)} / ${money(shift.upi_counted)}</td><td>${money(shift.upi_variance)}</td><td>${money(shift.expected_card)} / ${money(shift.card_counted)}</td><td>${money(shift.card_variance)}${shift.variance_reason ? `<small>${escapeHtml(shift.variance_reason)}</small>` : ''}</td></tr>`).join('') : '<tr><td colspan="9" class="m7-state">No completed shifts recorded.</td></tr>';
    },

    renderKpis() {
      const k = state.payload?.kpis || {};
      document.getElementById('m7-kpi-counters').textContent = k.active_counters ?? 0;
      document.getElementById('m7-kpi-gross').textContent = money(k.gross_sales);
      document.getElementById('m7-kpi-discounts').textContent = `Discounts ${money(k.discounts)}`;
      document.getElementById('m7-kpi-net').textContent = money(k.net_sales);
      document.getElementById('m7-kpi-refunds').textContent = `Refunds ${money(k.refunds)}`;
      document.getElementById('m7-kpi-units').textContent = `${k.units_sold ?? 0} pcs`;
      document.getElementById('m7-kpi-returned-units').textContent = `Returned ${k.units_returned ?? 0} pcs`;
      document.getElementById('m7-kpi-profit').textContent = money(k.gross_profit);
      document.getElementById('m7-kpi-cogs').textContent = `COGS ${money(k.cogs)}`;
    },

    renderShift() {
      const shift = state.payload?.active_shift;
      const canSell = !!state.payload?.permissions?.sell;
      const counter = (state.payload?.counters || []).find((item) => String(item.id) === String(state.counterId));
      const active = !!shift;
      document.getElementById('m7-shift-state').textContent = active ? `Register open · ${shift.operator_name}` : 'No active register';
      document.getElementById('m7-shift-open').hidden = !canSell || active || !counter?.is_active;
      document.getElementById('m7-shift-close').hidden = !active || !state.payload?.permissions?.close_shift;
      this.renderProducts();
      this.renderCart();
    },

    async selectCounter(id) { state.counterId = id || null; state.page = 1; state.cart = []; await this.refresh(); },

    openCounterForm() {
      document.getElementById('m7-counter-id').value = '';
      document.getElementById('m7-counter-title').textContent = 'Register Counter';
      document.getElementById('m7-counter-save').textContent = 'Register Counter';
      document.getElementById('m7-code').value = '';
      document.getElementById('m7-name').value = '';
      document.getElementById('m7-operator').value = '';
      document.getElementById('m7-location').value = '';
      this.renderWarehouseSelect();
      showModal('m7-counter-modal');
    },

    editCounter() {
      const counter = state.payload?.counters?.find((item) => String(item.id) === String(state.counterId));
      if (!counter) { setFeedback('Select a counter to edit.', true); return; }
      document.getElementById('m7-counter-id').value = counter.id;
      document.getElementById('m7-counter-title').textContent = 'Edit Counter';
      document.getElementById('m7-counter-save').textContent = 'Save Changes';
      document.getElementById('m7-code').value = counter.code;
      document.getElementById('m7-name').value = counter.name;
      document.getElementById('m7-operator').value = counter.operator_name;
      document.getElementById('m7-location').value = counter.location || '';
      this.renderWarehouseSelect(counter.warehouse_id);
      showModal('m7-counter-modal');
    },

    renderWarehouseSelect(selected = null) {
      const select = document.getElementById('m7-warehouse');
      select.innerHTML = (state.payload?.warehouses || []).map((warehouse) => `<option value="${warehouse.id}" ${String(warehouse.id) === String(selected) ? 'selected' : ''}>${escapeHtml(warehouse.name)}</option>`).join('');
    },

    async saveCounter(event) {
      event.preventDefault();
      const id = document.getElementById('m7-counter-id').value;
      const body = {
        code: document.getElementById('m7-code').value.trim(), name: document.getElementById('m7-name').value.trim(),
        operator_name: document.getElementById('m7-operator').value.trim(), warehouse_id: Number(document.getElementById('m7-warehouse').value),
        location: document.getElementById('m7-location').value.trim() || null,
      };
      try {
        const result = await api(id ? `/inventory/pos/counters/${id}` : '/inventory/pos/counters', { method: id ? 'PUT' : 'POST', body: JSON.stringify(body) });
        state.counterId = String(result.counter.id);
        this.closeModal('m7-counter-modal'); await this.refresh(); setFeedback(result.message);
      } catch (error) { setFeedback(error.message, true); }
    },

    async toggleCounterActive() {
      const counter = state.payload?.counters?.find((item) => String(item.id) === String(state.counterId));
      if (!counter || !window.confirm(`${counter.is_active ? 'Deactivate' : 'Activate'} ${counter.code}?`)) return;
      try {
        const result = counter.is_active
          ? await api(`/inventory/pos/counters/${counter.id}`, { method: 'DELETE' })
          : await api(`/inventory/pos/counters/${counter.id}/activate`, { method: 'POST', body: '{}' });
        await this.refresh(); setFeedback(result.message);
      }
      catch (error) { setFeedback(error.message, true); }
    },

    openShiftForm() {
      document.getElementById('m7-shift-title').textContent = 'Open Register';
      this.setShiftFormMode('open');
      document.getElementById('m7-shift-submit').textContent = 'Open Register';
      const counter = state.payload?.counters?.find((item) => String(item.id) === String(state.counterId));
      document.getElementById('m7-shift-operator').value = counter?.operator_name || '';
      document.getElementById('m7-opening-cash').value = '0';
      state.shiftMode = 'open'; showModal('m7-shift-modal');
    },

    openCloseShiftForm() {
      document.getElementById('m7-shift-title').textContent = 'Close Register';
      this.setShiftFormMode('close');
      document.getElementById('m7-shift-submit').textContent = 'Confirm Register Close';
      for (const id of ['m7-cash-counted', 'm7-upi-counted', 'm7-card-counted', 'm7-variance-reason']) document.getElementById(id).value = '';
      this.previewCloseShift();
      state.shiftMode = 'close'; showModal('m7-shift-modal');
    },

    setShiftFormMode(mode) {
      const activeId = mode === 'open' ? 'm7-shift-open-fields' : 'm7-shift-close-fields';
      for (const id of ['m7-shift-open-fields', 'm7-shift-close-fields']) {
        const container = document.getElementById(id);
        const active = id === activeId;
        container.hidden = !active;
        container.querySelectorAll('input,select,textarea').forEach((control) => {
          control.disabled = !active;
          if (control.id.startsWith('m7-cash-counted') || control.id.startsWith('m7-upi-counted') || control.id.startsWith('m7-card-counted')) {
            control.required = active;
          }
        });
      }
    },

    previewCloseShift() {
      const shift = state.payload?.active_shift;
      const preview = document.getElementById('m7-close-preview');
      if (!shift || !preview) return;
      const values = [['Cash', 'm7-cash-counted', 'expected_cash'], ['UPI', 'm7-upi-counted', 'expected_upi'], ['Card', 'm7-card-counted', 'expected_card']];
      preview.textContent = values.map(([label, inputId, expectedKey]) => {
        const input = document.getElementById(inputId)?.value;
        const expected = Number(shift[expectedKey] || 0);
        return `${label}: expected ${money(expected)}, counted ${input === '' || input == null ? '—' : money(input)}, variance ${input === '' || input == null ? '—' : money(Number(input) - expected)}`;
      }).join(' · ');
    },

    async submitShift(event) {
      event.preventDefault();
      try {
        if (state.shiftMode === 'open') {
          await api('/inventory/pos/shifts/open', { method: 'POST', body: JSON.stringify({
            counter_id: Number(state.counterId), operator_name: document.getElementById('m7-shift-operator').value.trim(),
            opening_cash: Number(document.getElementById('m7-opening-cash').value), idempotency_key: idempotencyKey(),
          }) });
        } else {
          const counts = ['m7-cash-counted', 'm7-upi-counted', 'm7-card-counted'];
          if (counts.some((id) => document.getElementById(id).value === '')) { setFeedback('Enter all three counted collections. Blank is not zero.', true); return; }
          const result = await api('/inventory/pos/shifts/close', { method: 'POST', body: JSON.stringify({
            shift_id: state.payload.active_shift.id, cash_counted: Number(document.getElementById(counts[0]).value),
            upi_counted: Number(document.getElementById(counts[1]).value), card_counted: Number(document.getElementById(counts[2]).value),
            variance_reason: document.getElementById('m7-variance-reason').value.trim() || null, idempotency_key: idempotencyKey(),
          }) });
          document.getElementById('m7-close-preview').textContent = `Expected cash ${money(result.shift.expected_cash)} · UPI ${money(result.shift.expected_upi)} · Card ${money(result.shift.expected_card)}. Variances ${money(result.shift.cash_variance)} / ${money(result.shift.upi_variance)} / ${money(result.shift.card_variance)}.`;
        }
        this.closeModal('m7-shift-modal'); await this.refresh(); setFeedback(state.shiftMode === 'open' ? 'Register opened.' : 'Register closed.');
      } catch (error) { setFeedback(error.message, true); }
    },

    closeModal(id) {
      const modal = document.getElementById(id);
      if (!modal) return;
      modal.classList.remove('open', 'show');
      modal.style.display = 'none';
      const dialog = modal.querySelector('.m7-dialog');
      if (dialog) dialog.style.display = 'none';
    },
  };

  window.CounterPOS = CounterPOS;
  if (document.getElementById('view-mod7') && !document.getElementById('view-mod7').classList.contains('hidden')) CounterPOS.boot();
})();
