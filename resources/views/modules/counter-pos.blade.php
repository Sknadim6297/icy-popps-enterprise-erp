<section id="view-mod7" class="module-section hidden">
            <div class="pos-layout-grid">
              <div class="card">
                <div class="card-header">
                  <div><div class="card-title"><i data-lucide="store" style="width: 15px; height: 15px; color: var(--emerald-600);"></i> Counter Direct POS Terminal</div><div class="card-desc">Discounts &gt;10% trigger Management Discount Approval; sales deduct from Freezer Zones &amp; post to Module 9 Accounts</div></div>
                  <select id="pos-zone-select" class="control" style="height: 32px; width: auto; font-size: 12px; font-weight: 700;" onchange="renderPOS()">
                    <option value="DEEP FREEZE 1">DEEP FREEZE 1 (40 ML — ₹15)</option>
                    <option value="DEEP FREEZE 2">DEEP FREEZE 2 (80 ML — ₹25)</option>
                    <option value="UN-FREEZE">UN-FREEZE (Family Pack — ₹220)</option>
                  </select>
                </div>
                <div class="card-body" style="display: flex; flex-direction: column; gap: 13px;">
                  <div>
                    <div class="form-label" style="margin-bottom: 6px;">Select Ready Product from Zone</div>
                    <div class="pos-tile-grid" id="pos-tiles-container"></div>
                  </div>
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Quantity (pcs/packs)</label><input type="number" id="pos-qty" class="control num" min="1" value="36" oninput="updatePOSBillPreview()" /></div>
                    <div class="form-group"><label class="form-label">Selling Price (₹/unit)</label><input type="number" id="pos-price" class="control num" min="1" step="0.5" value="15" oninput="updatePOSBillPreview()" /></div>
                    <div class="form-group"><label class="form-label">Discount (%)</label><input type="number" id="pos-discount" class="control num" min="0" max="50" value="0" oninput="updatePOSBillPreview()" /></div>
                    <div class="form-group"><label class="form-label">Payment Mode</label><select id="pos-pay-mode" class="control"><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Card">Card</option></select></div>
                  </div>
                  <div id="pos-disc-alert" class="callout callout-amber hidden">
                    <i data-lucide="shield-alert" style="width: 16px; height: 16px; flex-shrink: 0;"></i>
                    <span><strong>Discount &gt;10% Alert:</strong> Completing this bill flags a Sales Correction / Discount Approval in Module 16.</span>
                  </div>
                  <div class="unit-strip">
                    <div class="unit-pill"><span class="unit-pill-label">Packaging Units</span><span class="unit-pill-val" id="pos-unit-pill">1 Pkt + 0 pcs</span></div>
                    <div class="unit-pill" style="background: var(--emerald-50); border-color: #a7f3d0;"><span class="unit-pill-label" style="color: var(--emerald-600);">Net Payable</span><span class="unit-pill-val" id="pos-net-pill" style="color: var(--emerald-600); font-size: 15px;">₹0.00</span></div>
                    <button class="btn btn-success" style="height: 100%;" onclick="handleCompletePOSSale()"><i data-lucide="receipt" style="width: 14px; height: 14px;"></i> Generate Receipt</button>
                  </div>
                </div>
              </div>

              <div style="display: flex; flex-direction: column; gap: 16px;">
                <div class="card">
                  <div class="card-header"><div class="card-title">Daily Cash Closing</div><button class="btn btn-xs btn-dark" onclick="handleCloseCounterDay()">Close Register</button></div>
                  <div class="card-body">
                    <div class="unit-strip">
                      <div class="unit-pill"><span class="unit-pill-label">Cash</span><span class="unit-pill-val" id="pos-cash-sum">₹0.00</span></div>
                      <div class="unit-pill"><span class="unit-pill-label">UPI</span><span class="unit-pill-val" id="pos-upi-sum">₹0.00</span></div>
                      <div class="unit-pill"><span class="unit-pill-label">Card</span><span class="unit-pill-val" id="pos-card-sum">₹0.00</span></div>
                    </div>
                  </div>
                </div>
                <div class="card">
                  <div class="card-header"><div class="card-title">Recent Bills &amp; Sales Returns</div></div>
                  <div class="table-wrap" style="border: none; border-radius: 0;">
                    <table>
                      <thead><tr><th class="th-left">Bill #</th><th class="th-left">Item</th><th class="th-right">Amt</th><th class="th-center">Action</th></tr></thead>
                      <tbody id="pos-bills-body"></tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </section>
