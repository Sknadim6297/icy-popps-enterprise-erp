<section id="view-mod11" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="users" style="width: 15px; height: 15px; color: var(--indigo-600);"></i> Employee Directory, KYC, Shift, Cart Assignment &amp; Attendance</div><div class="card-desc">Click attendance pills to toggle Present/Leave/Absent; syncs directly to Module 13 Payroll</div></div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                  <button class="btn btn-sm btn-outline" onclick="openModal('emp-advance-modal')"><i data-lucide="hand-coins" style="width: 13px; height: 13px;"></i> Issue Employee Advance</button>
                  <button class="btn btn-sm btn-dark" onclick="openModal('add-emp-modal')"><i data-lucide="user-plus" style="width: 13px; height: 13px;"></i> Onboard Employee</button>
                </div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Emp ID &amp; Profile</th>
                      <th class="th-left">Designation &amp; Dept</th>
                      <th class="th-left">KYC &amp; Joining</th>
                      <th class="th-left">Shift &amp; Cart VID</th>
                      <th class="th-center">Attendance (Days/30)</th>
                      <th class="th-right">Advance Bal</th>
                      <th class="th-center">Status &amp; Action</th>
                    </tr>
                  </thead>
                  <tbody id="m11-emp-body"></tbody>
                </table>
              </div>
            </div>
          </section>
