<section id="view-mod16" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="callout callout-sky">
              <i data-lucide="shield" style="width: 17px; height: 17px; flex-shrink: 0;"></i>
              <div><strong>Active Security Session:</strong> Logged in as <strong id="m16-role-label">Business Owner</strong>. Use the Role Selector or Eye Mask icon in the top header bar to test Role-Based Access Control (RBAC) and sensitive financial masking.</div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Central 7-Category Governance Approval Center</div><div class="card-desc">Purchase, Stock Adjustment, Sales Correction, Cash Settlement, Expense, Salary &amp; Franchise Approvals</div></div>
                <span class="badge badge-amber" id="m16-app-badge">3 Pending</span>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Req ID</th>
                      <th class="th-left">Approval Category</th>
                      <th class="th-left">Requested By</th>
                      <th class="th-left">Details &amp; Impact</th>
                      <th class="th-center">Status</th>
                      <th class="th-center">Decision</th>
                    </tr>
                  </thead>
                  <tbody id="m16-app-body"></tbody>
                </table>
              </div>
            </div>

            <div class="split-grid-2">
              <div class="card">
                <div class="card-header"><div class="card-title">Immutable User Activity &amp; Record Change Audit Log</div></div>
                <div class="table-wrap" style="border: none; border-radius: 0;">
                  <table>
                    <thead><tr><th class="th-left">Time</th><th class="th-left">Role / User</th><th class="th-left">Action &amp; Cross-Module Effect</th></tr></thead>
                    <tbody id="m16-audit-body"></tbody>
                  </table>
                </div>
              </div>

              <div class="card">
                <div class="card-header"><div class="card-title">Deleted / Edited Record History &amp; Security Policy</div></div>
                <div class="table-wrap" style="border: none; border-radius: 0;">
                  <table>
                    <thead><tr><th class="th-left">Record</th><th class="th-left">Change Type</th><th class="th-left">Before → After</th></tr></thead>
                    <tbody id="m16-edit-body"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>
