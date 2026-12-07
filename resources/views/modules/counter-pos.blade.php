<section id="view-mod7" class="module-section hidden m7-pos" style="display:flex;flex-direction:column;gap:14px;">
  <div class="m7-kpis">
    <article class="kpi-card"><div class="kpi-top"><span class="kpi-label">Active counters</span><span class="badge badge-sky">Live</span></div><div class="kpi-value num" id="m7-kpi-counters">0</div></article>
    <article class="kpi-card"><div class="kpi-top"><span class="kpi-label">Gross sales today</span><span class="badge badge-emerald">Before discount</span></div><div class="kpi-value num" id="m7-kpi-gross">₹0.00</div><div class="kpi-foot num" id="m7-kpi-discounts">Discounts ₹0.00</div></article>
    <article class="kpi-card"><div class="kpi-top"><span class="kpi-label">Refunds / net sales</span><span class="badge badge-amber">Reconciliation</span></div><div class="kpi-value num" id="m7-kpi-net">₹0.00</div><div class="kpi-foot num" id="m7-kpi-refunds">Refunds ₹0.00</div></article>
    <article class="kpi-card"><div class="kpi-top"><span class="kpi-label">Units sold today</span><span class="badge badge-slate">Gross</span></div><div class="kpi-value num" id="m7-kpi-units">0 pcs</div><div class="kpi-foot num" id="m7-kpi-returned-units">Returned 0 pcs</div></article>
    <article class="kpi-card"><div class="kpi-top"><span class="kpi-label">Gross profit</span><span class="badge badge-emerald">Historical cost</span></div><div class="kpi-value num" id="m7-kpi-profit">₹0.00</div><div class="kpi-foot num" id="m7-kpi-cogs">COGS ₹0.00</div></article>
  </div>

  <div class="card">
    <div class="card-header m7-header">
      <div><div class="card-title"><i data-lucide="store" style="width:16px;height:16px;color:var(--emerald-600);"></i> Counter Direct POS</div><div class="card-desc">Live frozen stock · FEFO issue · cashier shift reconciliation</div></div>
      <div class="m7-counter-actions">
        <select id="m7-counter" class="control" aria-label="Select counter" onchange="CounterPOS.selectCounter(this.value)"><option value="">Loading counters…</option></select>
        <button type="button" class="btn btn-sm btn-outline" id="m7-register-counter" onclick="CounterPOS.openCounterForm()" hidden><i data-lucide="plus"></i> Register Counter</button>
        <button type="button" class="btn btn-sm btn-outline" id="m7-edit-counter" onclick="CounterPOS.editCounter()" hidden><i data-lucide="pencil"></i> Edit</button>
        <button type="button" class="btn btn-sm btn-danger-outline" id="m7-deactivate-counter" onclick="CounterPOS.toggleCounterActive()" hidden><i data-lucide="circle-slash"></i> Deactivate</button>
        <button type="button" class="btn btn-sm btn-sky" id="m7-shift-open" onclick="CounterPOS.openShiftForm()" hidden><i data-lucide="play"></i> Open Register</button>
        <button type="button" class="btn btn-sm btn-dark" id="m7-shift-close" onclick="CounterPOS.openCloseShiftForm()" hidden><i data-lucide="lock-keyhole"></i> Close Register</button>
        <span class="badge badge-slate" id="m7-shift-state">No active register</span>
      </div>
    </div>
    <div class="m7-terminal">
      <div class="m7-products-panel">
        <div class="m7-filter-row">
          <label class="m7-search"><i data-lucide="search"></i><input id="m7-search" class="control" type="search" placeholder="Search product or code" oninput="CounterPOS.renderProducts()"></label>
          <select id="m7-category" class="control" onchange="CounterPOS.renderProducts()"><option value="">All categories</option></select>
          <select id="m7-flavor" class="control" onchange="CounterPOS.renderProducts()"><option value="">All flavours</option></select>
          <select id="m7-size" class="control" onchange="CounterPOS.renderProducts()"><option value="">All sizes</option></select>
        </div>
        <div id="m7-product-grid" class="m7-product-grid"><div class="m7-state">Loading inventory…</div></div>
      </div>
      <aside class="m7-bill-panel">
        <div class="m7-bill-heading"><div><strong>Current bill</strong><span id="m7-cart-count">0 items</span></div><button type="button" class="btn btn-xs btn-outline" id="m7-clear-cart" onclick="CounterPOS.clearCart()" title="Clear current bill"><i data-lucide="trash-2"></i></button></div>
        <div id="m7-cart-lines" class="m7-cart-lines"><div class="m7-state">Choose a product to begin.</div></div>
        <div class="m7-bill-summary">
          <div><span>Subtotal</span><strong id="m7-subtotal">₹0.00</strong></div>
          <div class="m7-discount-row"><label for="m7-discount">Discount %</label><input id="m7-discount" class="control num" type="number" min="0" max="50" step="0.01" value="0" oninput="CounterPOS.renderCart()"><strong id="m7-discount-amount">−₹0.00</strong></div>
          <div class="m7-payable"><span>Amount payable</span><strong id="m7-total">₹0.00</strong></div>
          <label class="form-label" for="m7-payment">Payment method</label>
          <select id="m7-payment" class="control" onchange="CounterPOS.renderPaymentFields()"><option value="CASH">Cash</option><option value="UPI">UPI</option><option value="CARD">Card</option></select>
          <div id="m7-payment-fields"></div>
          <div id="m7-discount-notice" class="callout callout-amber" hidden>Discount over 10% will require management approval after checkout.</div>
          <button type="button" class="btn btn-success m7-checkout" id="m7-checkout" onclick="CounterPOS.checkout()" disabled><i data-lucide="receipt"></i> Complete &amp; Print Invoice</button>
          <div id="m7-feedback" class="m7-feedback" aria-live="polite"></div>
        </div>
      </aside>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div><div class="card-title">Sales history &amp; returns</div><div class="card-desc">Gross bill values, refunds, and current net sales are shown separately.</div></div></div>
    <div class="m7-filter-row m7-history-filters">
      <label class="m7-filter"><span>From</span><input id="m7-from" type="date" class="control" onchange="CounterPOS.refresh()"></label>
      <label class="m7-filter"><span>To</span><input id="m7-to" type="date" class="control" onchange="CounterPOS.refresh()"></label>
      <select id="m7-history-payment" class="control" onchange="CounterPOS.refresh()"><option value="">All methods</option><option value="CASH">Cash</option><option value="UPI">UPI</option><option value="CARD">Card</option></select>
      <select id="m7-history-status" class="control" onchange="CounterPOS.refresh()"><option value="">All statuses</option><option value="completed">Completed</option><option value="partial">Partially returned</option><option value="returned">Fully returned</option></select>
      <input id="m7-history-search" class="control" type="search" placeholder="Invoice reference" onkeydown="if(event.key==='Enter')CounterPOS.refresh()">
      <button type="button" class="btn btn-sm btn-outline" onclick="CounterPOS.refresh()"><i data-lucide="search"></i> Search</button>
    </div>
    <div class="table-wrap m7-history-wrap"><table><thead><tr><th>Invoice</th><th>Time</th><th>Counter / Operator</th><th>Payment</th><th>Gross</th><th>Refunds</th><th>Net</th><th>Status</th><th>Actions</th></tr></thead><tbody id="m7-history"><tr><td colspan="9" class="m7-state">Loading sales…</td></tr></tbody></table></div>
    <div class="m7-pagination" id="m7-pagination"></div>
  </div>

  <div class="card">
    <div class="card-header"><div><div class="card-title">Completed register shifts</div><div class="card-desc">Expected and counted cash, UPI and card collections with separate variances.</div></div></div>
    <div class="table-wrap m7-history-wrap"><table><thead><tr><th>Counter</th><th>Operator</th><th>Opened / closed</th><th>Cash expected / counted</th><th>Cash variance</th><th>UPI expected / counted</th><th>UPI variance</th><th>Card expected / counted</th><th>Card variance</th></tr></thead><tbody id="m7-shift-history"><tr><td colspan="9" class="m7-state">Loading register history…</td></tr></tbody></table></div>
  </div>

  <div id="m7-counter-modal" class="modal-backdrop"><div class="modal-box m7-dialog" role="dialog" aria-modal="true" aria-labelledby="m7-counter-title">
    <div class="card-header"><div class="card-title" id="m7-counter-title">Register Counter</div><button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.closeModal('m7-counter-modal')" aria-label="Close"><i data-lucide="x"></i></button></div>
    <form class="card-body m7-form" onsubmit="CounterPOS.saveCounter(event)">
      <input id="m7-counter-id" type="hidden">
      <label class="form-group"><span class="form-label">Counter code</span><input id="m7-code" class="control" required maxlength="40" pattern="[A-Za-z0-9_-]+"></label>
      <label class="form-group"><span class="form-label">Counter name</span><input id="m7-name" class="control" required maxlength="120"></label>
      <label class="form-group"><span class="form-label">Assigned operator</span><input id="m7-operator" class="control" required maxlength="120"></label>
      <label class="form-group"><span class="form-label">Warehouse</span><select id="m7-warehouse" class="control" required></select></label>
      <label class="form-group"><span class="form-label">Location</span><input id="m7-location" class="control" maxlength="180"></label>
      <div class="m7-dialog-actions"><button type="button" class="btn btn-outline" onclick="CounterPOS.closeModal('m7-counter-modal')">Cancel</button><button type="submit" class="btn btn-primary" id="m7-counter-save">Save Counter</button></div>
    </form>
  </div></div>

  <div id="m7-shift-modal" class="modal-backdrop"><div class="modal-box m7-dialog" role="dialog" aria-modal="true" aria-labelledby="m7-shift-title">
    <div class="card-header"><div class="card-title" id="m7-shift-title">Open Register</div><button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.closeModal('m7-shift-modal')" aria-label="Close"><i data-lucide="x"></i></button></div>
    <form id="m7-shift-form" class="card-body m7-form" onsubmit="CounterPOS.submitShift(event)">
      <div id="m7-shift-open-fields"><label class="form-group"><span class="form-label">Operator</span><input id="m7-shift-operator" class="control" required maxlength="120"></label><label class="form-group"><span class="form-label">Opening cash float</span><input id="m7-opening-cash" class="control num" type="number" min="0" step="0.01" value="0" required></label></div>
      <div id="m7-shift-close-fields" hidden><p>Enter counted collections. A blank field is not treated as zero.</p><div id="m7-close-preview" class="m7-state"></div><label class="form-group"><span class="form-label">Cash counted</span><input id="m7-cash-counted" class="control num" type="number" min="0" step="0.01" oninput="CounterPOS.previewCloseShift()"></label><label class="form-group"><span class="form-label">UPI collection counted</span><input id="m7-upi-counted" class="control num" type="number" min="0" step="0.01" oninput="CounterPOS.previewCloseShift()"></label><label class="form-group"><span class="form-label">Card collection counted</span><input id="m7-card-counted" class="control num" type="number" min="0" step="0.01" oninput="CounterPOS.previewCloseShift()"></label><label class="form-group"><span class="form-label">Variance reason</span><textarea id="m7-variance-reason" class="control" rows="2" maxlength="500"></textarea></label></div>
      <div class="m7-dialog-actions"><button type="button" class="btn btn-outline" onclick="CounterPOS.closeModal('m7-shift-modal')">Cancel</button><button type="submit" class="btn btn-primary" id="m7-shift-submit">Open Register</button></div>
    </form>
  </div></div>

  <div id="m7-invoice-modal" class="modal-backdrop"><div class="modal-box m7-dialog m7-invoice-dialog" role="dialog" aria-modal="true" aria-labelledby="m7-invoice-title">
    <div class="card-header"><div class="card-title" id="m7-invoice-title">Invoice</div><div><button type="button" class="btn btn-sm btn-outline" onclick="CounterPOS.printInvoice()"><i data-lucide="printer"></i> Print</button><button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.closeModal('m7-invoice-modal')" aria-label="Close"><i data-lucide="x"></i></button></div></div>
    <div class="card-body" id="m7-invoice-body"></div>
    <div class="m7-dialog-actions"><button type="button" class="btn btn-outline" onclick="CounterPOS.closeModal('m7-invoice-modal')">Done</button><button type="button" class="btn btn-danger-outline" id="m7-return-open" onclick="CounterPOS.openReturn()" hidden><i data-lucide="corner-up-left"></i> Return items</button></div>
  </div></div>

  <div id="m7-return-modal" class="modal-backdrop"><div class="modal-box m7-dialog" role="dialog" aria-modal="true" aria-labelledby="m7-return-title">
    <div class="card-header"><div class="card-title" id="m7-return-title">Process invoice return</div><button type="button" class="btn btn-xs btn-outline" onclick="CounterPOS.closeModal('m7-return-modal')" aria-label="Close"><i data-lucide="x"></i></button></div>
    <form class="card-body m7-form" onsubmit="CounterPOS.submitReturn(event)">
      <div id="m7-return-lines"></div>
      <label class="form-group"><span class="form-label">Reason</span><textarea id="m7-return-reason" class="control" rows="2" maxlength="500" required></textarea></label>
      <label class="form-group"><span class="form-label">Refund method</span><select id="m7-refund-method" class="control"><option value="CASH">Cash</option><option value="UPI">UPI</option><option value="CARD">Card</option></select></label>
      <div class="m7-dialog-actions"><button type="button" class="btn btn-outline" onclick="CounterPOS.closeModal('m7-return-modal')">Cancel</button><button type="submit" class="btn btn-danger-outline">Record Refund</button></div>
    </form>
  </div></div>
</section>
