<section id="view-mod15" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="pie-chart" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Consolidated Management Reports &amp; Business Intelligence (17 Reports)</div><div class="card-desc">Select any operational, inventory, sales, or financial report below and export CSV</div></div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                  <select id="bi-report-select" class="control" style="height: 32px; width: auto; font-weight: 700;" onchange="renderModule15()">
                    <option value="FLAVOUR_SALES">1. Flavour-wise Sales Report (All 10 Flavours + Family Pack)</option>
                    <option value="SIZE_SALES">2. Size-wise Sales Report (40 ML, 80 ML &amp; 70 ML Pack)</option>
                    <option value="DAILY_MONTHLY">3. Daily &amp; Monthly Sales Summary</option>
                    <option value="CART_SALES">4. Cart-wise Sales &amp; Cash Settlement Report (SPV Vehicles)</option>
                    <option value="EMP_SALES">5. Employee-wise Sales &amp; Target Report</option>
                    <option value="FRAN_SALES">6. Franchise-wise Sales &amp; Royalty Report</option>
                    <option value="PURCHASE_SUP">7. Purchase &amp; Supplier Performance Report</option>
                    <option value="LIQUID_STOCK">8. Liquid Stock Report (3-Unit)</option>
                    <option value="FROZEN_STOCK">9. Frozen Stock Report (DEEP FREEZE 1/2 &amp; UN-FREEZE)</option>
                    <option value="FREEZER_UTIL">10. Freezer Utilization &amp; Temp Report</option>
                    <option value="WASTAGE">11. Stock Wastage &amp; Melt Loss Report</option>
                    <option value="EXPENSE">12. Expense Category &amp; Branch Report</option>
                    <option value="PL_OUTSTANDING">13. Profit &amp; Loss + Outstanding Report</option>
                  </select>
                  <button class="btn btn-sm btn-dark" onclick="exportCurrentReportCSV()"><i data-lucide="download" style="width: 13px; height: 13px;"></i> Export CSV</button>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;" id="m15-report-table"></div>
            </div>
          </section>
