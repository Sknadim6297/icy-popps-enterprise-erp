(() => {
  const section = document.getElementById('view-mod10');
  const entry = document.getElementById('exp-entry');
  const filters = document.getElementById('exp-filters');
  const reversal = document.getElementById('exp-reversal');
  const modal = document.getElementById('exp-reverse-modal');
  const status = document.getElementById('exp-status');
  const reverseError = document.getElementById('exp-reverse-error');
  const ledgerBody = document.getElementById('m10-exp-body');
  let ledger;
  let requestKey;
  let selectedExpense;
  let appliedFilters = new URLSearchParams();
  let ledgerRevision = 0;

  const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[char]);
  const money = value => {
    const [whole, fraction = ''] = String(value).split('.');
    return '₹' + BigInt(whole || 0).toLocaleString('en-IN') + '.' + fraction.padEnd(2, '0');
  };
  const today = () => {
    const local = new Date();
    local.setMinutes(local.getMinutes() - local.getTimezoneOffset());
    return local.toISOString().slice(0, 10);
  };

  async function request(url, data) {
    const headers = { Accept: 'application/json' };
    const options = { credentials: 'same-origin', headers };
    if (data) {
      options.method = 'POST';
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
      options.body = JSON.stringify(data);
    }
    const response = await fetch(url, options);
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(Object.values(body.errors || {}).flat()[0]
        || (response.status < 500 && body.message) || 'Unable to complete the expense request.');
    }
    return body;
  }

  function fill(select, rows, placeholder, allow = () => true) {
    const selected = select.value;
    select.replaceChildren(new Option(placeholder, ''));
    for (const row of rows) {
      const enabled = allow(row);
      const option = new Option(enabled ? row.name : row.name + ' (payroll only)', String(row.id));
      option.disabled = !enabled;
      select.add(option);
    }
    if (Array.from(select.options).some(option => option.value === selected && !option.disabled)) select.value = selected;
  }

  function loadAssets() {
    const branch = entry.elements.branch_id.value;
    fill(entry.elements.asset, (ledger?.assets || []).filter(row => String(row.branch_id) === branch), 'General / Branch');
  }

  function showStatus(element, message) {
    element.textContent = message;
    element.hidden = !message;
  }

  function render() {
    document.getElementById('exp-entry-card').hidden = !ledger.can_post;
    filters.classList.remove('hidden');
    fill(entry.elements.category_id, ledger.categories, 'Select category', row => Boolean(Number(row.allows_manual_posting)));
    fill(entry.elements.branch_id, ledger.branches.filter(row => row.is_active), 'Select branch');
    fill(entry.elements.department_id, ledger.departments.filter(row => Boolean(Number(row.is_active))), 'Select department');
    fill(entry.elements.payment_account_id, ledger.payment_accounts, 'Select payment account');
    loadAssets();
    fill(filters.elements.category_id, ledger.categories, 'All categories');
    fill(filters.elements.branch_id, ledger.branches, 'All branches');
    fill(filters.elements.department_id, ledger.departments, 'All departments');
    fill(filters.elements.asset, ledger.filter_assets, 'All assets');

    const page = ledger.ledger;
    document.getElementById('m10-summary-line').textContent =
      ledger.totals.count + ' voucher(s) · Filtered unreversed total: ' + money(ledger.totals.amount);
    ledgerBody.innerHTML = page.data.map(row => {
      const reversed = Boolean(row.reversal_journal_id);
      const action = reversed
        ? '<span class="badge badge-rose">Reversed</span><br><small>' + escape(row.reversal_date) + '</small>'
        : ledger.can_reverse ? '<button type="button" class="btn btn-xs btn-outline" data-reverse-expense="' + escape(row.id) + '">Reverse</button>' : '—';
      return '<tr><td><strong>' + escape(row.voucher_number) + '</strong><br><small>' + escape(row.expense_date) + '</small></td>'
        + '<td><span class="badge badge-amber">' + escape(row.category) + '</span></td>'
        + '<td><strong>' + escape(row.branch) + '</strong><br><small>' + escape(row.department) + '</small></td>'
        + '<td>' + escape(row.asset_label || 'General / Branch') + '</td>'
        + '<td style="white-space:normal">' + escape(row.narration)
        + (row.bill_reference ? '<br><small>Bill: ' + escape(row.bill_reference) + '</small>' : '')
        + '<br><small>By ' + escape(row.creator) + '</small>'
        + (reversed ? '<br><small>' + escape(row.reversal_note) + '</small>' : '') + '</td>'
        + '<td>' + escape(row.payment_account) + '</td>'
        + '<td class="td-right num">' + escape(money(row.amount)) + '</td><td>' + action + '</td></tr>';
    }).join('') || '<tr><td colspan="8">No expense vouchers match these filters.</td></tr>';

    document.getElementById('exp-pages').hidden = page.last_page <= 1;
    document.getElementById('exp-page-label').textContent = 'Page ' + page.current_page + ' of ' + page.last_page;
    document.getElementById('exp-previous').disabled = page.current_page <= 1;
    document.getElementById('exp-next').disabled = page.current_page >= page.last_page;
  }

  async function refresh(page = 1) {
    const revision = ++ledgerRevision;
    const query = new URLSearchParams(appliedFilters);
    query.set('page', page);
    try {
      const payload = await request(section.dataset.payload + '?' + query);
      if (revision !== ledgerRevision) return;
      ledger = payload;
      render();
    } catch (error) {
      if (revision === ledgerRevision) showStatus(status, error.message);
    }
  }

  function newRequestKey() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    return Array.from(bytes, (byte, index) => ([4, 6, 8, 10].includes(index) ? '-' : '') + byte.toString(16).padStart(2, '0')).join('');
  }

  function reportsChanged(message) {
    showStatus(status, message);
    void window.refreshDashboardFinancials?.();
    if (window.M9?.data) window.M9.refresh().catch(() => {});
  }

  entry.elements.expense_date.value = today();
  entry.elements.branch_id.addEventListener('change', loadAssets);
  entry.addEventListener('reset', () => {
    requestKey = null;
    queueMicrotask(() => {
      entry.elements.expense_date.value = today();
      loadAssets();
    });
  });
  entry.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = entry.querySelector('[type="submit"]');
    if (submit.disabled) return;
    submit.disabled = true;
    entry.querySelector('[type="reset"]').disabled = true;
    try {
      requestKey ||= newRequestKey();
      const data = Object.fromEntries(new FormData(entry));
      const result = await request(section.dataset.post, { ...data, request_key: requestKey });
      entry.reset();
      reportsChanged('Posted ' + result.voucher_number + '.');
      void refresh();
    } catch (error) {
      showStatus(status, error.message);
    } finally {
      submit.disabled = false;
      entry.querySelector('[type="reset"]').disabled = false;
    }
  });

  filters.addEventListener('submit', event => {
    event.preventDefault();
    showStatus(status, '');
    appliedFilters = new URLSearchParams(Array.from(new FormData(filters)).filter(([, value]) => value !== ''));
    void refresh();
  });
  document.getElementById('exp-previous').addEventListener('click', () => { void refresh(ledger.ledger.current_page - 1); });
  document.getElementById('exp-next').addEventListener('click', () => { void refresh(ledger.ledger.current_page + 1); });

  ledgerBody.addEventListener('click', event => {
    const id = event.target.closest('[data-reverse-expense]')?.dataset.reverseExpense;
    if (!id) return;
    selectedExpense = ledger.ledger.data.find(row => String(row.id) === id);
    if (!selectedExpense) return;
    reversal.reset();
    showStatus(reverseError, '');
    document.getElementById('exp-reverse-voucher').textContent = selectedExpense.voucher_number;
    reversal.elements.reversal_date.min = selectedExpense.expense_date;
    reversal.elements.reversal_date.value = [today(), selectedExpense.expense_date].sort()[1];
    modal.classList.add('open');
    reversal.elements.reason.focus();
  });
  const cancel = document.getElementById('exp-reverse-cancel');
  cancel.addEventListener('click', () => modal.classList.remove('open'));
  modal.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !cancel.disabled) modal.classList.remove('open');
  });
  reversal.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = reversal.querySelector('[type="submit"]');
    if (submit.disabled || !selectedExpense) return;
    submit.disabled = cancel.disabled = true;
    try {
      const url = section.dataset.reverse.replace('__expense__', encodeURIComponent(selectedExpense.id));
      const result = await request(url, Object.fromEntries(new FormData(reversal)));
      modal.classList.remove('open');
      reportsChanged('Reversed ' + result.voucher_number + '.');
      void refresh(ledger.ledger.current_page);
    } catch (error) {
      showStatus(reverseError, error.message);
    } finally {
      submit.disabled = cancel.disabled = false;
    }
  });

  window.M10 = {
    activate(module) {
      if (module === 'mod10') void refresh(ledger?.ledger.current_page);
    },
  };
})();
