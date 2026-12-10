<section id="view-mod10" class="module-section hidden" style="display:flex;flex-direction:column;gap:16px"
  data-payload="{{ route('expenses.payload') }}" data-post="{{ route('expenses.post') }}"
  data-reverse="{{ route('expenses.reverse', ['expense' => '__expense__']) }}">
  <div class="card" id="exp-entry-card" hidden>
    <div class="card-header">
      <div>
        <div class="card-title"><i data-lucide="wallet" style="width:15px;height:15px;color:var(--rose-600)"></i> Record Business Expense</div>
        <div class="card-desc">Posted expenses appear in the Module 9 ledger and P&amp;L.</div>
      </div>
    </div>
    <form id="exp-entry" class="card-body" style="display:flex;flex-direction:column;gap:11px">
      <div class="form-grid">
        <label class="form-group"><span class="form-label">Expense Category</span><select name="category_id" class="control" required></select></label>
        <label class="form-group"><span class="form-label">Branch / Location</span><select name="branch_id" class="control" required></select></label>
        <label class="form-group"><span class="form-label">Department</span><select name="department_id" class="control" required></select></label>
        <label class="form-group"><span class="form-label">Cart / Freezer Tag</span><select name="asset" class="control"></select></label>
      </div>
      <div class="form-grid">
        <label class="form-group"><span class="form-label">Date</span><input type="date" name="expense_date" class="control" required></label>
        <label class="form-group"><span class="form-label">Amount (₹)</span><input type="number" name="amount" class="control num" min="0.01" max="999999999999.99" step="0.01" required></label>
        <label class="form-group"><span class="form-label">Paid From Account</span><select name="payment_account_id" class="control" required></select></label>
        <label class="form-group"><span class="form-label">Bill Reference</span><input name="bill_reference" class="control" maxlength="120"></label>
        <label class="form-group"><span class="form-label">Narration</span><input name="narration" class="control" maxlength="450" required></label>
        <div class="form-group" style="display:flex;gap:8px;align-items:end">
          <button type="submit" class="btn btn-primary">Record Expense</button>
          <button type="reset" class="btn btn-outline">Clear</button>
        </div>
      </div>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div><div class="card-title">Expense Ledger</div><div class="card-desc" id="m10-summary-line" aria-live="polite"></div></div>
    </div>
    <form id="exp-filters" class="card-body form-grid hidden">
      <label class="form-group"><span class="form-label">Category</span><select name="category_id" class="control"></select></label>
      <label class="form-group"><span class="form-label">Branch</span><select name="branch_id" class="control"></select></label>
      <label class="form-group"><span class="form-label">Department</span><select name="department_id" class="control"></select></label>
      <label class="form-group"><span class="form-label">Asset</span><select name="asset" class="control"></select></label>
      <label class="form-group"><span class="form-label">From</span><input type="date" name="from" class="control"></label>
      <label class="form-group"><span class="form-label">To</span><input type="date" name="to" class="control"></label>
      <div class="form-group"><button class="btn btn-outline">Apply Filters</button></div>
    </form>
    <div class="card-body" id="exp-status" role="status" hidden></div>
    <div class="table-wrap" style="border:none;border-radius:0">
      <table>
        <thead><tr>
          <th>Voucher / Date</th><th>Category</th><th>Branch &amp; Department</th><th>Cart / Asset</th>
          <th>Narration / Bill Ref</th><th>Paid Via</th><th class="th-right">Amount (₹)</th><th>Action</th>
        </tr></thead>
        <tbody id="m10-exp-body"></tbody>
      </table>
    </div>
    <div class="card-body" id="exp-pages" hidden>
      <button id="exp-previous" class="btn btn-xs btn-outline" type="button">Previous</button>
      <span id="exp-page-label" aria-live="polite"></span>
      <button id="exp-next" class="btn btn-xs btn-outline" type="button">Next</button>
    </div>
  </div>
  <div id="exp-reverse-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="exp-reverse-title">
    <div class="modal-box">
      <div class="card-header"><div class="card-title" id="exp-reverse-title">Reverse Expense</div></div>
      <form id="exp-reversal" class="card-body form-grid">
        <div id="exp-reverse-voucher" class="callout callout-amber"></div>
        <label class="form-group"><span class="form-label">Reversal date</span><input type="date" name="reversal_date" class="control" required></label>
        <label class="form-group" style="grid-column:1/-1"><span class="form-label">Reason</span><textarea name="reason" class="control" maxlength="440" required></textarea></label>
        <div id="exp-reverse-error" role="status" hidden></div>
        <div class="m7-dialog-actions">
          <button type="button" id="exp-reverse-cancel" class="btn btn-outline">Cancel</button>
          <button type="submit" class="btn btn-danger">Confirm Reversal</button>
        </div>
      </form>
    </div>
  </div>
</section>
