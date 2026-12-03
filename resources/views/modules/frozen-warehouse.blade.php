<section id="view-mod5" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="kpi-grid-4">
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">DEEP FREEZE 1 (40 ML)</span><span class="badge badge-sky" id="m5-kpi-df1-badge">40 ML Zone</span></div>
                <div class="kpi-value num" id="m5-kpi-df1">0 pcs</div>
                <div class="kpi-foot num" id="m5-kpi-df1-sub">0 Pkts + 0 pcs • 0 Box, 0 Pkt, 0 pc</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">DEEP FREEZE 2 (80 ML)</span><span class="badge badge-indigo" id="m5-kpi-df2-badge">80 ML Zone</span></div>
                <div class="kpi-value num" id="m5-kpi-df2">0 pcs</div>
                <div class="kpi-foot num" id="m5-kpi-df2-sub">0 Pkts + 0 pcs • 0 Box, 0 Pkt, 0 pc</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">UN-FREEZE (FAMILY PACK)</span><span class="badge badge-emerald" id="m5-kpi-unf-badge">Ambient</span></div>
                <div class="kpi-value num" id="m5-kpi-unf">0 packs</div>
                <div class="kpi-foot">70 ML (11 Pcs Pack) • Ambient Storage</div>
              </div>
              <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">TOTAL READY STOCK</span><span class="badge badge-amber">All 3 Zones</span></div>
                <div class="kpi-value num" id="m5-kpi-tot">0 units</div>
                <div class="kpi-foot num" id="m5-kpi-tot-sub">0 Pkts • 0 Box • ₹0.00</div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Zone-Wise Live Frozen &amp; Ambient Inventory (Existing + Added − Net Dispatch = Live Stock)</div><div class="card-desc">Filter by storage unit (DEEP FREEZE 1, DEEP FREEZE 2, UN-FREEZE) or dispatch stock to Carts, POS &amp; Franchises</div></div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                  <select id="m5-zone-filter" class="control" style="height: 32px; width: auto; font-size: 11.5px; font-weight: 700;" onchange="renderModule5()">
                    <option value="ALL">All Zones (0 SKUs)</option>
                    <option value="DEEP FREEZE 1">DEEP FREEZE 1 (40 ML Only)</option>
                    <option value="DEEP FREEZE 2">DEEP FREEZE 2 (80 ML Only)</option>
                    <option value="UN-FREEZE">UN-FREEZE (Family Pack 70 ML)</option>
                  </select>
                  <button class="btn btn-sm btn-amber" id="m5-dispatch-cart" onclick="window.M5 ? window.M5.navigateToCart() : switchModule('mod6')"><i data-lucide="truck" style="width: 13px; height: 13px;"></i> Dispatch to Cart →</button>
                  <button class="btn btn-sm btn-emerald" onclick="openFrozenDispatch('FRANCHISE')"><i data-lucide="store" style="width: 13px; height: 13px;"></i> Issue to Franchise</button>
                  <button class="btn btn-sm btn-danger-outline" onclick="openFrozenDispatch('MELT')"><i data-lucide="flame" style="width: 13px; height: 13px;"></i> Melt / Expiry Loss</button>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Storage Zone</th>
                      <th class="th-left">Product &amp; Size</th>
                      <th class="th-right">Existing Stock</th>
                      <th class="th-right">Added Stock</th>
                      <th class="th-right">Net Dispatch / Sale</th>
                      <th class="th-right">1. Live Stock (pcs)</th>
                      <th class="th-right">2. Packets (36s)</th>
                      <th class="th-right">3. Boxes (432s)</th>
                      <th class="th-right">Unit MRP</th>
                    </tr>
                  </thead>
                  <tbody id="m5-frozen-body"></tbody>
                </table>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Physical Stock Verification &amp; Variance Report</div><div class="card-desc">Compare system live stock vs physical freezer count</div></div>
                <button class="btn btn-sm btn-primary" onclick="reconcilePhysicalFrozen()">Reconcile Physical Count</button>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Storage Zone</th>
                      <th class="th-left">Product &amp; Size</th>
                      <th class="th-right">System Live Stock</th>
                      <th class="th-right">Physical Count</th>
                      <th class="th-right">Variance</th>
                    </tr>
                  </thead>
                  <tbody id="m5-audit-body"></tbody>
                </table>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Frozen Stock Movement Ledger</div><div class="card-desc">Franchise issues, melt/damage write-offs, physical adjustments and freeze-ready receipts</div></div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Movement #</th>
                      <th class="th-left">Type</th>
                      <th class="th-right">Qty (pcs)</th>
                      <th class="th-right">Value</th>
                      <th class="th-left">Notes / Time</th>
                    </tr>
                  </thead>
                  <tbody id="m5-movements-body"></tbody>
                </table>
              </div>
            </div>
          </section>
