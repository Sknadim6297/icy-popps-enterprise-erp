<section id="view-mod9" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="kpi-grid-4">
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Cash-in-Hand (1010)</span><span class="badge badge-emerald">Asset Dr</span></div>
                <div class="kpi-value num fin-val" id="acc-cash-bal">₹0.00</div>
                <div class="kpi-foot">Counter + Cart Cash Vault</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">HDFC Current Bank (1020)</span><span class="badge badge-sky">Asset Dr</span></div>
                <div class="kpi-value num fin-val" id="acc-bank-bal">₹0.00</div>
                <div class="kpi-foot">Reconciled Operating Bank</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">UPI Merchant Pool (1030)</span><span class="badge badge-indigo">Asset Dr</span></div>
                <div class="kpi-value num fin-val" id="acc-upi-bal">₹0.00</div>
                <div class="kpi-foot">QR &amp; Digital Settlements</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Double-Entry Integrity</span><span class="badge badge-emerald">BALANCED</span></div>
                <div class="kpi-value num fin-val" id="acc-trial-total">₹0.00</div>
                <div class="kpi-foot num" id="acc-dr-cr-diff">Total Dr = Total Cr (Diff: ₹0) — Accounts backend pending</div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="book-open-check" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Post Double-Entry Journal Voucher (Cash-to-Bank, Loan, Adjustment)</div><div class="card-desc">Enforces strict Debit (Dr) = Credit (Cr) across the Chart of Accounts</div></div>
              </div>
              <div class="card-body">
                <form onsubmit="handleManualJournal(event)" class="form-grid">
                  <div class="form-group"><label class="form-label">Voucher Preset</label><select id="jv-preset" class="control" onchange="applyJVPreset()"><option value="CASH_BANK">Cash-to-Bank Deposit</option><option value="UPI_BANK">UPI Settlement to Bank</option><option value="LOAN_IN">Equipment Loan Receipt</option><option value="CUSTOM">Custom Dr / Cr Entry</option></select></div>
                  <div class="form-group"><label class="form-label">Debit Account (Dr +)</label><select id="jv-dr-acc" class="control"></select></div>
                  <div class="form-group"><label class="form-label">Credit Account (Cr +)</label><select id="jv-cr-acc" class="control"></select></div>
                  <div class="form-group"><label class="form-label">Amount (₹)</label><input type="number" id="jv-amount" class="control num" min="1" value="25000" required /></div>
                  <div class="form-group"><label class="form-label">Narration</label><input type="text" id="jv-narration" class="control" value="Cash deposited into HDFC Current A/C" required /></div>
                  <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;"><i data-lucide="plus-circle" style="width: 14px; height: 14px;"></i> Post Voucher</button></div>
                </form>
              </div>
            </div>

            <div class="card">
              <div class="tab-bar">
                <button class="tab-btn active" id="m9-tab-gl" onclick="switchM9Tab('gl')">General Ledger &amp; Vouchers</button>
                <button class="tab-btn" id="m9-tab-tb" onclick="switchM9Tab('tb')">Trial Balance (Dr vs Cr)</button>
                <button class="tab-btn" id="m9-tab-pl" onclick="switchM9Tab('pl')">Profit &amp; Loss (P&amp;L)</button>
                <button class="tab-btn" id="m9-tab-bs" onclick="switchM9Tab('bs')">Balance Sheet &amp; Cash Flow</button>
              </div>

              <div id="m9-panel-gl" class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Voucher #</th>
                      <th class="th-left">Date / Source</th>
                      <th class="th-left">Debit Account (Dr)</th>
                      <th class="th-left">Credit Account (Cr)</th>
                      <th class="th-left">Narration</th>
                      <th class="th-right">Amount (₹)</th>
                      <th class="th-center">Recon</th>
                    </tr>
                  </thead>
                  <tbody id="m9-gl-body"></tbody>
                </table>
              </div>

              <div id="m9-panel-tb" class="table-wrap hidden" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Code</th>
                      <th class="th-left">Account Head</th>
                      <th class="th-left">Group</th>
                      <th class="th-right">Debit (Dr ₹)</th>
                      <th class="th-right">Credit (Cr ₹)</th>
                    </tr>
                  </thead>
                  <tbody id="m9-tb-body"></tbody>
                </table>
              </div>

              <div id="m9-panel-pl" class="card-body hidden"><div class="split-grid-2" id="m9-pl-content"></div></div>
              <div id="m9-panel-bs" class="card-body hidden"><div class="split-grid-2" id="m9-bs-content"></div></div>
            </div>
          </section>
