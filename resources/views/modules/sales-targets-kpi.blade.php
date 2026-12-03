<section id="view-mod14" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card">
              <div class="card-header">
                <div><div class="card-title"><i data-lucide="target" style="width: 15px; height: 15px; color: var(--emerald-600);"></i> Configure Sales Targets (Daily &amp; Monthly)</div><div class="card-desc">Update targets by Cart, Employee, Franchise, or Product to recalculate Achievement % &amp; Incentive Eligibility</div></div>
              </div>
              <div class="card-body">
                <form onsubmit="handleUpdateTarget(event)" class="form-grid">
                  <div class="form-group"><label class="form-label">Entity / Segment</label><select id="tgt-entity-select" class="control"></select></div>
                  <div class="form-group"><label class="form-label">Daily Target (pcs)</label><input type="number" id="tgt-daily-pcs" class="control num" min="10" value="300" required /></div>
                  <div class="form-group"><label class="form-label">Monthly Target (pcs)</label><input type="number" id="tgt-monthly-pcs" class="control num" min="100" value="9000" required /></div>
                  <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;">Update Target</button></div>
                </form>
              </div>
            </div>

            <div class="card">
              <div class="card-header"><div class="card-title">Performance Ranking Leaderboard (Actual vs Target, ASP, Growth &amp; Incentive Eligibility)</div></div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-center">Rank</th>
                      <th class="th-left">Segment &amp; Entity</th>
                      <th class="th-right">Monthly Target</th>
                      <th class="th-right">Actual Sold</th>
                      <th class="th-right">Achievement %</th>
                      <th class="th-right">Avg Price (ASP)</th>
                      <th class="th-right">Revenue</th>
                      <th class="th-right">MoM Growth</th>
                      <th class="th-center">Incentive Status</th>
                    </tr>
                  </thead>
                  <tbody id="m14-rank-body"></tbody>
                </table>
              </div>
            </div>
          </section>
