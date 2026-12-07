<section id="view-mod6" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <!-- 5-Card Live Shift Cash & Stock KPI Strip -->
            <div class="kpi-grid-5">
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Stock Out / Sold</span><span class="badge badge-sky">Units</span></div>
                <div class="kpi-value num" id="m6-kpi-units">0 → 0</div>
                <div class="kpi-foot num" id="m6-kpi-ret">Unsold Returned: 0 pcs</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Actual Sale Value</span><span class="badge badge-emerald">Net Revenue</span></div>
                <div class="kpi-value num fin-val" id="m6-kpi-sale">₹0.00</div>
                <div class="kpi-foot num" id="m6-kpi-dispval">Dispatch Value: ₹0.00</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Opening Cash Float</span><span class="badge badge-slate">Given Out</span></div>
                <div class="kpi-value num fin-val" id="m6-kpi-open">₹0.00</div>
                <div class="kpi-foot num" id="m6-kpi-brought">Cash Brought: Pending</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Cash + Bank/UPI Collection</span><span class="badge badge-indigo">Settlement</span></div>
                <div class="kpi-value num fin-val" id="m6-kpi-coll">Pending</div>
                <div class="kpi-foot num" id="m6-kpi-split">Enter settlement amounts to preview</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Cash / UPI Variance</span><span class="badge badge-slate" id="m6-kpi-defbadge">Pending Settlement</span></div>
                <div class="kpi-value num fin-val" id="m6-kpi-deficit">—</div>
                <div class="kpi-foot" id="m6-kpi-defnote">Not an employee payroll deduction until Mod 13 authorization</div>
              </div>
            </div>

            <!-- Shift Dispatch Header, Opening Cash Float & Cash Reconciliation Card -->
            <div class="card">
              <div class="card-header">
                <div>
                  <div class="card-title"><i data-lucide="truck" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Cart Shift Dispatch, Opening Cash Float &amp; End-of-Shift Cash Reconciliation</div>
                  <div class="card-desc">Actual Sales Cash = Cash Brought − Opening Float | Cash Variance = Actual Sales Cash − Cash Sales | UPI Variance = Bank/UPI Credited − UPI Sales. Uncollected sales show as Pending Settlement — not a confirmed deficit.</div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                  <select id="m6-vid-select" class="control" style="height: 32px; width: auto; font-weight: 700;" onchange="switchCartVehicle(this.value)">
                    <option value="">No cart vehicles registered</option>
                  </select>
                  <button type="button" class="btn btn-sm btn-outline" onclick="openRegisterCartModal()"><i data-lucide="plus" style="width: 13px; height: 13px;"></i> Register Cart</button>
                  <button type="button" class="btn btn-sm btn-outline" id="m6-edit-cart-btn" onclick="openEditCartModal()"><i data-lucide="pencil" style="width: 13px; height: 13px;"></i> Edit Cart</button>
                  <button type="button" class="btn btn-sm btn-danger-outline" id="m6-deactivate-cart-btn" onclick="deactivateSelectedCart()"><i data-lucide="circle-slash" style="width: 13px; height: 13px;"></i> Deactivate Cart</button>
                  <button type="button" class="btn btn-sm btn-amber" onclick="openCartAllocateModal()"><i data-lucide="package-plus" style="width: 13px; height: 13px;"></i> Allocate Frozen Stock</button>
                  <button type="button" class="btn btn-sm btn-sky" id="m6-open-shift-btn" onclick="openCartShiftModal()"><i data-lucide="play" style="width: 13px; height: 13px;"></i> Open Shift</button>
                  <button class="btn btn-sm btn-success" id="m6-settle-btn" onclick="openCartSettleModal()"><i data-lucide="check-circle-2" style="width: 13px; height: 13px;"></i> Settle Shift (Cart Only)</button>
                </div>
              </div>

              <div class="card-body" style="display: flex; flex-direction: column; gap: 12px;">
                <div class="form-grid">
                  <div class="form-group"><label class="form-label">Assigned Employee</label><input type="text" id="m6-emp" class="control" onchange="updateCartHeader('emp', this.value)" /></div>
                  <div class="form-group"><label class="form-label">Shift</label><select id="m6-shift" class="control" onchange="updateCartHeader('shift', this.value)"><option value="MORNING">MORNING</option><option value="EVENING">EVENING</option></select></div>
                  <div class="form-group"><label class="form-label">Route Zone</label><input type="text" id="m6-zone" class="control" onchange="updateCartHeader('zone', this.value)" /></div>
                  <div class="form-group"><label class="form-label">Shift Date</label><input type="text" id="m6-date" class="control num" onchange="updateCartHeader('date', this.value)" /></div>
                  <div class="form-group"><label class="form-label">Dispatch Time</label><input type="text" id="m6-time" class="control num" onchange="updateCartHeader('dispatchTime', this.value)" /></div>
                </div>

                <div class="form-grid">
                  <div class="form-group"><label class="form-label">Opening Cash Given (₹)</label><input type="number" id="m6-open-cash" class="control num" min="0" readonly /></div>
                  <div class="form-group"><label class="form-label">Total Cash Brought Back (₹)</label><input type="number" id="m6-cash-brought" class="control num" min="0" placeholder="Enter at settlement" oninput="updateCartHeader('cashBrought', this.value === '' ? null : Number(this.value))" /></div>
                  <div class="form-group"><label class="form-label">Actual Sales Cash</label><input type="text" id="m6-actual-cash-disp" class="control num" readonly value="Pending" /></div>
                  <div class="form-group"><label class="form-label">Credited in Bank / UPI (₹)</label><input type="number" id="m6-bank-credit" class="control num" min="0" placeholder="Enter at settlement" oninput="updateCartHeader('bankCredited', this.value === '' ? null : Number(this.value))" /></div>
                  <div class="form-group"><label class="form-label">Variance Status</label><input type="text" id="m6-deficit-disp" class="control num" readonly value="Pending Settlement" /></div>
                </div>
                <div class="form-grid">
                  <div class="form-group"><label class="form-label">Available Cart Stock</label><input type="text" id="m6-available-disp" class="control num" readonly value="0 pcs" /></div>
                  <div class="form-group"><label class="form-label">Cart Inventory Valuation</label><input type="text" id="m6-valuation-disp" class="control num" readonly value="₹0.00" /></div>
                  <div class="form-group"><label class="form-label">Cash Sales (recorded)</label><input type="text" id="m6-cash-sales-disp" class="control num" readonly value="₹0.00" /></div>
                  <div class="form-group"><label class="form-label">UPI Sales (recorded)</label><input type="text" id="m6-upi-sales-disp" class="control num" readonly value="₹0.00" /></div>
                </div>
              </div>
            </div>

            <!-- Clean ERP SKU-Wise Dispatch, Return & Melt Ledger -->
            <div class="card">
              <div class="card-header">
                <div>
                  <div class="card-title">SKU-Wise Cart Dispatch, Unsold Return &amp; Sales Breakdown</div>
                  <div class="card-desc">Stock Out includes opening carry-forward + same-shift allocations. Available is current cart stock. Warehouse frozen changes only on confirmed allocate / return.</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <button type="button" class="btn btn-sm btn-emerald" onclick="openCartSaleModal()"><i data-lucide="banknote" style="width:13px;height:13px;"></i> Record Sale</button>
                  <button type="button" class="btn btn-sm btn-outline" onclick="openCartReturnModal()"><i data-lucide="undo-2" style="width:13px;height:13px;"></i> Return to Warehouse</button>
                  <button type="button" class="btn btn-sm btn-danger-outline" onclick="openCartLossModal()"><i data-lucide="flame" style="width:13px;height:13px;"></i> Record Loss</button>
                  <button type="button" class="btn btn-sm btn-outline" onclick="openCartTransferModal()"><i data-lucide="arrow-left-right" style="width:13px;height:13px;"></i> Cart Transfer</button>
                  <span class="badge badge-slate" id="m6-status-badge">No Active Shift</span>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Storage Zone</th>
                      <th class="th-left">Product / Flavour</th>
                      <th class="th-center">Size</th>
                      <th class="th-right">Selling Price</th>
                      <th class="th-right">Stock Out</th>
                      <th class="th-right">Unsold Return</th>
                      <th class="th-right">Melt / Dmg</th>
                      <th class="th-right">Missing</th>
                      <th class="th-right">Net Sold</th>
                      <th class="th-right">Available</th>
                      <th class="th-right">Valuation</th>
                      <th class="th-right">Sale Amt</th>
                    </tr>
                  </thead>
                  <tbody id="m6-sku-tbody"></tbody>
                </table>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div>
                  <div class="card-title"><i data-lucide="history" style="width: 15px; height: 15px;"></i> Settlement History</div>
                  <div class="card-desc">Read-only settlement records across carts. Original shortages remain visible after authorized financial corrections.</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <label class="m6-filter"><span>From</span><input type="date" id="m6-hist-from" class="control" onchange="renderShiftHistory()" /></label>
                  <label class="m6-filter"><span>To</span><input type="date" id="m6-hist-to" class="control" onchange="renderShiftHistory()" /></label>
                  <label class="m6-filter"><span>Cart VID</span><select id="m6-hist-cart" class="control" onchange="renderShiftHistory()"><option value="">All carts</option></select></label>
                  <button type="button" class="btn btn-sm btn-outline" onclick="M6.boot(M6.activeCartId)">Refresh</button>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Shift Ref</th>
                      <th class="th-left">Date</th>
                      <th class="th-left">VID</th>
                      <th class="th-left">Operator</th>
                      <th class="th-center">Type</th>
                      <th class="th-right">Sold</th>
                      <th class="th-right">Sales</th>
                      <th class="th-right">Cash variance</th>
                      <th class="th-right">UPI variance</th>
                      <th class="th-right">Total variance</th>
                      <th class="th-right">Closing</th>
                      <th class="th-center">Status</th>
                      <th class="th-center">Action</th>
                    </tr>
                  </thead>
                  <tbody id="m6-history-tbody"><tr><td class="td-left" colspan="13">Loading settlement history…</td></tr></tbody>
                </table>
              </div>
              <div id="m6-history-pagination" class="m6-history-pagination" aria-live="polite"></div>
            </div>
          </section>
