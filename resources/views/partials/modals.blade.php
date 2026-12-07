<!-- =======================================================================
       MODALS FOR CROSS-MODULE ACTIONS
       ======================================================================= -->
  <div id="supplier-pay-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Pay Supplier Invoice (Double-Entry)</div><button class="btn btn-xs btn-outline" onclick="closeModal('supplier-pay-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleSupplierPayment(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Select Supplier</label><select id="sp-pay-name" class="control"><option value="">Loading suppliers…</option></select></div>
        <div class="form-group"><label class="form-label">Payment Amount (₹)</label><input type="number" id="sp-pay-amt" class="control num" min="1" value="15000" required /></div>
        <div class="form-group"><label class="form-label">Pay From Account</label><select id="sp-pay-acc" class="control"><option value="HDFC Current Bank">HDFC Current Bank</option><option value="Cash-in-Hand">Cash-in-Hand</option></select></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('supplier-pay-modal')">Cancel</button><button type="submit" class="btn btn-indigo">Post Payment</button></div>
      </form>
    </div>
  </div>

  <div id="liquid-transfer-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Liquid Stock Transfer / Adjustment</div><button class="btn btn-xs btn-outline" onclick="closeModal('liquid-transfer-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleLiquidTransfer(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <input type="hidden" id="liq-tr-idempotency" value="">
        <div class="form-group"><label class="form-label">Action Type</label><select id="liq-tr-type" class="control"><option value="TRANSFER">Warehouse Transfer</option><option value="ADJUST">Leakage / Spoilage Write-off</option></select></div>
        <div class="form-group"><label class="form-label">Source Batch</label><select id="liq-tr-source" class="control"></select></div>
        <div class="form-group"><label class="form-label">Destination Warehouse</label><select id="liq-tr-dest" class="control"><option value="">Select warehouse</option></select></div>
        <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="liq-tr-qty" class="control num" min="1" value="" required /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('liquid-transfer-modal')">Cancel</button><button type="submit" id="liq-tr-confirm" class="btn btn-primary">Confirm</button></div>
      </form>
    </div>
  </div>

  <div id="register-freezer-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Register New Freezer</div><button class="btn btn-xs btn-outline" onclick="closeModal('register-freezer-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleRegisterFreezer(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="callout callout-sky" style="font-size:12px;">Use exact codes <strong>DEEP FREEZE 1</strong> (40 ML), <strong>DEEP FREEZE 2</strong> (80 ML), or <strong>UN-FREEZE</strong> (Family Pack ambient). Capacity boxes × 432 = capacity pcs.</div>
        <div class="form-group"><label class="form-label">Freezer ID</label><input type="text" id="reg-frz-id" class="control num" placeholder="DEEP FREEZE 2" required /></div>
        <div class="form-group"><label class="form-label">Dedicated SKU Zone</label><select id="reg-frz-loc" class="control"><option value="40 ML Dedicated Zone">40 ML Dedicated Zone</option><option value="80 ML Dedicated Zone">80 ML Dedicated Zone</option><option value="Family Pack Ambient / UN-FREEZE">Family Pack Ambient / UN-FREEZE</option><option value="Multi-Flavour Reserve">Multi-Flavour Reserve</option></select></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Capacity (Boxes)</label><input type="number" id="reg-frz-boxes" class="control num" min="1" value="15" required /></div>
          <div class="form-group"><label class="form-label">Target Temp (°C)</label><input type="number" id="reg-frz-temp" class="control num" value="-20" required /></div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('register-freezer-modal')">Cancel</button><button type="submit" class="btn btn-primary" id="reg-frz-submit">Save</button></div>
      </form>
    </div>
  </div>

  <div id="log-temp-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Manual Temperature Entry</div><button class="btn btn-xs btn-outline" onclick="closeModal('log-temp-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleLogTemp(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <input type="hidden" id="log-temp-freezer-id" />
        <div class="callout callout-sky" id="log-temp-info" style="font-size:12px;">Operator-entered reading — not a live sensor feed.</div>
        <div class="form-group"><label class="form-label">Observed Temp (°C)</label><input type="number" id="log-temp-c" class="control num" step="0.1" min="-40" max="10" value="-20" required /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('log-temp-modal')">Cancel</button><button type="submit" class="btn btn-primary">Save Manual Reading</button></div>
      </form>
    </div>
  </div>

  <div id="complete-freezing-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Complete Freezing Batch</div><button class="btn btn-xs btn-outline" onclick="closeModal('complete-freezing-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCompleteFreezing(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <input type="hidden" id="comp-frz-id" />
        <div class="callout callout-sky" id="comp-frz-info"></div>
        <div class="form-group"><label class="form-label">Melted / Damaged Pieces During Freezing</label><input type="number" id="comp-frz-loss" class="control num" min="0" value="0" required /></div>
        <p style="font-size:12px;color:var(--text-muted);margin:0;">Accepted frozen qty = issued qty − melted/damaged. Only accepted pcs post to Frozen Warehouse.</p>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('complete-freezing-modal')">Cancel</button><button type="submit" class="btn btn-success" id="comp-frz-submit">Mark Ready &amp; Credit Freezer Live Stock</button></div>
      </form>
    </div>
  </div>

  <div id="frozen-dispatch-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Frozen Stock Allocation &amp; Write-off</div><button class="btn btn-xs btn-outline" onclick="closeModal('frozen-dispatch-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleFrozenDispatch(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group">
          <label class="form-label">Action Type</label>
          <select id="frz-disp-type" class="control" onchange="toggleFrozenDispFields()">
            <option value="FRANCHISE">Allocate to Franchise Partner (Module 8)</option>
            <option value="MELT">Melted / Damaged / Expired Write-off</option>
          </select>
        </div>
        <div class="form-group"><label class="form-label">Select SKU from Freezer Zone</label><select id="frz-disp-batch" class="control"></select></div>
        <div class="form-group" id="frz-disp-fran-grp"><label class="form-label">Target Franchise Outlet</label><select id="frz-disp-fran" class="control"></select></div>
        <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="frz-disp-qty" class="control num" min="1" value="72" required /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('frozen-dispatch-modal')">Cancel</button><button type="submit" id="frz-disp-confirm" class="btn btn-indigo">Confirm</button></div>
      </form>
    </div>
  </div>

  <div id="register-franchise-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Register Franchise Partner &amp; KYC</div><button class="btn btn-xs btn-outline" onclick="closeModal('register-franchise-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleRegisterFranchise(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Outlet &amp; Partner Name</label><input type="text" id="rf-name" class="control" placeholder="Durgapur Chill Hub (Rohan Roy)" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">GST / KYC ID</label><input type="text" id="rf-kyc" class="control num" value="19AABCU9603R1ZM" required /></div>
          <div class="form-group"><label class="form-label">Agreement Valid Till</label><input type="date" id="rf-valid" class="control" value="2028-12-31" required /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Revenue Share Model</label><select id="rf-model" class="control"><option value="PCT_TURNOVER">% of Turnover</option><option value="PER_PIECE">Per-Piece Commission</option><option value="FIXED_FEE">Fixed Monthly Fee</option><option value="CUSTOM_HYBRID">Custom Hybrid</option></select></div>
          <div class="form-group"><label class="form-label">Rate (% or ₹)</label><input type="number" id="rf-rate" class="control num" step="0.1" value="18" required /></div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('register-franchise-modal')">Cancel</button><button type="submit" class="btn btn-success">Register Partner</button></div>
      </form>
    </div>
  </div>

  <div id="add-emp-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Onboard New Employee (Module 11)</div><button class="btn btn-xs btn-outline" onclick="closeModal('add-emp-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleAddEmployee(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Employee Name</label><input type="text" id="emp-new-name" class="control" placeholder="Suman Ghosh" required /></div>
          <div class="form-group"><label class="form-label">Designation</label><input type="text" id="emp-new-desig" class="control" placeholder="Cart Sales Executive" required /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Department</label><select id="emp-new-dept" class="control"><option value="Field Sales">Field Sales</option><option value="Cold Chain & Operations">Cold Chain &amp; Operations</option><option value="Accounts & Admin">Accounts &amp; Admin</option></select></div>
          <div class="form-group"><label class="form-label">Monthly Base Salary (₹)</label><input type="number" id="emp-new-sal" class="control num" min="1000" value="14000" required /></div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('add-emp-modal')">Cancel</button><button type="submit" class="btn btn-primary">Save Employee</button></div>
      </form>
    </div>
  </div>

  <div id="emp-advance-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Issue Employee Salary Advance</div><button class="btn btn-xs btn-outline" onclick="closeModal('emp-advance-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleIssueAdvance(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Select Employee</label><select id="adv-emp-select" class="control"></select></div>
        <div class="form-group"><label class="form-label">Advance Amount (₹)</label><input type="number" id="adv-amount" class="control num" min="100" value="2000" required /></div>
        <div class="form-group"><label class="form-label">Pay From</label><select id="adv-pay-acc" class="control"><option value="Cash-in-Hand">Cash-in-Hand</option><option value="HDFC Current Bank">HDFC Current Bank</option></select></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('emp-advance-modal')">Cancel</button><button type="submit" class="btn btn-amber">Issue Advance</button></div>
      </form>
    </div>
  </div>

  <div id="register-cart-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title" id="register-cart-title">Register Cart / Vehicle (VID)</div><button class="btn btn-xs btn-outline" onclick="closeModal('register-cart-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleRegisterCart(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Unique VID</label><input type="text" id="cart-vid" class="control" placeholder="SPV-KOL-IP001" required maxlength="40" /></div>
          <div class="form-group"><label class="form-label">Cart Name</label><input type="text" id="cart-name" class="control" placeholder="Heritage Route Cart" required /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Operator / Vendor Name</label><input type="text" id="cart-operator" class="control" placeholder="Subhadip Handel" required /></div>
          <div class="form-group"><label class="form-label">Contact Phone</label><input type="text" id="cart-phone" class="control" placeholder="98XXXXXXXX" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Route Zone</label><input type="text" id="cart-route" class="control" placeholder="Heritage" /></div>
          <div class="form-group"><label class="form-label">Capacity (pcs)</label><input type="number" id="cart-capacity" class="control num" min="36" value="432" required /></div>
        </div>
        <div class="form-group"><label class="form-label">Warehouse</label><select id="cart-warehouse" class="control" required></select></div>
        <input type="hidden" id="cart-edit-id" />
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('register-cart-modal')">Cancel</button><button type="submit" id="cart-reg-confirm" class="btn btn-primary">Register Cart</button></div>
      </form>
    </div>
  </div>

  <div id="cart-allocate-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Allocate Frozen Stock to Cart</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-allocate-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCartAllocate(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Destination Cart (VID)</label><select id="alloc-cart-id" class="control" required></select></div>
        <div class="form-group"><label class="form-label">Source Frozen Zone SKU</label><select id="alloc-zone-id" class="control" required></select></div>
        <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="alloc-qty" class="control num" min="1" value="432" required /></div>
        <div class="form-group"><label class="form-label">Remarks</label><input type="text" id="alloc-notes" class="control" placeholder="Morning dispatch allocation" /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-allocate-modal')">Cancel</button><button type="submit" id="alloc-confirm" class="btn btn-amber">Confirm Allocation</button></div>
      </form>
    </div>
  </div>

  <div id="cart-shift-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Open Cart Operating Shift</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-shift-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleOpenCartShift(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Cart</label><select id="shift-cart-id" class="control" required></select></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Shift Date</label><input type="date" id="shift-date" class="control" required /></div>
          <div class="form-group"><label class="form-label">Shift</label><select id="shift-type" class="control"><option value="MORNING">MORNING</option><option value="EVENING">EVENING</option></select></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Operator</label><input type="text" id="shift-operator" class="control" required /></div>
          <div class="form-group"><label class="form-label">Opening Cash Float (₹)</label><input type="number" id="shift-opening-cash" class="control num" min="0" value="0" step="0.01" /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Route Zone</label><input type="text" id="shift-route" class="control" /></div>
          <div class="form-group"><label class="form-label">Dispatch Time</label><input type="text" id="shift-time" class="control" placeholder="08:30" value="08:30" /></div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-shift-modal')">Cancel</button><button type="submit" id="shift-open-confirm" class="btn btn-sky">Open Shift</button></div>
      </form>
    </div>
  </div>

  <div id="cart-sale-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Record Field Sale</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-sale-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCartSale(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Cart Stock Layer</label><select id="sale-layer-id" class="control" required></select></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="sale-qty" class="control num" min="1" value="36" required /></div>
          <div class="form-group"><label class="form-label">Selling Price (₹/pc)</label><input type="number" id="sale-price" class="control num" min="0.01" step="0.01" required /></div>
        </div>
        <div class="form-group"><label class="form-label">Payment Mode</label><select id="sale-pay-mode" class="control"><option value="CASH">Cash</option><option value="UPI">UPI</option><option value="OTHER">Other</option></select></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-sale-modal')">Cancel</button><button type="submit" id="sale-confirm" class="btn btn-emerald">Confirm Sale</button></div>
      </form>
    </div>
  </div>

  <div id="cart-return-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Return Eligible Stock to Warehouse</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-return-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCartReturn(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Cart Stock Layer</label><select id="return-layer-id" class="control" required></select></div>
        <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="return-qty" class="control num" min="1" required /></div>
        <div class="form-group"><label class="form-label"><input type="checkbox" id="return-quality-ok" checked /> Quality approved for frozen restock</label></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-return-modal')">Cancel</button><button type="submit" id="return-confirm" class="btn btn-primary">Confirm Return</button></div>
      </form>
    </div>
  </div>

  <div id="cart-loss-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Record Cart Loss (Melt / Damage / Missing)</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-loss-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCartLoss(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Cart Stock Layer</label><select id="loss-layer-id" class="control" required></select></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Loss Type</label><select id="loss-type" class="control"><option value="MELT">Melted</option><option value="DAMAGE">Damaged</option><option value="MISSING">Missing</option></select></div>
          <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="loss-qty" class="control num" min="1" required /></div>
        </div>
        <div class="form-group"><label class="form-label">Reason</label><input type="text" id="loss-reason" class="control" required placeholder="Heat exposure / breakage / tally shortage" /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-loss-modal')">Cancel</button><button type="submit" id="loss-confirm" class="btn btn-danger-outline">Confirm Loss</button></div>
      </form>
    </div>
  </div>

  <div id="cart-transfer-modal" class="modal-backdrop">
    <div class="modal-box">
      <div class="card-header"><div class="card-title">Cart-to-Cart Stock Transfer</div><button class="btn btn-xs btn-outline" onclick="closeModal('cart-transfer-modal')">✕</button></div>
      <form class="card-body" onsubmit="handleCartTransfer(event)" style="display: flex; flex-direction: column; gap: 11px;">
        <div class="form-group"><label class="form-label">Source Cart Stock Layer</label><select id="xfer-layer-id" class="control" required></select></div>
        <div class="form-group"><label class="form-label">Destination Cart</label><select id="xfer-dest-cart-id" class="control" required></select></div>
        <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="xfer-qty" class="control num" min="1" required /></div>
        <div style="display: flex; justify-content: flex-end; gap: 8px;"><button type="button" class="btn btn-outline" onclick="closeModal('cart-transfer-modal')">Cancel</button><button type="submit" id="xfer-confirm" class="btn btn-amber">Confirm Transfer</button></div>
      </form>
    </div>
  </div>

  <div id="cart-settle-modal" class="modal-backdrop">
    <div class="modal-box m6-settle-dialog" role="dialog" aria-modal="true" aria-labelledby="cart-settle-title">
      <div class="card-header m6-modal-header"><div class="card-title" id="cart-settle-title">Settle Shift</div><button type="button" class="btn btn-xs btn-outline" aria-label="Close settlement" onclick="closeModal('cart-settle-modal')"><i data-lucide="x"></i></button></div>
      <form class="card-body m6-settle-form" onsubmit="handleCartSettle(event)">
        <div style="font-size:12px;color:var(--slate-500);">Records cart settlement only. Does <strong>not</strong> post Module 9 GL journals or Module 13 payroll deductions. Blank amounts are rejected — enter 0 only when intentional.</div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Cash Brought Back (₹)</label><input type="number" id="settle-cash-brought" class="control num" min="0" step="0.01" placeholder="Required — blank ≠ 0" /></div>
          <div class="form-group"><label class="form-label">Bank / UPI Credited (₹)</label><input type="number" id="settle-bank-credited" class="control num" min="0" step="0.01" placeholder="Required — blank ≠ 0" /></div>
          <div class="form-group"><label class="form-label">Expected Cash (recorded sales)</label><input type="text" id="settle-cash-sales" class="control num" readonly /></div>
          <div class="form-group"><label class="form-label">Expected UPI (recorded sales)</label><input type="text" id="settle-upi-sales" class="control num" readonly /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Actual Sales Cash (brought − float)</label><input type="text" id="settle-actual-cash" class="control num" readonly /></div>
          <div class="form-group"><label class="form-label">Actual UPI Collection</label><input type="text" id="settle-actual-upi" class="control num" readonly /></div>
          <div class="form-group"><label class="form-label">Cash Variance</label><input type="text" id="settle-cash-var" class="control num" readonly /></div>
          <div class="form-group"><label class="form-label">UPI Variance</label><input type="text" id="settle-upi-var" class="control num" readonly /></div>
          <div class="form-group"><label class="form-label">Total Variance</label><input type="text" id="settle-total-var" class="control num" readonly /></div>
        </div>
        <div id="settle-zero-block" style="display:none;padding:10px;border:1px solid var(--amber-300,#fbbf24);border-radius:8px;background:rgba(251,191,36,0.08);">
          <label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;">
            <input type="checkbox" id="settle-zero-confirm" />
            <span>I intentionally entered <strong>₹0</strong> for cash and/or UPI (not an accidental blank).</span>
          </label>
          <div class="form-group" style="margin-top:8px;"><label class="form-label">Zero collection reason</label><input type="text" id="settle-zero-reason" class="control" maxlength="500" placeholder="Required when any collection is 0" /></div>
        </div>
        <div id="settle-variance-block" style="display:none;padding:10px;border:1px solid var(--rose-300,#fda4af);border-radius:8px;background:rgba(244,63,94,0.06);">
          <div class="form-group"><label class="form-label">Variance reason (shortage / excess)</label><input type="text" id="settle-variance-reason" class="control" maxlength="500" placeholder="Required when cash or UPI variance ≠ 0" /></div>
          <div style="font-size:12px;color:var(--slate-500);">Authorized settlers only. Cash and UPI variances stay visible separately even if total nets to zero.</div>
        </div>
        <div class="card-title" style="font-size:13px;">Physical Closing Count (product / layer)</div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th class="th-left">Product</th>
                <th class="th-left">Batch / Expiry</th>
                <th class="th-right">System</th>
                <th class="th-right">Physical</th>
                <th class="th-right">Var</th>
                <th class="th-right">Var Value</th>
                <th class="th-left">Reason</th>
              </tr>
            </thead>
            <tbody id="settle-physical-tbody"></tbody>
          </table>
        </div>
        <label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;">
          <input type="checkbox" id="settle-physical-confirm" required />
          <span>I confirm the physical closing stock counts above match the cart.</span>
        </label>
        <div id="settle-final-summary" style="padding:10px;border:1px solid var(--slate-200);border-radius:8px;font-size:13px;background:var(--slate-50,#f8fafc);"></div>
        <label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;">
          <input type="checkbox" id="settle-final-confirm" required />
          <span>I reviewed the final summary and authorize posting this cart settlement (GL deferred).</span>
        </label>
        <div class="m6-modal-footer">
          <button type="button" class="btn btn-outline" onclick="closeModal('cart-settle-modal')">Cancel</button>
          <button type="submit" id="settle-confirm" class="btn btn-success">Confirm Cart Settlement</button>
        </div>
      </form>
    </div>
  </div>

  <div id="cart-shift-detail-modal" class="modal-backdrop">
    <div class="modal-box m6-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="cart-shift-detail-title">
      <div class="card-header m6-detail-header">
        <div class="m6-detail-heading">
          <div class="card-title" id="cart-shift-detail-title">Shift Settlement Details</div>
          <div class="m6-detail-meta">
            <strong id="cart-shift-detail-ref">Loading shift…</strong>
            <span id="cart-shift-detail-vid"></span>
            <span id="cart-shift-detail-date"></span>
            <span id="cart-shift-detail-status" class="badge badge-slate">Loading</span>
          </div>
        </div>
        <button type="button" class="btn btn-xs btn-outline" aria-label="Close shift details" onclick="closeModal('cart-shift-detail-modal')"><i data-lucide="x"></i></button>
      </div>
      <div class="m6-detail-content" id="cart-shift-detail-body" aria-live="polite"></div>
      <div class="m6-modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('cart-shift-detail-modal')">Close</button>
        <button type="button" class="btn btn-primary" id="cart-shift-detail-correct" hidden><i data-lucide="file-pen-line"></i> Authorized Financial Correction</button>
      </div>
    </div>
  </div>

  <div id="cart-settle-correct-modal" class="modal-backdrop">
    <div class="modal-box m6-correction-dialog" role="dialog" aria-modal="true" aria-labelledby="cart-correction-title">
      <div class="card-header m6-modal-header">
        <div><div class="card-title" id="cart-correction-title">Authorized Financial Correction</div><div class="card-desc" id="correct-shift-context"></div></div>
        <button type="button" class="btn btn-xs btn-outline" aria-label="Close financial correction" onclick="closeModal('cart-settle-correct-modal')"><i data-lucide="x"></i></button>
      </div>
      <form class="m6-correction-form" onsubmit="handleCartSettleCorrect(event)">
        <div class="m6-correction-content">
        <div class="callout callout-sky m6-correction-notice"><i data-lucide="shield-check"></i><span>Correction preserves the original settlement in audit history. It does <strong>not</strong> modify stock, sales, returns or losses.</span></div>
        <input type="hidden" id="correct-shift-id" />
        <div class="m6-correction-section">
          <div class="m6-section-title">Settlement basis</div>
          <div class="m6-correction-grid">
            <div class="m6-readonly-value"><span>Original recorded cash brought back</span><strong id="correct-orig-cash" class="num">—</strong></div>
            <div class="m6-readonly-value"><span>Original recorded UPI collection</span><strong id="correct-orig-bank" class="num">—</strong></div>
            <div class="m6-readonly-value"><span>Current effective cash brought back</span><strong id="correct-current-cash" class="num">—</strong></div>
            <div class="m6-readonly-value"><span>Current effective UPI collection</span><strong id="correct-current-bank" class="num">—</strong></div>
            <div class="m6-readonly-value"><span>Expected cash sales</span><strong id="correct-expected-cash" class="num">—</strong></div>
            <div class="m6-readonly-value"><span>Expected UPI sales</span><strong id="correct-expected-upi" class="num">—</strong></div>
          </div>
        </div>
        <div class="m6-correction-section">
          <div class="m6-section-title">Corrected collection</div>
          <div class="form-grid">
            <div class="form-group"><label class="form-label" for="correct-cash">Corrected cash brought back (₹)</label><input type="number" id="correct-cash" class="control num" min="0" step="0.01" placeholder="Enter amount" required oninput="previewCartSettleCorrect()" /></div>
            <div class="form-group"><label class="form-label" for="correct-bank">Corrected UPI collection (₹)</label><input type="number" id="correct-bank" class="control num" min="0" step="0.01" placeholder="Enter amount" required oninput="previewCartSettleCorrect()" /></div>
          </div>
          <div class="m6-correction-preview" aria-live="polite">
            <div><span>Cash variance</span><strong id="correct-cash-preview" class="num">—</strong></div>
            <div><span>UPI variance</span><strong id="correct-upi-preview" class="num">—</strong></div>
            <div class="m6-correction-total"><span>Combined variance</span><strong id="correct-total-preview" class="num">—</strong></div>
          </div>
        </div>
        <div class="form-group"><label class="form-label" for="correct-reason">Mandatory correction reason</label><textarea id="correct-reason" class="control m6-reason-input" maxlength="500" required placeholder="Explain why this financial correction is required"></textarea></div>
        <div class="form-group"><label class="form-label" for="correct-notes">Additional notes (optional)</label><input type="text" id="correct-notes" class="control" maxlength="1000" /></div>
        <label class="m6-confirm-check">
          <input type="checkbox" id="correct-zero-confirm" />
          <span>Confirm intentional ₹0 if either corrected amount is zero.</span>
        </label>
        <label class="m6-confirm-check">
          <input type="checkbox" id="correct-final-confirm" required />
          <span>I confirm these financial amounts and understand stock, sales, returns and losses remain unchanged.</span>
        </label>
        </div>
        <div class="m6-modal-footer">
          <button type="button" class="btn btn-outline" onclick="closeModal('cart-settle-correct-modal')">Cancel</button>
          <button type="submit" id="correct-confirm" class="btn btn-primary">Confirm Correction</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Printable Receipt / Salary Slip Modal -->
  <div id="receipt-modal" class="modal-backdrop">
    <div class="modal-box" style="max-width: 400px;">
      <div class="card-body num" id="receipt-body" style="font-size: 12px; display: flex; flex-direction: column; gap: 8px;"></div>
      <div class="card-header" style="border-top: 1px solid var(--border-light); border-bottom: none; justify-content: flex-end;">
        <button class="btn btn-sm btn-dark" onclick="window.print()">Print</button>
        <button class="btn btn-sm btn-outline" onclick="closeModal('receipt-modal')">Close</button>
      </div>
    </div>
  </div>
