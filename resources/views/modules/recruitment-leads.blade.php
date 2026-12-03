<section id="view-mod12" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="user-check" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Candidate Registration &amp; Recruitment Pipeline</div><div class="card-desc">Selected candidates can be converted into Employee records (Module 11) with one click</div></div>
              </div>
              <div class="card-body">
                <form onsubmit="handleAddCandidate(event)" class="form-grid">
                  <div class="form-group"><label class="form-label">Candidate Name</label><input type="text" id="rec-name" class="control" placeholder="Arindam Sen" required /></div>
                  <div class="form-group"><label class="form-label">Phone / Contact</label><input type="text" id="rec-phone" class="control num" placeholder="+91 98301 44210" required /></div>
                  <div class="form-group"><label class="form-label">Applied Position</label><select id="rec-pos" class="control"><option value="Cart Sales Executive">Cart Sales Executive</option><option value="Freezer & Cold Chain Op">Freezer &amp; Cold Chain Op</option><option value="Counter POS Cashier">Counter POS Cashier</option><option value="Franchise Coordinator">Franchise Coordinator</option></select></div>
                  <div class="form-group"><label class="form-label">Recruitment Source</label><select id="rec-source" class="control"><option value="Employee Referral">Employee Referral</option><option value="Walk-in / Local Poster">Walk-in / Local Poster</option><option value="Job Portal">Job Portal</option></select></div>
                  <div class="form-group"><label class="form-label">Interview Date</label><input type="date" id="rec-date" class="control" value="2026-12-04" required /></div>
                  <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;"><i data-lucide="plus" style="width: 14px; height: 14px;"></i> Add Lead</button></div>
                </form>
              </div>
            </div>

            <div class="card">
              <div class="card-header"><div class="card-title">Recruitment Pipeline, Document Verification &amp; Employee Conversion</div></div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Lead ID &amp; Candidate</th>
                      <th class="th-left">Applied Position &amp; Source</th>
                      <th class="th-left">Interview Schedule</th>
                      <th class="th-center">Doc Verification</th>
                      <th class="th-center">Pipeline Stage</th>
                      <th class="th-left">Joining Follow-up</th>
                      <th class="th-center">Convert / Action</th>
                    </tr>
                  </thead>
                  <tbody id="m12-rec-body"></tbody>
                </table>
              </div>
            </div>
          </section>
