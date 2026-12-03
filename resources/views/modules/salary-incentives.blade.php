<section id="view-mod13" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card" style="border-color: #c7d2fe;">
              <div class="card-header" style="background: var(--indigo-50);">
                <div>
                  <div class="card-title" style="color: var(--indigo-600);"><i data-lucide="sliders" style="width: 15px; height: 15px;"></i> Admin-Configurable Incentive &amp; Payroll Rules (No Code Update Needed)</div>
                  <div class="card-desc">Adjust per-piece commission, flavour bonus, and target bonus rates live—payroll recalculates instantly</div>
                </div>
                <span class="badge badge-indigo">Live Formula Engine</span>
              </div>
              <div class="card-body">
                <div class="form-grid">
                  <div class="form-group"><label class="form-label">Sales Incentive (₹ / pc sold)</label><input type="number" id="rule-per-pc" class="control num" step="0.1" value="0.50" oninput="renderModule13()" /></div>
                  <div class="form-group"><label class="form-label">Kala Khatta Bonus (₹ / pc)</label><input type="number" id="rule-flavour-bonus" class="control num" step="0.1" value="0.25" oninput="renderModule13()" /></div>
                  <div class="form-group"><label class="form-label">100%+ Target Bonus (₹)</label><input type="number" id="rule-target-bonus" class="control num" step="100" value="1500" oninput="renderModule13()" /></div>
                  <div class="form-group"><label class="form-label">Standard Working Days</label><input type="number" id="rule-work-days" class="control num" min="20" max="31" value="30" oninput="renderModule13()" /></div>
                </div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Monthly Payroll Sheet, Incentive Breakdown &amp; Salary Slips</div><div class="card-desc">Includes any Cart Cash Deficit deductions from Module 6; Paying posts Double-Entry Salary Voucher to Module 9 &amp; 10</div></div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Employee</th>
                      <th class="th-right">Base Salary</th>
                      <th class="th-right">Attendance Pay</th>
                      <th class="th-right">Auto Incentive</th>
                      <th class="th-right">Adv / Cart Deficit</th>
                      <th class="th-right">Net Payable</th>
                      <th class="th-center">Status</th>
                      <th class="th-center">Salary Slip &amp; Pay</th>
                    </tr>
                  </thead>
                  <tbody id="m13-pay-body"></tbody>
                </table>
              </div>
            </div>
          </section>
