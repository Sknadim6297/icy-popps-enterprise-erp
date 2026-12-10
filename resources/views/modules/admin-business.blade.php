<section id="view-mod1" class="module-section" style="display: flex; flex-direction: column; gap: 16px;"
  data-operating-counts="{{ route('erp.operating-counts') }}"
  data-financial-summary="{{ auth()->user()->hasPermission('accounting.view') ? route('accounting.profit-and-loss') : '' }}">
            <div class="kpi-grid-4">
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Total Revenue</span><span class="kpi-icon" style="background: var(--emerald-50); color: var(--emerald-600);"><i data-lucide="trending-up" style="width: 14px; height: 14px;"></i></span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-rev">₹0.00</div>
                <div class="kpi-foot" style="color: var(--emerald-600);">Carts + Counter POS + Franchise Share</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Gross Profit</span><span class="kpi-icon" style="background: var(--sky-50); color: var(--sky-600);"><i data-lucide="bar-chart-3" style="width: 14px; height: 14px;"></i></span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-gp">₹0.00</div>
                <div class="kpi-foot num" id="m1-kpi-gp-margin">Margin: 63.0% (Rev − Liquid COGS)</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Operating Expenses</span><span class="kpi-icon" style="background: var(--rose-50); color: var(--rose-600);"><i data-lucide="wallet" style="width: 14px; height: 14px;"></i></span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-exp">₹0.00</div>
                <div class="kpi-foot">Includes posted business expenses</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Net Profit (Live P&amp;L)</span><span class="kpi-icon" style="background: var(--indigo-50); color: var(--indigo-600);"><i data-lucide="badge-indian-rupee" style="width: 14px; height: 14px;"></i></span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-np">₹0.00</div>
                <div class="kpi-foot" style="color: var(--indigo-600);">Synced with Double-Entry GL</div>
              </div>
            </div>

            <div class="kpi-grid-4">
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Total Stock Value</span><span class="badge badge-sky">Liquid + Frozen</span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-stkval">₹0.00</div>
                <div class="kpi-foot num" id="m1-kpi-stkpcs">0 pcs</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Stock Wastage / Melt</span><span class="badge badge-rose">Loss Track</span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-waste">₹0.00</div>
                <div class="kpi-foot num" id="m1-kpi-wastepcs">0 pcs (GRN + Freezing + Melt)</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Net Outstanding (A/R vs A/P)</span><span class="badge badge-amber">Pay/Rec</span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-out">₹0.00</div>
                <div class="kpi-foot num" id="m1-kpi-outsub">Franchise A/R: ₹0.00 | Sup A/P: ₹0.00</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Cash + UPI + Bank Collection</span><span class="badge badge-emerald">Liquid Funds</span></div>
                <div class="kpi-value num fin-val" id="m1-kpi-coll">—</div>
                <div class="kpi-foot num" id="m1-kpi-collsub">Cash, bank and UPI balances</div>
              </div>
            </div>

            <div class="split-grid-2">
              <div class="card">
                <div class="card-header">
                  <div>
                    <div class="card-title"><i data-lucide="shield-check" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Unified Management Approval Queue</div>
                    <div class="card-desc">Central sign-off across Purchase, Stock Adjustments, Sales Discounts, Payroll &amp; Settlements</div>
                  </div>
                  <button class="btn btn-xs btn-outline" onclick="switchModule('mod16')">Full Security &amp; Audit →</button>
                </div>
                <div class="card-body" id="m1-approval-list" style="display: flex; flex-direction: column; gap: 9px;"></div>
              </div>

              <div class="card">
                <div class="card-header">
                  <div>
                    <div class="card-title"><i data-lucide="building-2" style="width: 15px; height: 15px; color: var(--indigo-600);"></i> Company Profile, Catalog &amp; Fleet Master</div>
                    <div class="card-desc">{{ $company?->name ?? 'Company profile' }}@if($company?->code) <span class="num">({{ $company->code }})</span>@endif — live counts from Modules 2–5</div>
                  </div>
                  <button class="btn btn-xs btn-dark" onclick="exportBackupJSON()"><i data-lucide="download" style="width: 12px; height: 12px;"></i> Backup JSON</button>
                </div>
                <div class="table-wrap" style="border: none; border-radius: 0;">
                  <table>
                    <thead>
                      <tr>
                        <th class="th-left">Master Node</th>
                        <th class="th-left">Configured Entities</th>
                        <th class="th-right">Capacity / Rate</th>
                        <th class="th-center">Status</th>
                      </tr>
                    </thead>
                    <tbody id="m1-master-body">
                      <tr><td class="td-left" colspan="4" style="padding:14px;color:var(--text-muted);">Master summary loads from live Modules 2–5 database counts after boot.</td></tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>
