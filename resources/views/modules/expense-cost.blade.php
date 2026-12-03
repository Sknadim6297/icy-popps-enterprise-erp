<section id="view-mod10" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="wallet" style="width: 15px; height: 15px; color: var(--rose-600);"></i> Record Business Expense (All 11 Categories)</div><div class="card-desc">Tracked by Category, Branch, Department, Cart/Asset &amp; Date; auto-posts Double-Entry Voucher to Module 9</div></div>
                <span class="badge badge-indigo">Syncs to Module 9 P&amp;L</span>
              </div>
              <div class="card-body">
                <form onsubmit="handleAddExpense(event)" style="display: flex; flex-direction: column; gap: 11px;">
                  <div class="form-grid">
                    <div class="form-group">
                      <label class="form-label">Expense Category (11 Heads)</label>
                      <select id="exp-category" class="control">
                        <option value="Rent">1. Rent</option>
                        <option value="Electricity">2. Electricity</option>
                        <option value="Freezer and equipment maintenance">3. Freezer and equipment maintenance</option>
                        <option value="Cart charging and battery expenses">4. Cart charging and battery expenses</option>
                        <option value="Transport and delivery">5. Transport and delivery</option>
                        <option value="Salary and incentives">6. Salary and incentives</option>
                        <option value="Marketing and advertising">7. Marketing and advertising</option>
                        <option value="Packaging and consumables">8. Packaging and consumables</option>
                        <option value="Office expenses">9. Office expenses</option>
                        <option value="Franchise support expenses">10. Franchise support expenses</option>
                        <option value="Miscellaneous expenses">11. Miscellaneous expenses</option>
                      </select>
                    </div>
                    <div class="form-group"><label class="form-label">Branch / Location</label><select id="exp-branch" class="control"><option value="Central Cold Storage (Kolkata)">Central Cold Storage (Kolkata)</option><option value="Ghatal Depot (West Bengal)">Ghatal Depot (West Bengal)</option><option value="Kolkata HQ Counter">Kolkata HQ Counter</option></select></div>
                    <div class="form-group"><label class="form-label">Department</label><select id="exp-dept" class="control"><option value="Cold Chain & Operations">Cold Chain &amp; Operations</option><option value="Field Cart Fleet">Field Cart Fleet</option><option value="Logistics & Delivery">Logistics &amp; Delivery</option><option value="Sales & Marketing">Sales &amp; Marketing</option><option value="Admin & Office">Admin &amp; Office</option></select></div>
                    <div class="form-group"><label class="form-label">Cart / Freezer Tag</label><select id="exp-asset" class="control"><option value="General / Branch">General / Branch</option><option value="DEEP FREEZE 1">DEEP FREEZE 1</option><option value="DEEP FREEZE 2">DEEP FREEZE 2</option><option value="UN-FREEZE">UN-FREEZE</option></select></div>
                  </div>
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Date</label><input type="date" id="exp-date" class="control" value="2026-12-02" required /></div>
                    <div class="form-group"><label class="form-label">Amount (₹)</label><input type="number" id="exp-amount" class="control num" min="1" value="1850" required /></div>
                    <div class="form-group"><label class="form-label">Paid From Account</label><select id="exp-pay-acc" class="control"><option value="Cash-in-Hand">Cash-in-Hand</option><option value="HDFC Current Bank">HDFC Current Bank</option><option value="UPI Merchant Pool">UPI Merchant Pool</option></select></div>
                    <div class="form-group"><label class="form-label">Remarks / Bill Ref</label><input type="text" id="exp-note" class="control" placeholder="e.g., SPV-KOL-IP001 overnight EV charging" required /></div>
                    <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;"><i data-lucide="plus" style="width: 14px; height: 14px;"></i> Record Expense</button></div>
                  </div>
                </form>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Category, Branch, Department, Cart &amp; Date-Wise Expense Ledger</div><div class="card-desc" id="m10-summary-line">Filtered Total: ₹0</div></div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                  <select id="exp-filter-cat" class="control" style="height: 32px; width: auto; font-size: 11px;" onchange="renderModule10()">
                    <option value="ALL">All 11 Categories</option>
                    <option value="Rent">Rent</option>
                    <option value="Electricity">Electricity</option>
                    <option value="Freezer and equipment maintenance">Freezer &amp; Equipment Maint.</option>
                    <option value="Cart charging and battery expenses">Cart Charging &amp; Battery</option>
                    <option value="Transport and delivery">Transport &amp; Delivery</option>
                    <option value="Salary and incentives">Salary &amp; Incentives</option>
                    <option value="Marketing and advertising">Marketing &amp; Advertising</option>
                    <option value="Packaging and consumables">Packaging &amp; Consumables</option>
                    <option value="Office expenses">Office Expenses</option>
                    <option value="Franchise support expenses">Franchise Support</option>
                    <option value="Miscellaneous expenses">Miscellaneous</option>
                  </select>
                  <select id="exp-filter-branch" class="control" style="height: 32px; width: auto; font-size: 11px;" onchange="renderModule10()">
                    <option value="ALL">All Branches</option>
                    <option value="Central Cold Storage (Kolkata)">Kolkata HQ</option>
                    <option value="Ghatal Depot (West Bengal)">Ghatal Depot</option>
                    <option value="Kolkata HQ Counter">Kolkata Counter</option>
                  </select>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Date</th>
                      <th class="th-left">Category</th>
                      <th class="th-left">Branch &amp; Department</th>
                      <th class="th-left">Cart / Asset</th>
                      <th class="th-left">Remarks</th>
                      <th class="th-left">Paid Via</th>
                      <th class="th-right">Amount (₹)</th>
                    </tr>
                  </thead>
                  <tbody id="m10-exp-body"></tbody>
                </table>
              </div>
            </div>
          </section>
