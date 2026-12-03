<section id="view-mod2" class="module-section hidden" style="display: flex; flex-direction: column; gap: 16px;">
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button" class="btn btn-sm btn-primary" data-m2-tab="orders" onclick="M2.showTab('orders')">Purchase Orders</button>
              <button type="button" class="btn btn-sm btn-outline" data-m2-tab="suppliers" onclick="M2.showTab('suppliers')">Suppliers</button>
              <button type="button" class="btn btn-sm btn-outline" data-m2-tab="products" onclick="M2.showTab('products')">Products &amp; Packaging</button>
              <button type="button" class="btn btn-sm btn-outline" data-m2-tab="mappings" onclick="M2.showTab('mappings')">Supplier Mapping</button>
              <a href="{{ route('procurement.purchase-orders.export') }}" class="btn btn-sm btn-outline" id="m2-export-link" style="margin-left:auto;"><i data-lucide="download" style="width:13px;height:13px;"></i> Export CSV</a>
            </div>

            <div id="m2-tab-orders" class="m2-tab-panel" style="display:flex; flex-direction:column; gap:16px;">
              <div class="card">
                <div class="card-header">
                  <div>
                    <div class="card-title"><i data-lucide="file-plus-2" style="width: 15px; height: 15px; color: var(--sky-600);"></i> Create Purchase Requisition / Purchase Order (PO)</div>
                    <div class="card-desc">Order flavours &amp; Family Pack with live Pieces / Packets (36s) / Boxes (432s) conversion</div>
                  </div>
                </div>
                <div class="card-body" style="display: flex; flex-direction: column; gap: 12px;">
                  <form id="m2-po-form" onsubmit="handleCreatePO(event)" style="display: flex; flex-direction: column; gap: 11px;">
                    <input type="hidden" id="po-idempotency" value="">
                    <div class="form-grid">
                      <div class="form-group"><label class="form-label">Supplier</label><select id="po-supplier" class="control" required></select></div>
                      <div class="form-group"><label class="form-label">Destination Warehouse</label><select id="po-warehouse" class="control" required></select></div>
                      <div class="form-group">
                        <label class="form-label">Product / Flavour</label>
                        <select id="po-flavour" class="control" onchange="syncPOSizeOptions()" required></select>
                      </div>
                      <div class="form-group"><label class="form-label">Pack Size</label><select id="po-size" class="control" onchange="updatePOPreview()" required></select></div>
                    </div>
                    <div class="form-grid">
                      <div class="form-group"><label class="form-label">Entry Unit</label><select id="po-unit" class="control" onchange="updatePOPreview()"><option value="pcs" selected>Pieces / Packs (1 pc)</option><option value="packets">Packets (1 Pkt = 36 pcs)</option><option value="boxes">Boxes (1 Box = 432 pcs)</option></select></div>
                      <div class="form-group"><label class="form-label">Order Quantity</label><input type="number" id="po-qty" class="control num" min="1" value="" placeholder="Enter qty" oninput="updatePOPreview()" required /></div>
                      <div class="form-group"><label class="form-label">Purchase Cost (₹ / unit)</label><input type="number" id="po-rate" class="control num" min="0" step="0.01" value="" placeholder="Rate from mapping / product" oninput="updatePOPreview()" required /></div>
                      <div class="form-group"><label class="form-label">PO Total Amount</label><input type="text" id="po-total-display" class="control num" readonly value="₹0.00" /></div>
                      <div class="form-group"><button type="submit" class="btn btn-primary" style="width: 100%;"><i data-lucide="send" style="width: 14px; height: 14px;"></i> Submit PO</button></div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                      <button type="button" class="btn btn-sm btn-outline" onclick="M2.saveDraftFromForm()"><i data-lucide="save" style="width:13px;height:13px;"></i> Save Draft</button>
                    </div>
                  </form>

                  <div class="unit-strip">
                    <div class="unit-pill"><span class="unit-pill-label">1. Pieces</span><span class="unit-pill-val" id="po-prev-pcs">0 pcs</span></div>
                    <div class="unit-pill" style="background: var(--sky-50); border-color: #bae6fd;"><span class="unit-pill-label" style="color: var(--sky-700);">2. Packets (36s)</span><span class="unit-pill-val" style="color: var(--sky-700);" id="po-prev-pkts">0 Pkts + 0 pcs</span></div>
                    <div class="unit-pill" style="background: var(--emerald-50); border-color: #a7f3d0;"><span class="unit-pill-label" style="color: var(--emerald-600);">3. Boxes (432s)</span><span class="unit-pill-val" style="color: var(--emerald-600);" id="po-prev-boxes">0 Box, 0 Pkt, 0 pc</span></div>
                  </div>
                </div>
              </div>

              <div class="card">
                <div class="card-header">
                  <div><div class="card-title">Purchase Orders &amp; Supplier Payment Ledger</div><div class="card-desc">Track PO approval, GRN status, and supplier invoice payments</div></div>
                  <button class="btn btn-sm btn-indigo" type="button" onclick="openModal('supplier-pay-modal')"><i data-lucide="credit-card" style="width: 13px; height: 13px;"></i> Pay Supplier Invoice</button>
                </div>
                <div class="table-wrap" style="border: none; border-radius: 0;">
                  <table>
                    <thead>
                      <tr>
                        <th class="th-left">PO #</th>
                        <th class="th-left">Supplier &amp; Warehouse</th>
                        <th class="th-left">Product &amp; Size</th>
                        <th class="th-right">Pieces</th>
                        <th class="th-right">Packets</th>
                        <th class="th-right">Boxes</th>
                        <th class="th-right">Amount</th>
                        <th class="th-center">Status</th>
                        <th class="th-center">Action</th>
                      </tr>
                    </thead>
                    <tbody id="m2-po-body"><tr><td colspan="9" class="td-left" style="color:var(--text-muted);">Loading purchase orders…</td></tr></tbody>
                  </table>
                </div>
              </div>

              <div class="split-grid-2">
                <div class="card">
                  <div class="card-header"><div><div class="card-title">Supplier Performance &amp; Opening Balances</div><div class="card-desc">Live GRN A/P posts after Accounts (Module 9)</div></div></div>
                  <div class="table-wrap" style="border: none; border-radius: 0;">
                    <table>
                      <thead><tr><th class="th-left">Supplier</th><th class="th-right">On-Time %</th><th class="th-right">Opening Balance</th></tr></thead>
                      <tbody id="m2-sup-body"><tr><td colspan="3" class="td-left" style="color:var(--text-muted);">No suppliers yet.</td></tr></tbody>
                    </table>
                  </div>
                </div>
                <div class="card">
                  <div class="card-header"><div class="card-title">Purchase Returns &amp; Supplier Debit Notes</div></div>
                  <div class="table-wrap" style="border: none; border-radius: 0;">
                    <table>
                      <thead><tr><th class="th-left">Claim #</th><th class="th-left">Supplier &amp; Item</th><th class="th-right">Short/Dmg</th><th class="th-right">Credit Note</th></tr></thead>
                      <tbody id="m2-claim-body"></tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

            <div id="m2-tab-suppliers" class="m2-tab-panel" style="display:none; flex-direction:column; gap:16px;">
              <div class="card">
                <div class="card-header"><div class="card-title">Supplier Directory</div><button type="button" class="btn btn-sm btn-primary" onclick="M2.toggleSupplierForm(true)">+ Add Supplier</button></div>
                <div class="card-body" id="m2-supplier-form-wrap" style="display:none;">
                  <form id="m2-supplier-form" style="display:flex; flex-direction:column; gap:11px;" onsubmit="M2.saveSupplier(event)">
                    <div class="form-grid">
                      <div class="form-group"><label class="form-label">Supplier Code</label><input class="control" name="code" required></div>
                      <div class="form-group"><label class="form-label">Supplier Name</label><input class="control" name="name" required></div>
                      <div class="form-group"><label class="form-label">Contact Person</label><input class="control" name="contact_person"></div>
                      <div class="form-group"><label class="form-label">Mobile</label><input class="control" name="mobile"></div>
                      <div class="form-group"><label class="form-label">Email</label><input class="control" type="email" name="email"></div>
                      <div class="form-group"><label class="form-label">GSTIN</label><input class="control" name="gstin"></div>
                      <div class="form-group"><label class="form-label">PAN</label><input class="control" name="pan"></div>
                      <div class="form-group"><label class="form-label">Payment Terms</label><input class="control" name="payment_terms"></div>
                      <div class="form-group"><label class="form-label">Opening Balance</label><input class="control num" type="number" step="0.01" name="opening_balance" value="0"></div>
                      <div class="form-group"><label class="form-label">Bank Name</label><input class="control" name="bank_name"></div>
                      <div class="form-group"><label class="form-label">Bank Account</label><input class="control" name="bank_account_no"></div>
                      <div class="form-group"><label class="form-label">IFSC</label><input class="control" name="bank_ifsc"></div>
                    </div>
                    <div class="form-group"><label class="form-label">Address</label><textarea class="control" name="address" rows="2"></textarea></div>
                    <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="btn btn-outline" onclick="M2.toggleSupplierForm(false)">Cancel</button><button class="btn btn-primary" type="submit">Save Supplier</button></div>
                  </form>
                </div>
                <div class="table-wrap" style="border:none;border-radius:0;">
                  <table>
                    <thead><tr><th class="th-left">Code</th><th class="th-left">Name</th><th class="th-left">Contact</th><th class="th-right">Opening Bal</th><th class="th-center">Status</th></tr></thead>
                    <tbody id="m2-supplier-dir"></tbody>
                  </table>
                </div>
              </div>
            </div>

            <div id="m2-tab-products" class="m2-tab-panel" style="display:none; flex-direction:column; gap:16px;">
              <div class="split-grid-2">
                <div class="card">
                  <div class="card-header"><div class="card-title">Create Flavor</div></div>
                  <form class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveFlavor(event)">
                    <div class="form-group"><label class="form-label">Code</label><input class="control" name="code" required></div>
                    <div class="form-group"><label class="form-label">Name</label><input class="control" name="name" required></div>
                    <button class="btn btn-primary" type="submit">Save Flavor</button>
                  </form>
                </div>
                <div class="card">
                  <div class="card-header"><div class="card-title">Create Warehouse</div></div>
                  <form class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveWarehouse(event)">
                    <div class="form-group"><label class="form-label">Code</label><input class="control" name="code" required></div>
                    <div class="form-group"><label class="form-label">Name</label><input class="control" name="name" required></div>
                    <div class="form-group"><label class="form-label">Location</label><input class="control" name="location"></div>
                    <button class="btn btn-primary" type="submit">Save Warehouse</button>
                  </form>
                </div>
              </div>
              <div class="split-grid-2">
                <div class="card">
                  <div class="card-header"><div class="card-title">Create Size</div></div>
                  <form id="m2-size-form" class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveSize(event)">
                    <input type="hidden" name="id" id="m2-size-id" value="">
                    <div class="form-group"><label class="form-label">Size Code</label><input class="control" name="code" id="m2-size-code" required></div>
                    <div class="form-group"><label class="form-label">Size Name</label><input class="control" name="name" id="m2-size-name" required></div>
                    <div class="form-group"><label class="form-label">Volume (ML)</label><input class="control num" type="number" min="1" step="1" name="volume_ml" id="m2-size-volume" placeholder="e.g. 40"></div>
                    <button class="btn btn-primary" type="submit" id="m2-size-submit">Save Size</button>
                    <button class="btn btn-outline" type="button" id="m2-size-cancel" style="display:none;" onclick="M2.resetSizeForm()">Cancel Edit</button>
                  </form>
                </div>
                <div class="card">
                  <div class="card-header"><div class="card-title">Create Category</div></div>
                  <form id="m2-category-form" class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveCategory(event)">
                    <input type="hidden" name="id" id="m2-category-id" value="">
                    <div class="form-group"><label class="form-label">Category Code</label><input class="control" name="code" id="m2-category-code" required></div>
                    <div class="form-group"><label class="form-label">Category Name</label><input class="control" name="name" id="m2-category-name" required></div>
                    <button class="btn btn-primary" type="submit" id="m2-category-submit">Save Category</button>
                    <button class="btn btn-outline" type="button" id="m2-category-cancel" style="display:none;" onclick="M2.resetCategoryForm()">Cancel Edit</button>
                  </form>
                </div>
              </div>
              <div class="split-grid-2">
                <div class="card">
                  <div class="card-header"><div class="card-title">Size Directory</div></div>
                  <div class="table-wrap" style="border:none;border-radius:0;">
                    <table>
                      <thead><tr><th class="th-left">Code</th><th class="th-left">Name</th><th class="th-right">Volume</th><th class="th-center">Status</th><th class="th-center">Actions</th></tr></thead>
                      <tbody id="m2-size-dir"></tbody>
                    </table>
                  </div>
                </div>
                <div class="card">
                  <div class="card-header"><div class="card-title">Category Directory</div></div>
                  <div class="table-wrap" style="border:none;border-radius:0;">
                    <table>
                      <thead><tr><th class="th-left">Code</th><th class="th-left">Name</th><th class="th-center">Status</th><th class="th-center">Actions</th></tr></thead>
                      <tbody id="m2-category-dir"></tbody>
                    </table>
                  </div>
                </div>
              </div>
              <div class="card">
                <div class="card-header"><div class="card-title">Create Product + Packaging Conversion</div></div>
                <form class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveProduct(event)">
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Product Code</label><input class="control" name="product_code" required></div>
                    <div class="form-group"><label class="form-label">SKU</label><input class="control" name="sku" required></div>
                    <div class="form-group"><label class="form-label">Name</label><input class="control" name="name" required></div>
                    <div class="form-group"><label class="form-label">Flavor</label><select class="control" name="flavor_id" id="m2-prod-flavor" required></select></div>
                    <div class="form-group"><label class="form-label">Size</label><select class="control" name="size_id" id="m2-prod-size" required></select></div>
                    <div class="form-group"><label class="form-label">Category</label><select class="control" name="category_id" id="m2-prod-category"></select></div>
                    <div class="form-group"><label class="form-label">Selling Price</label><input class="control num" type="number" step="0.01" name="selling_price" required></div>
                    <div class="form-group"><label class="form-label">MRP</label><input class="control num" type="number" step="0.01" name="mrp" required></div>
                    <div class="form-group"><label class="form-label">Purchase Rate / pc</label><input class="control num" type="number" step="0.0001" name="purchase_rate" required></div>
                    <div class="form-group"><label class="form-label">Cost / pc</label><input class="control num" type="number" step="0.0001" name="cost_per_piece" required></div>
                    <div class="form-group"><label class="form-label">Pieces / Packet</label><input class="control num" type="number" min="1" name="pieces_per_packet" value="36" required></div>
                    <div class="form-group"><label class="form-label">Packets / Box</label><input class="control num" type="number" min="1" name="packets_per_box" value="12" required></div>
                    <div class="form-group"><label class="form-label">Reorder Level</label><input class="control num" type="number" min="0" name="reorder_level" value="0"></div>
                    <div class="form-group"><label class="form-label">Barcode</label><input class="control" name="barcode"></div>
                  </div>
                  <button class="btn btn-primary" type="submit">Save Product</button>
                </form>
              </div>
              <div class="card">
                <div class="card-header"><div class="card-title">Product Catalog</div></div>
                <div class="table-wrap" style="border:none;border-radius:0;">
                  <table>
                    <thead><tr><th class="th-left">SKU</th><th class="th-left">Name</th><th class="th-right">MRP</th><th class="th-right">Packaging</th><th class="th-center">Status</th></tr></thead>
                    <tbody id="m2-product-dir"></tbody>
                  </table>
                </div>
              </div>
            </div>

            <div id="m2-tab-mappings" class="m2-tab-panel" style="display:none; flex-direction:column; gap:16px;">
              <div class="card">
                <div class="card-header"><div class="card-title">Supplier ↔ Product Mapping &amp; Rates</div></div>
                <form class="card-body" style="display:flex;flex-direction:column;gap:11px;" onsubmit="M2.saveMapping(event)">
                  <div class="form-grid">
                    <div class="form-group"><label class="form-label">Supplier</label><select class="control" name="supplier_id" id="m2-map-supplier" required></select></div>
                    <div class="form-group"><label class="form-label">Product</label><select class="control" name="product_id" id="m2-map-product" required></select></div>
                    <div class="form-group"><label class="form-label">Supplier SKU</label><input class="control" name="supplier_sku"></div>
                    <div class="form-group"><label class="form-label">Rate / Piece</label><input class="control num" type="number" step="0.0001" name="rate_per_piece" id="m2-map-rate" required oninput="M2.syncMapRates()"></div>
                    <div class="form-group"><label class="form-label">Pieces / Packet</label><input class="control num" type="number" min="1" name="pieces_per_packet" id="m2-map-ppp" value="36" required oninput="M2.syncMapRates()"></div>
                    <div class="form-group"><label class="form-label">Packets / Box</label><input class="control num" type="number" min="1" name="packets_per_box" id="m2-map-ppb" value="12" required oninput="M2.syncMapRates()"></div>
                    <div class="form-group"><label class="form-label">Rate / Packet</label><input class="control num" type="number" step="0.0001" name="rate_per_packet" id="m2-map-rate-pkt" required></div>
                    <div class="form-group"><label class="form-label">Rate / Box</label><input class="control num" type="number" step="0.0001" name="rate_per_box" id="m2-map-rate-box" required></div>
                    <div class="form-group"><label class="form-label">MOQ</label><input class="control num" type="number" min="1" name="min_order_qty" value="1"></div>
                    <div class="form-group"><label class="form-label">Order Unit</label><select class="control" name="order_unit"><option value="pcs">pcs</option><option value="packets">packets</option><option value="boxes">boxes</option></select></div>
                    <div class="form-group"><label class="form-label">Lead Time (days)</label><input class="control num" type="number" min="0" name="lead_time_days" value="3"></div>
                    <div class="form-group"><label class="form-label">Effective Date</label><input class="control" type="date" name="effective_date" id="m2-map-effective"></div>
                  </div>
                  <button class="btn btn-primary" type="submit">Save Mapping</button>
                </form>
              </div>
              <div class="card">
                <div class="card-header"><div class="card-title">Active Mappings</div></div>
                <div class="table-wrap" style="border:none;border-radius:0;">
                  <table>
                    <thead><tr><th class="th-left">Supplier</th><th class="th-left">Product</th><th class="th-right">Rate/pc</th><th class="th-right">Pkt/Box</th><th class="th-center">Status</th></tr></thead>
                    <tbody id="m2-map-dir"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>
