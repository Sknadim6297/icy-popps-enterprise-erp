<section id="view-mod8" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card" style="border-color: #a7f3d0;">
              <div class="card-header" style="background: var(--emerald-50);">
                <div>
                  <div class="card-title" style="color: #065f46;"><i data-lucide="handshake" style="width: 16px; height: 16px;"></i> Configurable Franchise Revenue-Sharing &amp; Commission Engine</div>
                  <div class="card-desc">Supports 4 configurable models: % of Turnover, Per-Piece Commission, Fixed Fee, or Custom Hybrid</div>
                </div>
                <button class="btn btn-sm btn-dark" onclick="openModal('register-franchise-modal')"><i data-lucide="plus" style="width: 13px; height: 13px;"></i> Register Franchise / KYC</button>
              </div>
              <div class="card-body" style="display: flex; flex-direction: column; gap: 12px;">
                <form onsubmit="handleFranchiseReportAndSettle(event)" style="display: flex; flex-direction: column; gap: 11px;">
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Select Franchise Partner</label><select id="fran-select" class="control" onchange="syncFranchiseModelUI()"></select></div>
                    <div class="form-group"><label class="form-label">Configurable Revenue Model</label><select id="fran-model-type" class="control" onchange="recalcFranchiseShare()"><option value="PCT_TURNOVER">% of Turnover (Brand Royalty %)</option><option value="PER_PIECE">Per-Piece Commission (₹ / pc)</option><option value="FIXED_FEE">Fixed Monthly / Cycle Fee (₹)</option><option value="CUSTOM_HYBRID">Custom Hybrid (Fixed Base + % Turnover)</option></select></div>
                    <div class="form-group"><label class="form-label">Rate (% or ₹)</label><input type="number" id="fran-rate-val" class="control num" step="0.1" value="20" oninput="recalcFranchiseShare()" required /></div>
                    <div class="form-group"><label class="form-label">Hybrid Fixed Base (₹)</label><input type="number" id="fran-hybrid-base" class="control num" value="3000" oninput="recalcFranchiseShare()" /></div>
                  </div>
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Reported Sales Qty (pcs)</label><input type="number" id="fran-sold-pcs" class="control num" min="0" value="432" oninput="recalcFranchiseShare()" required /></div>
                    <div class="form-group"><label class="form-label">Avg Selling Price (₹/pc)</label><input type="number" id="fran-sell-price" class="control num" min="1" step="0.5" value="15" oninput="recalcFranchiseShare()" required /></div>
                    <div class="form-group"><label class="form-label">Return / Damaged Qty (pcs)</label><input type="number" id="fran-ret-dmg" class="control num" min="0" value="12" oninput="recalcFranchiseShare()" /></div>
                    <div class="form-group"><button type="submit" class="btn btn-success" style="width: 100%;"><i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Post Sales &amp; Royalty</button></div>
                  </div>
                </form>

                <div class="unit-strip">
                  <div class="unit-pill"><span class="unit-pill-label">Gross Franchise Turnover</span><span class="unit-pill-val" id="fran-prev-turn">₹0.00</span></div>
                  <div class="unit-pill" style="background: var(--sky-50); border-color: #bae6fd;"><span class="unit-pill-label" style="color: var(--sky-700);">Icy Popps Brand Share (Receivable)</span><span class="unit-pill-val" style="color: var(--sky-700);" id="fran-prev-brand">₹0.00</span></div>
                  <div class="unit-pill" style="background: var(--emerald-50); border-color: #a7f3d0;"><span class="unit-pill-label" style="color: var(--emerald-600);">Partner Net Retention</span><span class="unit-pill-val" style="color: var(--emerald-600);" id="fran-prev-partner">₹0.00</span></div>
                </div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Franchise Outlets, KYC Validity, Stock &amp; Receivable Settlement</div><div class="card-desc">Settling payment posts incoming partner funds directly to Module 9 Bank Accounts</div></div>
                <button class="btn btn-sm btn-amber" onclick="openFrozenDispatch('FRANCHISE')"><i data-lucide="package-plus" style="width: 13px; height: 13px;"></i> Allocate Frozen Stock</button>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Franchise ID &amp; Outlet</th>
                      <th class="th-left">KYC &amp; Agreement Validity</th>
                      <th class="th-left">Configured Share Model</th>
                      <th class="th-right">Stock Held (pcs)</th>
                      <th class="th-right">Total Turnover</th>
                      <th class="th-right">Brand Receivable</th>
                      <th class="th-center">Settlement</th>
                    </tr>
                  </thead>
                  <tbody id="m8-fran-body"></tbody>
                </table>
              </div>
            </div>
          </section>
