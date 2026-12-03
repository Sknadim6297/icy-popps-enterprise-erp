<section id="view-mod4" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="callout callout-sky">
              <i data-lucide="info" style="width: 17px; height: 17px; flex-shrink: 0;"></i>
              <div><strong>Stock Processing &amp; Zone Routing:</strong> Freezing converts liquid stock into ready frozen stock (NOT manufacturing). Completed <strong>40 ML</strong> batches auto-route to <strong>DEEP FREEZE 1</strong>, and <strong>80 ML</strong> batches auto-route to <strong>DEEP FREEZE 2</strong>.</div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Storage &amp; Freezer Fleet Registry (DEEP FREEZE 1, DEEP FREEZE 2 &amp; UN-FREEZE)</div><div class="card-desc">Unique Freezer ID, dedicated SKU zone, capacity utilization, manual temperature log (°C — operator entered, not live sensors) &amp; maintenance history</div></div>
                <button id="m4-register-btn" class="btn btn-sm btn-dark" onclick="openModal('register-freezer-modal')"><i data-lucide="plus" style="width: 13px; height: 13px;"></i> Register Freezer</button>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Zone / Freezer ID</th>
                      <th class="th-left">Dedicated SKU &amp; Location</th>
                      <th class="th-right">Capacity</th>
                      <th class="th-right">Live Stored / Processing</th>
                      <th class="th-center">Temp</th>
                      <th class="th-left">Maintenance History</th>
                      <th class="th-center">Log</th>
                    </tr>
                  </thead>
                  <tbody id="m4-frz-body"></tbody>
                </table>
              </div>
            </div>

            <div class="split-grid-2">
              <div class="card">
                <div class="card-header"><div class="card-title">Issue Liquid Stock → Create Freezing Batch</div></div>
                <div class="card-body">
                  <form onsubmit="handleStartFreezing(event)" style="display: flex; flex-direction: column; gap: 11px;">
                    <div class="form-group"><label class="form-label">Source Liquid Batch</label><select id="frz-source-select" class="control"></select></div>
                    <div class="form-grid">
                      <div class="form-group"><label class="form-label">Target Freezer Unit</label><select id="frz-target-select" class="control"></select></div>
                      <div class="form-group"><label class="form-label">Quantity (pcs)</label><input type="number" id="frz-qty-input" class="control num" min="1" value="" placeholder="Enter pcs" required /></div>
                    </div>
                    <div class="form-grid">
                      <div class="form-group"><label class="form-label">Start Time</label><input type="time" id="frz-start-time" class="control num" value="08:30" required /></div>
                      <div class="form-group"><label class="form-label">Completion Time</label><input type="time" id="frz-end-time" class="control num" value="15:30" required /></div>
                      <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;"><i data-lucide="snowflake" style="width: 14px; height: 14px;"></i> Start Batch</button></div>
                    </div>
                  </form>
                </div>
              </div>

              <div class="card">
                <div class="card-header"><div class="card-title">Freezing Batches (Pending → In Process → Ready)</div></div>
                <div class="table-wrap" style="border: none; border-radius: 0;">
                  <table>
                    <thead>
                      <tr>
                        <th class="th-left">Batch &amp; Freezer</th>
                        <th class="th-left">Product</th>
                        <th class="th-right">Qty</th>
                        <th class="th-center">Status</th>
                        <th class="th-center">Action</th>
                      </tr>
                    </thead>
                    <tbody id="m4-batch-body"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>
