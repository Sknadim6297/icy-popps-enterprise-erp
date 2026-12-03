<section id="view-mod3" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div class="card" style="border-color: #7dd3fc;">
              <div class="card-header" style="background: var(--sky-50);">
                <div>
                  <div class="card-title" style="color: var(--sky-700);"><i data-lucide="package-check" style="width: 15px; height: 15px;"></i> Goods Receipt Note (GRN) Verification</div>
                  <div class="card-desc">Compare Ordered vs Physical Received vs Damaged pcs; Accepted qty posts directly to Liquid Inventory (or UN-FREEZE for Family Packs)</div>
                </div>
                <span class="badge badge-sky">Approved POs Only</span>
              </div>
              <div class="card-body" style="display: flex; flex-direction: column; gap: 11px;">
                <form onsubmit="handlePostGRN(event)" style="display: flex; flex-direction: column; gap: 11px;">
                  <div class="form-grid">
                    <div class="form-group" style="grid-column: span 2;"><label class="form-label">Approved Purchase Order</label><select id="grn-po-select" class="control" onchange="loadGRNDetails()"></select></div>
                    <div class="form-group"><label class="form-label">PO Ordered (pcs)</label><input type="number" id="grn-ordered" class="control num" readonly value="" /></div>
                    <div class="form-group"><label class="form-label">Remaining (pcs)</label><input type="number" id="grn-remaining" class="control num" readonly value="" /></div>
                    <div class="form-group"><label class="form-label">Physical Received (pcs)</label><input type="number" id="grn-received" class="control num" min="0" value="" oninput="recalcGRN()" required /></div>
                  </div>
                  <div id="grn-po-context" class="unit-strip" style="display:none;">
                    <div class="unit-pill"><span class="unit-pill-label">Supplier</span><span class="unit-pill-val" id="grn-ctx-supplier" style="font-size:12px;">—</span></div>
                    <div class="unit-pill"><span class="unit-pill-label">Warehouse</span><span class="unit-pill-val" id="grn-ctx-warehouse" style="font-size:12px;">—</span></div>
                    <div class="unit-pill"><span class="unit-pill-label">Product</span><span class="unit-pill-val" id="grn-ctx-product" style="font-size:12px;">—</span></div>
                    <div class="unit-pill"><span class="unit-pill-label">PO Rate / pc</span><span class="unit-pill-val" id="grn-ctx-rate" style="font-size:12px;">—</span></div>
                    <div class="unit-pill"><span class="unit-pill-label">Packaging</span><span class="unit-pill-val" id="grn-ctx-pack" style="font-size:12px;">—</span></div>
                  </div>
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Damaged / Leaking (pcs)</label><input type="number" id="grn-damaged" class="control num" min="0" value="0" oninput="recalcGRN()" required /></div>
                    <div class="form-group"><label class="form-label">Batch Number</label><input type="text" id="grn-batch" class="control num" value="" required /></div>
                    <div class="form-group"><label class="form-label">Expiry Date</label><input type="date" id="grn-expiry" class="control" value="" required /></div>
                    <div class="form-group"><button type="submit" id="grn-submit-btn" class="btn btn-success" style="width: 100%;"><i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Post GRN to Stock</button></div>
                  </div>
                </form>
                <div class="unit-strip">
                  <div class="unit-pill"><span class="unit-pill-label">Variance vs Remaining</span><span class="unit-pill-val" id="grn-var-txt" style="color: var(--text-muted);">Select a PO</span></div>
                  <div class="unit-pill" style="background: var(--emerald-50); border-color: #a7f3d0;"><span class="unit-pill-label" style="color: var(--emerald-600);">Net Accepted Stock</span><span class="unit-pill-val" id="grn-acc-pcs" style="color: var(--emerald-600);">0 pcs</span></div>
                  <div class="unit-pill" style="background: var(--sky-50); border-color: #bae6fd;"><span class="unit-pill-label" style="color: var(--sky-700);">3-Unit Breakdown</span><span class="unit-pill-val" id="grn-acc-units" style="color: var(--sky-700);">—</span></div>
                </div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Draft GRNs Awaiting Post</div><div class="card-desc">Storekeeper drafts do not change stock until an authorized user posts them</div></div>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">GRN</th>
                      <th class="th-left">PO</th>
                      <th class="th-right">Received</th>
                      <th class="th-right">Damaged</th>
                      <th class="th-right">Stocked</th>
                      <th class="th-right">Excess</th>
                      <th class="th-center">Action</th>
                    </tr>
                  </thead>
                  <tbody id="m3-draft-body">
                    <tr><td colspan="7" class="td-left" style="color:var(--text-muted);">No draft GRNs.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <div><div class="card-title">Live Liquid Inventory (Pieces, Packets &amp; Boxes)</div><div class="card-desc">Batch-wise, flavour-wise, size-wise &amp; warehouse-wise liquid stock valuation</div></div>
                <button class="btn btn-sm btn-outline" onclick="openModal('liquid-transfer-modal')"><i data-lucide="arrow-left-right" style="width: 13px; height: 13px;"></i> Transfer / Adjust Liquid</button>
              </div>
              <div class="table-wrap" style="border: none; border-radius: 0;">
                <table>
                  <thead>
                    <tr>
                      <th class="th-left">Product &amp; Size</th>
                      <th class="th-left">Batch &amp; Expiry</th>
                      <th class="th-left">Warehouse</th>
                      <th class="th-right">1. Pieces</th>
                      <th class="th-right">2. Packets (36s)</th>
                      <th class="th-right">3. Boxes (432s)</th>
                      <th class="th-right">Valuation</th>
                      <th class="th-center">Alert</th>
                    </tr>
                  </thead>
                  <tbody id="m3-liq-body"></tbody>
                </table>
              </div>
            </div>
          </section>
