const PCS_PER_PACKET = 36;
    const PACKETS_PER_BOX = 12;
    const PCS_PER_BOX = 432;

    const MODULE_META = {
      mod1:  { num: '01', group: 'Supply Chain & Cold Ops', title: 'Admin & Business', docTitle: '1. Admin & Business Management' },
      mod2:  { num: '02', group: 'Supply Chain & Cold Ops', title: 'Supplier & Purchase', docTitle: '2. Supplier & Purchase Management' },
      mod3:  { num: '03', group: 'Supply Chain & Cold Ops', title: 'GRN & Liquid Stock', docTitle: '3. Receiving (GRN) & Liquid Inventory' },
      mod4:  { num: '04', group: 'Supply Chain & Cold Ops', title: 'Freezer & Freezing', docTitle: '4. Freezer & Freezing Management (Stock Processing)' },
      mod5:  { num: '05', group: 'Supply Chain & Cold Ops', title: 'Frozen Warehouse', docTitle: '5. Frozen Stock & Warehouse Management' },
      mod6:  { num: '06', group: 'Sales, Partners & Finance', title: 'Cart & Field Sales', docTitle: '6. Cart & Field Sales Management' },
      mod7:  { num: '07', group: 'Sales, Partners & Finance', title: 'Counter Direct POS', docTitle: '7. Counter / Direct Sales (POS)' },
      mod8:  { num: '08', group: 'Sales, Partners & Finance', title: 'Franchise & Partners', docTitle: '8. Franchise & Business Partner Management' },
      mod9:  { num: '09', group: 'Sales, Partners & Finance', title: 'Accounts', docTitle: '9. Accounts & Finance Management (Double-Entry)' },
      mod10: { num: '10', group: 'Sales, Partners & Finance', title: 'Expense & Cost Mgmt', docTitle: '10. Expense & Cost Management' },
      mod11: { num: '11', group: 'Workforce, Targets & BI', title: 'HR & Employees', docTitle: '11. HR & Employee Management' },
      mod12: { num: '12', group: 'Workforce, Targets & BI', title: 'Recruitment & Leads', docTitle: '12. Recruitment & HR Lead Management' },
      mod13: { num: '13', group: 'Workforce, Targets & BI', title: 'Salary & Incentives', docTitle: '13. Salary, Incentive & Payroll Management' },
      mod14: { num: '14', group: 'Workforce, Targets & BI', title: 'Sales Targets & KPI', docTitle: '14. Sales Target & Performance Management' },
      mod15: { num: '15', group: 'Workforce, Targets & BI', title: 'Reports & BI Suite', docTitle: '15. Reporting & Business Intelligence (BI)' },
      mod16: { num: '16', group: 'Workforce, Targets & BI', title: 'Audit & Approvals', docTitle: '16. Audit, Security & Approval Management' }
    };

    // Runtime business data starts empty — Modules 2–5 hydrate from Laravel/MySQL(SQLite).
    // The original HTML prototype retains demo arrays for design reference only.
    const INITIAL_FROZEN_ZONES = [];

    function buildCartRows(_preset) {
      return [];
    }

    function emptyErpState() {
      return {
        activeModule: 'mod1',
        activeRole: 'Business Owner',
        maskFinancials: false,
        selectedPOSId: null,
        activeCartVid: null,
        purchaseOrders: [],
        suppliers: [],
        claims: [],
        liquidInventory: [],
        freezers: [],
        freezingBatches: [],
        frozenZones: [],
        cartShifts: {},
        posBills: [],
        posCashTotals: { Cash: 0, UPI: 0, Card: 0 },
        franchises: [],
        accounts: [],
        journals: [],
        expenses: [],
        employees: [],
        candidates: [],
        targets: [],
        governanceApprovals: [],
        editHistory: [],
        auditLogs: [],
        wastagePcs: 0,
        wastageValue: 0
      };
    }

    const INITIAL_STATE = emptyErpState();

    let state = emptyErpState();
    // Expose for Module 2–5 Laravel bridges (sidebar badges + cross-module sync)
    window.state = state;
    window.emptyErpState = emptyErpState;

    /* =========================================================================
       CORE HELPERS & DOUBLE-ENTRY ACCOUNTING
       ========================================================================= */
    function getLiveFrozenPcs(item) {
      if (!item) return 0;
      // Treat numeric 0 as a real value — never use truthy checks that keep a stale KPI.
      if (item.live !== undefined && item.live !== null && item.live !== '') {
        return Math.max(0, Number(item.live));
      }
      return Math.max(0, (Number(item.existing) || 0) + (Number(item.added) || 0) - (Number(item.netSale) || 0));
    }

    /**
     * Header Liquid / Frozen chips + related sidebar badges.
     * Always writes the DOM — including when totals are 0 (zero must not be treated as falsy).
     * @param {{ liquid_pcs?: number, frozen_pcs?: number, running_batches?: number, frozen_boxes?: number }} [opts]
     */
    function syncInventoryHeaderKpis(opts = {}) {
      const liqList = (window.state && window.state.liquidInventory) ? window.state.liquidInventory : [];
      const frzList = (window.state && window.state.frozenZones) ? window.state.frozenZones : [];
      const batchList = (window.state && window.state.freezingBatches) ? window.state.freezingBatches : [];

      const liqPcs = (opts.liquid_pcs !== undefined && opts.liquid_pcs !== null)
        ? Math.max(0, Number(opts.liquid_pcs) || 0)
        : liqList.reduce((s, i) => s + Number(i.pcs || 0), 0);
      const frzPcs = (opts.frozen_pcs !== undefined && opts.frozen_pcs !== null)
        ? Math.max(0, Number(opts.frozen_pcs) || 0)
        : frzList.reduce((s, i) => s + getLiveFrozenPcs(i), 0);

      const liqEl = document.getElementById('top-liq-pcs');
      if (liqEl) liqEl.textContent = `${liqPcs.toLocaleString('en-IN')} pcs`;
      const frzEl = document.getElementById('top-frz-pcs');
      if (frzEl) frzEl.textContent = `${frzPcs.toLocaleString('en-IN')} pcs`;

      const runBadge = document.getElementById('sb-frz');
      if (runBadge) {
        const running = (opts.running_batches !== undefined && opts.running_batches !== null)
          ? Math.max(0, Number(opts.running_batches) || 0)
          : batchList.filter((b) => {
              const st = String(b.status || b.status_label || '').toLowerCase().replace(/\s+/g, '_');
              return st !== 'ready';
            }).length;
        runBadge.textContent = `${running} Run`;
      }

      const boxBadge = document.getElementById('sb-frozen');
      if (boxBadge) {
        const boxes = (opts.frozen_boxes !== undefined && opts.frozen_boxes !== null)
          ? Math.max(0, Number(opts.frozen_boxes) || 0)
          : Math.floor(frzPcs / PCS_PER_BOX);
        boxBadge.textContent = `${boxes} Box`;
      }

      return { liquid_pcs: liqPcs, frozen_pcs: frzPcs };
    }
    window.syncInventoryHeaderKpis = syncInventoryHeaderKpis;
    window.getLiveFrozenPcs = getLiveFrozenPcs;

    function convertUnits(totalPcs) {
      const pcs = Math.max(0, Math.floor(Number(totalPcs) || 0));
      const pkts = Math.floor(pcs / PCS_PER_PACKET);
      const remPkts = pcs % PCS_PER_PACKET;
      const boxes = Math.floor(pcs / PCS_PER_BOX);
      const remBoxes = pcs % PCS_PER_BOX;
      return {
        pcs,
        pktsText: `${pkts} Pkts + ${remPkts} pcs`,
        boxesText: `${boxes} Box, ${Math.floor(remBoxes / PCS_PER_PACKET)} Pkt, ${remBoxes % PCS_PER_PACKET} pc`
      };
    }

    function fmtINR(val) {
      if (state.maskFinancials) return '₹••,•••';
      return '₹' + Number(val || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    function toast(title, msg, kind = 'ok') {
      const stack = document.getElementById('toast-stack');
      const el = document.createElement('div');
      el.className = `toast-item ${kind === 'warn' ? 'warn' : kind === 'info' ? 'info' : ''}`;
      el.innerHTML = `<div><div style="font-size:12px;font-weight:700;">${title}</div><div style="font-size:11px;color:#cbd5e1;margin-top:2px;">${msg}</div></div><button onclick="this.parentElement.remove()" style="background:none;border:none;color:#94a3b8;cursor:pointer;font-weight:700;">✕</button>`;
      stack.appendChild(el);
      setTimeout(() => { if (el.parentElement) el.remove(); }, 4000);
    }

    function addAudit(user, msg) {
      const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      state.auditLogs.unshift({ time, user, msg });
    }

    function postDoubleEntry(source, drAccName, crAccName, amount, narration) {
      const amt = Number(Number(amount).toFixed(2));
      if (amt <= 0) return;
      const drAcc = state.accounts.find(a => a.name === drAccName);
      const crAcc = state.accounts.find(a => a.name === crAccName);
      if (drAcc) drAcc.balance += (drAcc.normal === 'Dr') ? amt : -amt;
      if (crAcc) crAcc.balance += (crAcc.normal === 'Cr') ? amt : -amt;
      state.journals.unshift({
        id: `JV-${9001 + state.journals.length}`,
        date: '2026-12-02',
        source,
        dr: drAccName,
        cr: crAccName,
        amount: amt,
        narration,
        recon: true
      });
    }

    function openModal(id) { document.getElementById(id).classList.add('open'); }
    function closeModal(id) { document.getElementById(id).classList.remove('open'); }
    function toggleSidebar(open) {
      const sidebar = document.getElementById('sidebar');
      const overlay = document.getElementById('sidebar-overlay');
      if (!sidebar) return;
      sidebar.classList.toggle('open', open);
      if (overlay) overlay.classList.toggle('open', open);
    }

    function toggleSidebarCollapse() {
      const shell = document.querySelector('.app-shell');
      if (!shell) return;
      // On mobile drawer mode, open/close instead of collapsing.
      if (window.matchMedia('(max-width: 1024px)').matches) {
        const isOpen = document.getElementById('sidebar')?.classList.contains('open');
        toggleSidebar(!isOpen);
        return;
      }
      shell.classList.toggle('sidebar-collapsed');
      localStorage.setItem('erp.sidebarCollapsed', shell.classList.contains('sidebar-collapsed') ? '1' : '0');
      if (window.lucide) lucide.createIcons();
    }

    function toggleUserMenu(event) {
      if (event) event.stopPropagation();
      const menu = document.getElementById('user-menu-dropdown');
      const btn = document.getElementById('user-menu-btn');
      if (!menu || !btn) return;
      const willOpen = menu.hasAttribute('hidden');
      if (willOpen) menu.removeAttribute('hidden');
      else menu.setAttribute('hidden', '');
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (window.lucide) lucide.createIcons();
    }

    function closeUserMenu() {
      const menu = document.getElementById('user-menu-dropdown');
      const btn = document.getElementById('user-menu-btn');
      if (menu) menu.setAttribute('hidden', '');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    document.addEventListener('click', (e) => {
      const wrap = document.getElementById('user-menu');
      if (wrap && !wrap.contains(e.target)) closeUserMenu();
    });

    function switchModule(modKey) {
      if (!MODULE_META[modKey]) {
        modKey = 'mod1';
      }
      state.activeModule = modKey;
      document.querySelectorAll('.module-section').forEach(s => s.classList.add('hidden'));
      const view = document.getElementById(`view-${modKey}`);
      if (view) view.classList.remove('hidden');

      document.querySelectorAll('.nav-item').forEach(b => b.classList.remove('active'));
      const nb = document.getElementById(`nav-${modKey}`);
      if (nb) nb.classList.add('active');

      const meta = MODULE_META[modKey] || MODULE_META.mod1;
      const numEl = document.getElementById('topbar-mod-num');
      const groupEl = document.getElementById('topbar-group');
      const title = document.getElementById('topbar-title');
      if (numEl) numEl.textContent = meta.num;
      if (groupEl) groupEl.textContent = meta.group;
      if (title) title.textContent = meta.title;
      document.title = `${meta.docTitle || meta.title} — Icy Popps ERP`;
      closeUserMenu();
      toggleSidebar(false);
      refreshAll();
      window.M10?.activate(modKey);
      void refreshDashboardFinancials();
      if (modKey === 'mod1') void refreshDashboardOperatingCounts();
      if (modKey === 'mod7' && window.CounterPOS) window.CounterPOS.boot();
      if (window.lucide) lucide.createIcons();
    }

    function changeActiveRole() {
      // Session RBAC is server-side only. Header role display is read-only for Modules 1–5.
      toast('Session Role Locked', 'Permissions come from your logged-in account. The header role selector cannot grant access.', 'info');
    }

    function toggleFinancialMask() {
      state.maskFinancials = !state.maskFinancials;
      toast(state.maskFinancials ? 'Financials Masked' : 'Financials Unmasked', state.maskFinancials ? 'Sensitive currency figures hidden.' : 'Currency figures visible.', 'info');
      refreshAll();
    }

    function switchM9Tab(t) {
      ['gl', 'tb', 'pl', 'bs'].forEach(k => {
        document.getElementById(`m9-tab-${k}`).classList.toggle('active', k === t);
        document.getElementById(`m9-panel-${k}`).classList.toggle('hidden', k !== t);
      });
    }

    async function resetDemoData() {
      state = emptyErpState();
      window.state = state;
      const roleSel = document.getElementById('active-role-select');
      if (roleSel) roleSel.value = state.activeRole;
      toast('Client Cache Cleared', 'In-browser demo cache cleared. Reloading live database modules…', 'info');
      refreshAll();
      if (window.M2?.boot) await window.M2.boot();
      if (window.M3?.boot) await window.M3.boot();
      if (window.M4?.boot) await window.M4.boot();
      if (window.M5?.boot) await window.M5.boot();
      window.M10?.activate(state.activeModule);
      void refreshDashboardFinancials();
      if (state.activeModule === 'mod1') void refreshDashboardOperatingCounts();
      refreshAll();
    }

    function blockUnimplemented(moduleLabel) {
      toast('Backend Pending', `${moduleLabel} is not database-backed yet. No simulated transaction was posted.`, 'warn');
      return false;
    }

    function exportBackupJSON() {
      const a = document.createElement('a');
      a.href = 'data:text/json;charset=utf-8,' + encodeURIComponent(JSON.stringify(state, null, 2));
      a.download = 'icy-popps-16mod-erp-backup.json';
      document.body.appendChild(a);
      a.click();
      a.remove();
      toast('Backup Exported', 'Downloaded complete 16-module JSON snapshot.', 'ok');
    }

    /* =========================================================================
       MODULE 1: ADMIN & EXECUTIVE DASHBOARD
       ========================================================================= */
    let dashboardFinancials = null;
    let dashboardOperatingCounts = null;
    let financialRequest = 0;
    let operatingRequest = 0;

    function renderDashboardFinancials() {
      const report = dashboardFinancials;
      const rev = report ? Number(report.revenue) : state.accounts.find(a => a.code === '4010')?.balance || 0;
      const cogs = state.accounts.find(a => a.code === '5010')?.balance || 0;
      const opex = report ? Number(report.operating_expenses) : state.accounts.find(a => a.code === '5020')?.balance || 0;
      const grossProfit = report ? Number(report.gross_profit) : rev - cogs;
      const netProfit = report ? Number(report.net_profit) : grossProfit - opex;

      document.getElementById('m1-kpi-rev').textContent = fmtINR(rev);
      document.getElementById('m1-kpi-gp').textContent = fmtINR(grossProfit);
      document.getElementById('m1-kpi-gp-margin').textContent = `Margin: ${rev > 0 ? ((grossProfit / rev) * 100).toFixed(1) : 0}% (Rev − COGS)`;
      document.getElementById('m1-kpi-exp').textContent = fmtINR(opex);
      document.getElementById('m1-kpi-np').textContent = fmtINR(netProfit);
      const liquidity = report ? fmtINR(report.liquidity) : '—';
      document.getElementById('top-cash-bank').textContent = liquidity;
      document.getElementById('m1-kpi-coll').textContent = liquidity;
      document.getElementById('m1-kpi-collsub').textContent = report
        ? `Cash ${fmtINR(report.cash)} | Bank ${fmtINR(report.bank)} | UPI ${fmtINR(report.upi)}`
        : 'Cash, bank and UPI balances unavailable';
    }

    async function refreshDashboardFinancials() {
      const url = document.getElementById('view-mod1')?.dataset.financialSummary;
      if (!url) return;
      const revision = ++financialRequest;
      try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (![401, 403].includes(response.status) && !response.ok) return;
        const report = response.ok ? await response.json() : null;
        if (revision !== financialRequest) return;
        dashboardFinancials = report;
        renderDashboardFinancials();
      } catch {
        // Keep the last report if the connection is temporarily unavailable.
      }
    }
    window.refreshDashboardFinancials = refreshDashboardFinancials;

    async function refreshDashboardOperatingCounts() {
      const url = document.getElementById('view-mod1')?.dataset.operatingCounts;
      if (!url) return;
      const revision = ++operatingRequest;
      try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) return;
        const counts = await response.json();
        if (revision !== operatingRequest) return;
        dashboardOperatingCounts = counts;
        renderDashboardOperatingCounts();
      } catch {
        // Keep the last counts if the connection is temporarily unavailable.
      }
    }

    function renderDashboardOperatingCounts() {
      if (!dashboardOperatingCounts || !document.getElementById('m1-cart-count')) return;
      const { carts, active_carts, franchises, active_franchises } = dashboardOperatingCounts;
      document.getElementById('m1-cart-count').textContent = `${carts} registered vehicles`;
      document.getElementById('m1-active-cart-count').textContent = `${active_carts} active`;
      document.getElementById('m1-franchise-count').textContent = `${franchises} registered outlets`;
      document.getElementById('m1-active-franchise-count').textContent = `${active_franchises} active`;
    }

    function renderModule1() {
      const header = syncInventoryHeaderKpis();
      const liqPcs = header.liquid_pcs;
      const frzPcs = header.frozen_pcs;
      const liqVal = state.liquidInventory.reduce((s, i) => s + (i.pcs * i.rate), 0);
      const frzVal = state.frozenZones.reduce((s, i) => {
        const pcs = getLiveFrozenPcs(i);
        const rate = Number(i.cost_per_piece ?? i.rate ?? i.mrp ?? 0);
        return s + (pcs * rate);
      }, 0);

      const franAR = state.franchises.reduce((s, f) => s + f.receivable, 0);
      const supAP = state.suppliers.reduce((s, x) => s + x.payable, 0);

      const pendingPOs = state.purchaseOrders.filter(p => p.status === 'Pending Approval');
      const pendingGov = state.governanceApprovals.filter(g => g.status === 'Pending');
      const totalApprovals = pendingPOs.length + pendingGov.length;

      document.getElementById('sb-pos').textContent = state.purchaseOrders.length;
      // Low-stock badge: use Module 3 aggregated product totals vs reorder_level (never hardcode 500 / per-layer counts).
      const lowBadge = document.getElementById('sb-low');
      if (lowBadge) {
        const lowCount = (window.M3 && window.M3.payload && typeof window.M3.payload.low_stock_count === 'number')
          ? Number(window.M3.payload.low_stock_count)
          : 0;
        lowBadge.textContent = `${lowCount} Low`;
      }
      document.getElementById('sb-fran').textContent = `${state.franchises.length} Active`;
      document.getElementById('sb-hr').textContent = `${state.employees.filter(e => e.status === 'Active').length} Staff`;
      document.getElementById('sb-rec').textContent = `${state.candidates.filter(c => !c.converted).length} Leads`;
      document.getElementById('sb-approvals').textContent = totalApprovals;

      renderDashboardFinancials();

      document.getElementById('m1-kpi-stkval').textContent = fmtINR(liqVal + frzVal);
      document.getElementById('m1-kpi-stkpcs').textContent = `${(liqPcs + frzPcs).toLocaleString('en-IN')} pcs (${convertUnits(liqPcs + frzPcs).boxesText})`;
      document.getElementById('m1-kpi-waste').textContent = fmtINR(state.wastageValue);
      document.getElementById('m1-kpi-wastepcs').textContent = `${Number(state.wastagePcs || 0).toLocaleString('en-IN')} pcs (GRN + Freezing + Melt)`;
      document.getElementById('m1-kpi-out').textContent = fmtINR(supAP - franAR);
      document.getElementById('m1-kpi-outsub').textContent = `Franchise A/R: ${fmtINR(franAR)} | Sup A/P: ${fmtINR(supAP)}`;

      const masterBody = document.getElementById('m1-master-body');
      if (masterBody) {
        const skuN = (window.M2?.products?.length)
          || (window.state?.frozenZones?.length)
          || 0;
        const frzN = (window.M4?.payload?.freezers?.length) || state.freezers.length || 0;
        masterBody.innerHTML = `
          <tr><td class="td-left"><span class="badge badge-sky">Product Catalog</span></td><td class="td-left">${skuN} products / SKUs from master database</td><td class="td-right">Live</td><td class="td-center"><span class="badge badge-emerald">DB</span></td></tr>
          <tr><td class="td-left"><span class="badge badge-indigo">Storage Zones</span></td><td class="td-left">${frzN} freezer / ambient units</td><td class="td-right">${frzPcs.toLocaleString('en-IN')} live pcs</td><td class="td-center"><span class="badge badge-emerald">DB</span></td></tr>
          <tr><td class="td-left"><span class="badge badge-amber">Cart Vehicles</span></td><td class="td-left" id="m1-cart-count">—</td><td class="td-right" id="m1-active-cart-count">—</td><td class="td-center"><span class="badge badge-emerald">DB</span></td></tr>
          <tr><td class="td-left"><span class="badge badge-emerald">Franchise Outlets</span></td><td class="td-left" id="m1-franchise-count">—</td><td class="td-right" id="m1-active-franchise-count">—</td><td class="td-center"><span class="badge badge-emerald">DB</span></td></tr>
        `;
        renderDashboardOperatingCounts();
      }

      const qBox = document.getElementById('m1-approval-list');
      if (totalApprovals === 0) {
        qBox.innerHTML = `<div style="padding:16px;text-align:center;color:var(--text-muted);">All approvals cleared.</div>`;
      } else {
        qBox.innerHTML = pendingPOs.map(po => `
          <div style="padding:9px 12px;border:1px solid var(--border-light);border-radius:8px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <div>
              <strong class="num" style="color:var(--sky-700);">${po.id}</strong> <span class="badge badge-amber">Purchase Approval</span>
              <div style="font-weight:700;margin-top:2px;">${po.flavour} (${po.size}) — ${po.orderedPcs} pcs (${fmtINR(po.orderedPcs * po.rate)})</div>
            </div>
            <div style="display:flex;gap:6px;">
              ${(window.M2?.permissions?.approve) ? `<button class="btn btn-xs btn-success" onclick="approvePO('${po.id}')">Approve</button><button class="btn btn-xs btn-danger-outline" onclick="rejectPO('${po.id}')">Reject</button>` : `<span class="badge badge-slate">Awaiting authorized approver</span>`}
            </div>
          </div>
        `).join('') + pendingGov.map(g => `
          <div style="padding:9px 12px;border:1px solid #fde68a;background:var(--amber-50);border-radius:8px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <div>
              <strong class="num">${g.id}</strong> <span class="badge badge-indigo">${g.category}</span>
              <div style="font-weight:700;margin-top:2px;">${g.detail}</div>
            </div>
            <div style="display:flex;gap:6px;">
              <button class="btn btn-xs btn-success" onclick="decideGovernance('${g.id}', 'Approved')">Approve</button>
              <button class="btn btn-xs btn-danger-outline" onclick="decideGovernance('${g.id}', 'Rejected')">Reject</button>
            </div>
          </div>
        `).join('');
      }
    }

    function canApprove() {
      return state.activeRole === 'Business Owner' || state.activeRole === 'Manager';
    }

    function approvePO(id) {
      if (!canApprove()) { toast('RBAC Denied', `${state.activeRole} role cannot approve Purchase Orders.`, 'warn'); return; }
      const po = state.purchaseOrders.find(p => p.id === id);
      if (!po) return;
      po.status = 'Approved - Awaiting GRN';
      addAudit(state.activeRole, `Approved ${po.id} (${po.flavour} ${po.size} — ${po.orderedPcs} pcs). Unlocked for Module 3 GRN.`);
      toast('PO Approved', `${po.id} ready for GRN verification.`, 'ok');
      refreshAll();
    }

    function rejectPO(id) {
      if (!canApprove()) { toast('RBAC Denied', `${state.activeRole} cannot reject POs.`, 'warn'); return; }
      const po = state.purchaseOrders.find(p => p.id === id);
      if (po) { po.status = 'Rejected'; refreshAll(); }
    }

    /* =========================================================================
       MODULE 2: SUPPLIER & PURCHASE
       ========================================================================= */
    function syncPOSizeOptions() {
      const flav = document.getElementById('po-flavour').value;
      const sizeSel = document.getElementById('po-size');
      if (flav === 'FAMILY PACK (11 PCS)') {
        sizeSel.value = '70 ML';
        document.getElementById('po-rate').value = 85.0;
      } else if (sizeSel.value === '70 ML') {
        sizeSel.value = '40 ML';
        document.getElementById('po-rate').value = 5.5;
      }
      updatePOPreview();
    }

    function getPOPieces() {
      const unit = document.getElementById('po-unit').value;
      const qty = Math.max(1, Number(document.getElementById('po-qty').value) || 0);
      return unit === 'packets' ? qty * PCS_PER_PACKET : unit === 'boxes' ? qty * PCS_PER_BOX : Math.floor(qty);
    }

    function updatePOPreview() {
      const pcs = getPOPieces();
      const rate = Number(document.getElementById('po-rate').value) || 0;
      const u = convertUnits(pcs);
      document.getElementById('po-prev-pcs').textContent = `${u.pcs.toLocaleString('en-IN')} pcs`;
      document.getElementById('po-prev-pkts').textContent = u.pktsText;
      document.getElementById('po-prev-boxes').textContent = u.boxesText;
      document.getElementById('po-total-display').value = fmtINR(u.pcs * rate);
    }

    function handleCreatePO(e) {
      e.preventDefault();
      const orderedPcs = getPOPieces();
      const rate = Number(document.getElementById('po-rate').value) || 5.5;
      const flavour = document.getElementById('po-flavour').value;
      const size = document.getElementById('po-size').value;
      const supplier = document.getElementById('po-supplier').value;
      const warehouse = document.getElementById('po-warehouse').value;
      const id = `PO-2026-${101 + state.purchaseOrders.length}`;
      state.purchaseOrders.unshift({ id, supplier, warehouse, flavour, size, orderedPcs, rate, status: 'Pending Approval' });
      addAudit(state.activeRole, `Created ${id} (${flavour} ${size} — ${orderedPcs} pcs). Inventory impact: 0 pcs.`);
      toast('PO Submitted', `${id} queued for approval. Stock unchanged.`, 'info');
      refreshAll();
    }

    function handleSupplierPayment(e) {
      e.preventDefault();
      const supName = document.getElementById('sp-pay-name').value;
      const amt = Math.max(1, Number(document.getElementById('sp-pay-amt').value) || 0);
      const payAcc = document.getElementById('sp-pay-acc').value;
      const sup = state.suppliers.find(s => s.name === supName);
      if (sup) sup.payable = Math.max(0, sup.payable - amt);
      postDoubleEntry('Mod 2 Purchase Pay', 'Accounts Payable (Suppliers)', payAcc, amt, `Supplier invoice payment to ${supName}`);
      addAudit(state.activeRole, `Paid ${fmtINR(amt)} to ${supName} via ${payAcc} (Dr A/P, Cr ${payAcc}).`);
      toast('Supplier Paid', `${fmtINR(amt)} posted to Double-Entry Ledger.`, 'ok');
      closeModal('supplier-pay-modal');
      refreshAll();
    }

    function renderModule2() {
      updatePOPreview();
      document.getElementById('m2-po-body').innerHTML = state.purchaseOrders.map(po => {
        const u = convertUnits(po.orderedPcs);
        let badge = 'badge-amber', btn = `<button class="btn btn-xs btn-success" onclick="approvePO('${po.id}')">Approve</button>`;
        if (po.status === 'Approved - Awaiting GRN') { badge = 'badge-emerald'; btn = `<button class="btn btn-xs btn-dark" onclick="switchModule('mod3')">Receive GRN →</button>`; }
        else if (po.status === 'GRN Completed') { badge = 'badge-sky'; btn = `<span style="color:var(--text-muted);font-size:11px;">Posted</span>`; }
        else if (po.status === 'Rejected') { badge = 'badge-rose'; btn = `—`; }
        return `
          <tr>
            <td class="td-left num"><strong>${po.id}</strong></td>
            <td class="td-left"><strong>${po.supplier}</strong><div style="font-size:11px;color:var(--text-muted);">${po.warehouse}</div></td>
            <td class="td-left"><strong>${po.flavour}</strong> (${po.size})</td>
            <td class="td-right"><strong>${u.pcs.toLocaleString('en-IN')}</strong></td>
            <td class="td-right">${u.pktsText}</td>
            <td class="td-right">${u.boxesText}</td>
            <td class="td-right"><strong>${fmtINR(po.orderedPcs * po.rate)}</strong></td>
            <td class="td-center"><span class="badge ${badge}">${po.status}</span></td>
            <td class="td-center">${btn}</td>
          </tr>
        `;
      }).join('');

      document.getElementById('m2-sup-body').innerHTML = state.suppliers.map(s => `<tr><td class="td-left"><strong>${s.name}</strong></td><td class="td-right"><span class="badge badge-emerald">${s.onTime}</span></td><td class="td-right"><strong>${fmtINR(s.payable)}</strong></td></tr>`).join('');
      document.getElementById('m2-claim-body').innerHTML = state.claims.map(c => `<tr><td class="td-left num"><strong>${c.id}</strong></td><td class="td-left">${c.supplier}<div style="font-size:11px;color:var(--text-muted);">${c.item}</div></td><td class="td-right">${c.pcs} pcs</td><td class="td-right" style="color:var(--rose-600);"><strong>${fmtINR(c.amount)}</strong></td></tr>`).join('');
    }

    /* =========================================================================
       MODULE 3: GRN & LIQUID INVENTORY
       ========================================================================= */
    function renderModule3() {
      const sel = document.getElementById('grn-po-select');
      const approved = state.purchaseOrders.filter(p => p.status === 'Approved - Awaiting GRN');
      const btn = document.getElementById('grn-submit-btn');
      if (approved.length === 0) {
        sel.innerHTML = `<option value="">No Approved POs awaiting GRN</option>`;
        btn.disabled = true; btn.style.opacity = '0.5';
      } else {
        btn.disabled = false; btn.style.opacity = '1';
        const prev = sel.value;
        sel.innerHTML = approved.map(p => `<option value="${p.id}" ${p.id === prev ? 'selected' : ''}>${p.id} — ${p.flavour} (${p.size}) | Ordered: ${p.orderedPcs} pcs</option>`).join('');
        loadGRNDetails();
      }

      document.getElementById('m3-liq-body').innerHTML = state.liquidInventory.map(item => {
        const u = convertUnits(item.pcs);
        return `
          <tr>
            <td class="td-left"><strong>${item.flavour}</strong> (${item.size})</td>
            <td class="td-left num">${item.batch}<div style="font-size:11px;color:var(--text-muted);">Exp: ${item.expiry}</div></td>
            <td class="td-left">${item.location}</td>
            <td class="td-right"><strong>${u.pcs.toLocaleString('en-IN')} pcs</strong></td>
            <td class="td-right" style="color:var(--sky-700);">${u.pktsText}</td>
            <td class="td-right" style="color:var(--emerald-600);">${u.boxesText}</td>
            <td class="td-right">${fmtINR(item.pcs * item.rate)}</td>
            <td class="td-center">${item.pcs < 500 ? '<span class="badge badge-rose">Low Stock</span>' : '<span class="badge badge-emerald">OK</span>'}</td>
          </tr>
        `;
      }).join('');
    }

    function loadGRNDetails() {
      const po = state.purchaseOrders.find(p => p.id === document.getElementById('grn-po-select').value);
      if (!po) return;
      document.getElementById('grn-ordered').value = po.orderedPcs;
      document.getElementById('grn-received').value = po.orderedPcs === 1000 ? 980 : po.orderedPcs;
      document.getElementById('grn-damaged').value = po.orderedPcs === 1000 ? 20 : 0;
      recalcGRN();
    }

    function recalcGRN() {
      const ord = Number(document.getElementById('grn-ordered').value) || 0;
      const rec = Math.max(0, Number(document.getElementById('grn-received').value) || 0);
      const dmg = Math.max(0, Number(document.getElementById('grn-damaged').value) || 0);
      const v = rec - ord;
      const acc = Math.max(0, rec - dmg);
      document.getElementById('grn-var-txt').textContent = v < 0 ? `${v} pcs (Shortage)` : v > 0 ? `+${v} pcs (Excess)` : '0 pcs (Exact)';
      document.getElementById('grn-acc-pcs').textContent = `${acc.toLocaleString('en-IN')} pcs`;
      document.getElementById('grn-acc-units').textContent = convertUnits(acc).boxesText;
    }

    function handlePostGRN(e) {
      e.preventDefault();
      const po = state.purchaseOrders.find(p => p.id === document.getElementById('grn-po-select').value);
      if (!po) return;
      const rec = Math.max(0, Number(document.getElementById('grn-received').value) || 0);
      const dmg = Math.max(0, Number(document.getElementById('grn-damaged').value) || 0);
      const acc = Math.max(0, rec - dmg);
      const claimPcs = Math.max(0, po.orderedPcs - rec) + dmg;
      const costVal = acc * po.rate;

      if (po.flavour === 'FAMILY PACK (11 PCS)') {
        const fp = state.frozenZones.find(z => z.id === 'FZ-FP-01');
        if (fp) fp.added += acc;
      } else {
        state.liquidInventory.unshift({ id: `LIQ-${Date.now()}`, flavour: po.flavour, size: po.size, batch: document.getElementById('grn-batch').value.trim(), expiry: document.getElementById('grn-expiry').value, location: po.warehouse, pcs: acc, rate: po.rate });
      }

      po.status = 'GRN Completed';
      const sup = state.suppliers.find(s => s.name === po.supplier);
      if (sup) sup.payable += costVal;

      postDoubleEntry('Mod 3 GRN', 'Cost of Goods Sold (Liquid Procurement)', 'Accounts Payable (Suppliers)', costVal, `GRN posted for ${po.id} (${acc} pcs)`);
      if (claimPcs > 0) {
        state.claims.unshift({ id: `CLM-2026-${10 + state.claims.length}`, supplier: po.supplier, item: `${po.flavour} ${po.size}`, pcs: claimPcs, amount: claimPcs * po.rate });
        state.wastagePcs += dmg;
        state.wastageValue += dmg * po.rate;
      }
      addAudit(state.activeRole, `Posted GRN for ${po.id}: +${acc} pcs added & ${fmtINR(costVal)} credited to Supplier A/P.`);
      toast('GRN Posted', `+${acc} pcs added to Inventory.`, 'ok');
      refreshAll();
    }

    function handleLiquidTransfer(e) {
      e.preventDefault();
      const type = document.getElementById('liq-tr-type').value;
      const item = state.liquidInventory.find(i => i.id === document.getElementById('liq-tr-source').value);
      const qty = Math.max(1, Number(document.getElementById('liq-tr-qty').value) || 0);
      if (!item || qty > item.pcs) { toast('Invalid Qty', 'Exceeds available liquid stock.', 'warn'); return; }
      item.pcs -= qty;
      if (type === 'TRANSFER') {
        const dest = document.getElementById('liq-tr-dest').value;
        state.liquidInventory.unshift({ ...item, id: `LIQ-${Date.now()}`, location: dest, pcs: qty });
        addAudit(state.activeRole, `Transferred ${qty} liquid pcs (${item.flavour}) to ${dest}.`);
      } else {
        state.wastagePcs += qty;
        state.wastageValue += qty * item.rate;
        addAudit(state.activeRole, `Wrote off ${qty} liquid pcs (${item.flavour}) due to leakage/spoilage.`);
      }
      closeModal('liquid-transfer-modal');
      refreshAll();
    }

    /* =========================================================================
       MODULE 4: FREEZER & FREEZING (STOCK PROCESSING)
       ========================================================================= */
    function renderModule4() {
      document.getElementById('m4-frz-body').innerHTML = state.freezers.map(f => {
        const zoneStock = state.frozenZones.filter(z => z.zone === f.id).reduce((s, z) => s + getLiveFrozenPcs(z), 0);
        const procStock = state.freezingBatches.filter(b => b.freezerId === f.id && b.status !== 'Ready').reduce((s, b) => s + b.pcs, 0);
        const load = zoneStock + procStock;
        const cap = Number(f.capacityPcs) || 0;
        const pct = cap > 0 ? Math.round((load / cap) * 100) : 0;
        return `
          <tr>
            <td class="td-left num"><strong>${f.id}</strong></td>
            <td class="td-left"><strong>${f.dedicated}</strong><div style="font-size:11px;color:var(--text-muted);">${f.location}</div></td>
            <td class="td-right">${f.capacityPcs.toLocaleString('en-IN')} pcs (${Math.floor(f.capacityPcs / PCS_PER_BOX)} Box)</td>
            <td class="td-right"><span class="cap-bar-bg"><span class="cap-bar-fill ${pct >= 100 ? 'is-full' : (pct >= 80 ? 'is-warn' : '')}" style="width:${Math.min(100, pct)}%;"></span></span><span class="cap-bar-pct num ${pct >= 100 ? 'is-full' : (pct >= 80 ? 'is-warn' : '')}">${pct}%</span> <strong>${load.toLocaleString('en-IN')} pcs</strong></td>
            <td class="td-center"><span class="badge badge-sky num">${f.tempC}°C</span></td>
            <td class="td-left" style="font-size:11px;color:var(--text-sub);">${f.maintenance}</td>
            <td class="td-center"><button class="btn btn-xs btn-outline" onclick="logTemp('${f.id}')">Log Temp</button></td>
          </tr>
        `;
      }).join('');

      document.getElementById('frz-source-select').innerHTML = state.liquidInventory.filter(i => i.pcs > 0).map(i => `<option value="${i.id}">${i.flavour} (${i.size}) — ${i.batch} [Avail: ${i.pcs} pcs]</option>`).join('');
      document.getElementById('frz-target-select').innerHTML = state.freezers.filter(f => f.id !== 'UN-FREEZE').map(f => `<option value="${f.id}">${f.id} — ${f.dedicated}</option>`).join('');

      document.getElementById('m4-batch-body').innerHTML = state.freezingBatches.map(b => {
        let badge = `<span class="badge badge-amber">Pending</span>`;
        let btn = `<button class="btn btn-xs btn-primary" onclick="advanceFreezing('${b.id}')">Start</button>`;
        if (b.status === 'In Process') { badge = `<span class="badge badge-sky">In Process</span>`; btn = `<button class="btn btn-xs btn-success" onclick="openCompleteFreezing('${b.id}')">Mark Ready</button>`; }
        else if (b.status === 'Ready') { badge = `<span class="badge badge-emerald">Ready</span>`; btn = `<span style="color:var(--text-muted);font-size:11px;">In Freezer</span>`; }
        return `
          <tr>
            <td class="td-left num"><strong>${b.id}</strong><div style="font-size:11px;color:var(--sky-700);">${b.freezerId} • ${b.window}</div></td>
            <td class="td-left"><strong>${b.flavour}</strong> (${b.size})</td>
            <td class="td-right"><strong>${b.pcs}</strong></td>
            <td class="td-center">${badge}</td>
            <td class="td-center">${btn}</td>
          </tr>
        `;
      }).join('');
    }

    function logTemp(id) {
      const f = state.freezers.find(x => x.id === id);
      if (f && f.id !== 'UN-FREEZE') {
        f.tempC = f.tempC === -20 ? -21 : -20;
        toast('Temp Logged', `${f.id} verified at ${f.tempC}°C.`, 'info');
        renderModule4();
      }
    }

    function handleRegisterFreezer(e) {
      e.preventDefault();
      const id = document.getElementById('reg-frz-id').value.trim().toUpperCase();
      state.freezers.push({ id, dedicated: document.getElementById('reg-frz-loc').value, location: 'Central Cold Storage (Kolkata)', capacityPcs: (Number(document.getElementById('reg-frz-boxes').value) || 10) * PCS_PER_BOX, tempC: Number(document.getElementById('reg-frz-temp').value) || -20, maintenance: 'Newly Registered • Healthy' });
      closeModal('register-freezer-modal');
      refreshAll();
    }

    function handleStartFreezing(e) {
      e.preventDefault();
      const liq = state.liquidInventory.find(i => i.id === document.getElementById('frz-source-select').value);
      const frzId = document.getElementById('frz-target-select').value;
      const qty = Math.max(1, Number(document.getElementById('frz-qty-input').value) || 0);
      if (!liq || qty > liq.pcs) { toast('Insufficient Liquid', 'Not enough pieces in selected batch.', 'warn'); return; }
      liq.pcs -= qty;
      const id = `FRZB-${41 + state.freezingBatches.length}`;
      state.freezingBatches.unshift({ id, freezerId: frzId, flavour: liq.flavour, size: liq.size, batch: liq.batch, expiry: liq.expiry, pcs: qty, rate: liq.rate, window: `${document.getElementById('frz-start-time').value} - ${document.getElementById('frz-end-time').value}`, status: 'In Process' });
      addAudit(state.activeRole, `Issued ${qty} liquid pcs (${liq.flavour} ${liq.size}) to ${frzId} [${id}].`);
      toast('Freezing Started', `${id} is now In Process.`, 'ok');
      refreshAll();
    }

    function advanceFreezing(id) {
      const b = state.freezingBatches.find(x => x.id === id);
      if (b) { b.status = 'In Process'; refreshAll(); }
    }

    function openCompleteFreezing(id) {
      const b = state.freezingBatches.find(x => x.id === id);
      if (!b) return;
      document.getElementById('comp-frz-id').value = b.id;
      document.getElementById('comp-frz-loss').value = 0;
      document.getElementById('comp-frz-info').textContent = `${b.id} (${b.freezerId}): ${b.flavour} ${b.size} — ${b.pcs} pcs`;
      openModal('complete-freezing-modal');
    }

    function handleCompleteFreezing(e) {
      e.preventDefault();
      const b = state.freezingBatches.find(x => x.id === document.getElementById('comp-frz-id').value);
      if (!b) return;
      const loss = Math.max(0, Number(document.getElementById('comp-frz-loss').value) || 0);
      const readyPcs = Math.max(0, b.pcs - loss);
      b.status = 'Ready';
      if (loss > 0) { state.wastagePcs += loss; state.wastageValue += loss * b.rate; }

      // Credit Added Stock directly into the matching SKU row in DEEP FREEZE 1 (40 ML) or DEEP FREEZE 2 (80 ML)
      const targetZone = b.size === '40 ML' ? 'DEEP FREEZE 1' : 'DEEP FREEZE 2';
      const skuRow = state.frozenZones.find(z => z.zone === targetZone && z.flavour === b.flavour);
      if (skuRow) {
        skuRow.added += readyPcs;
      }

      addAudit(state.activeRole, `Completed ${b.id}: +${readyPcs} Ready Frozen pcs credited to ${targetZone} (${b.flavour} ${b.size}).`);
      toast('Freezing Complete', `+${readyPcs} pcs credited to ${targetZone} Live Stock.`, 'ok');
      closeModal('complete-freezing-modal');
      refreshAll();
    }

    /* =========================================================================
       MODULE 5: FROZEN STOCK & WAREHOUSE (DEEP FREEZE 1, 2 & UN-FREEZE)
       ========================================================================= */
    function renderModule5() {
      const df1Total = state.frozenZones.filter(z => z.zone === 'DEEP FREEZE 1').reduce((s, z) => s + getLiveFrozenPcs(z), 0);
      const df2Total = state.frozenZones.filter(z => z.zone === 'DEEP FREEZE 2').reduce((s, z) => s + getLiveFrozenPcs(z), 0);
      const unfTotal = state.frozenZones.filter(z => z.zone === 'UN-FREEZE').reduce((s, z) => s + getLiveFrozenPcs(z), 0);

      document.getElementById('m5-kpi-df1').textContent = `${df1Total.toLocaleString('en-IN')} pcs`;
      document.getElementById('m5-kpi-df1-sub').textContent = `${convertUnits(df1Total).pktsText} • ${convertUnits(df1Total).boxesText}`;
      document.getElementById('m5-kpi-df2').textContent = `${df2Total.toLocaleString('en-IN')} pcs`;
      document.getElementById('m5-kpi-df2-sub').textContent = `${convertUnits(df2Total).pktsText} • ${convertUnits(df2Total).boxesText}`;
      document.getElementById('m5-kpi-unf').textContent = `${unfTotal.toLocaleString('en-IN')} packs`;
      document.getElementById('m5-kpi-tot').textContent = `${(df1Total + df2Total + unfTotal).toLocaleString('en-IN')} units`;

      const filter = document.getElementById('m5-zone-filter').value;
      const rows = state.frozenZones.filter(z => filter === 'ALL' || z.zone === filter);

      document.getElementById('m5-frozen-body').innerHTML = rows.map(item => {
        const live = getLiveFrozenPcs(item);
        const u = convertUnits(live);
        const zBadge = item.zone === 'DEEP FREEZE 1' ? 'badge-sky' : item.zone === 'DEEP FREEZE 2' ? 'badge-indigo' : 'badge-emerald';
        return `
          <tr>
            <td class="td-left"><span class="badge ${zBadge}">${item.zone}</span></td>
            <td class="td-left"><strong>${item.flavour}</strong> (${item.size})</td>
            <td class="td-right">${item.existing.toLocaleString('en-IN')}</td>
            <td class="td-right" style="color:var(--emerald-600);">+${item.added.toLocaleString('en-IN')}</td>
            <td class="td-right" style="color:var(--amber-600);">-${item.netSale.toLocaleString('en-IN')}</td>
            <td class="td-right"><strong>${live.toLocaleString('en-IN')}</strong></td>
            <td class="td-right" style="color:var(--sky-700);">${item.zone === 'UN-FREEZE' ? '—' : u.pktsText}</td>
            <td class="td-right" style="color:var(--emerald-600);">${item.zone === 'UN-FREEZE' ? '—' : u.boxesText}</td>
            <td class="td-right">₹${item.mrp}</td>
          </tr>
        `;
      }).join('');

      document.getElementById('m5-audit-body').innerHTML = rows.map(item => {
        const live = getLiveFrozenPcs(item);
        return `
          <tr>
            <td class="td-left"><span class="badge badge-slate">${item.zone}</span></td>
            <td class="td-left"><strong>${item.flavour}</strong> (${item.size})</td>
            <td class="td-right">${live} pcs</td>
            <td class="td-right"><input type="number" class="control num phys-inp" data-id="${item.id}" data-sys="${live}" value="${live}" style="height:30px;width:95px;text-align:right;" oninput="previewPhys(this)" /></td>
            <td class="td-right" id="pvar-${item.id}" style="color:var(--emerald-600);">0 pcs</td>
          </tr>
        `;
      }).join('');
    }

    function previewPhys(el) {
      const diff = (Number(el.value) || 0) - Number(el.dataset.sys);
      const cell = document.getElementById(`pvar-${el.dataset.id}`);
      cell.textContent = diff === 0 ? '0 pcs' : diff > 0 ? `+${diff} pcs` : `${diff} pcs`;
      cell.style.color = diff === 0 ? 'var(--emerald-600)' : 'var(--rose-600)';
    }

    function reconcilePhysicalFrozen() {
      let count = 0;
      document.querySelectorAll('.phys-inp').forEach(inp => {
        const item = state.frozenZones.find(x => x.id === inp.dataset.id);
        const val = Math.max(0, Number(inp.value) || 0);
        if (item && getLiveFrozenPcs(item) !== val) {
          item.existing = val;
          item.added = 0;
          item.netSale = 0;
          count++;
        }
      });
      toast('Audit Complete', count > 0 ? `Reconciled ${count} SKU variance(s).` : 'Book stock matches physical count.', 'ok');
      refreshAll();
    }

    function openFrozenDispatch(type) {
      document.getElementById('frz-disp-type').value = type;
      toggleFrozenDispFields();
      document.getElementById('frz-disp-batch').innerHTML = state.frozenZones.filter(i => getLiveFrozenPcs(i) > 0).map(i => `<option value="${i.id}">[${i.zone}] ${i.flavour} (${i.size}) — Live: ${getLiveFrozenPcs(i)} pcs</option>`).join('');
      document.getElementById('frz-disp-fran').innerHTML = state.franchises.map(f => `<option value="${f.id}">${f.id} — ${f.name} (${f.partner})</option>`).join('');
      openModal('frozen-dispatch-modal');
    }

    function toggleFrozenDispFields() {
      const t = document.getElementById('frz-disp-type').value;
      document.getElementById('frz-disp-fran-grp').classList.toggle('hidden', t !== 'FRANCHISE');
    }

    function handleFrozenDispatch(e) {
      e.preventDefault();
      const t = document.getElementById('frz-disp-type').value;
      const item = state.frozenZones.find(i => i.id === document.getElementById('frz-disp-batch').value);
      const qty = Math.max(1, Number(document.getElementById('frz-disp-qty').value) || 0);
      if (!item || qty > getLiveFrozenPcs(item)) { toast('Insufficient Stock', 'Exceeds live stock in selected freezer zone.', 'warn'); return; }
      item.netSale += qty;
      if (t === 'FRANCHISE') {
        const fran = state.franchises.find(f => f.id === document.getElementById('frz-disp-fran').value);
        if (fran) { fran.stockPcs += qty; addAudit(state.activeRole, `Allocated ${qty} pcs (${item.flavour} ${item.size}) from ${item.zone} to Franchise ${fran.name}.`); }
      } else {
        state.wastagePcs += qty;
        state.wastageValue += qty * item.mrp;
        addAudit(state.activeRole, `Wrote off ${qty} melted/expired pcs (${item.flavour}) from ${item.zone}.`);
      }
      toast('Stock Updated', `Processed ${qty} pcs from ${item.zone}.`, 'ok');
      closeModal('frozen-dispatch-modal');
      refreshAll();
    }

    /* =========================================================================
       MODULE 6: CART & FIELD SALES MANAGEMENT (CLEAN ERP + OPENING CASH FLOAT)
       ========================================================================= */
    function switchCartVehicle(vid) {
      state.activeCartVid = vid;
      renderModule6();
    }

    function updateCartHeader(field, val) {
      const shift = state.cartShifts[state.activeCartVid];
      if (!shift) return;
      shift[field] = val;
      recalcCartMetrics();
    }

    function updateCartSKURow(rowIdx, field, val) {
      const shift = state.cartShifts[state.activeCartVid];
      if (!shift || !shift.rows[rowIdx]) return;
      shift.rows[rowIdx][field] = Math.max(0, Math.floor(Number(val) || 0));

      const r = shift.rows[rowIdx];
      const sold = Math.max(0, r.stockOut - r.retQty - r.meltDmg);
      document.getElementById(`m6-sold-${rowIdx}`).textContent = sold;
      document.getElementById(`m6-dispval-${rowIdx}`).textContent = fmtINR(r.stockOut * r.mrp);
      document.getElementById(`m6-saleval-${rowIdx}`).textContent = fmtINR(sold * r.mrp);
      recalcCartMetrics();
    }

    function recalcCartMetrics() {
      const shift = state.cartShifts[state.activeCartVid];
      if (!shift) return null;

      let totOut = 0, totRet = 0, totMelt = 0, totSold = 0, totDispVal = 0, totSaleVal = 0;
      shift.rows.forEach(r => {
        const sold = Math.max(0, r.stockOut - r.retQty - r.meltDmg);
        totOut += r.stockOut;
        totRet += r.retQty;
        totMelt += r.meltDmg;
        totSold += sold;
        totDispVal += r.stockOut * r.mrp;
        totSaleVal += sold * r.mrp;
      });

      const actualCashInHand = shift.cashBrought - shift.openingCash;
      const totalCollected = actualCashInHand + shift.bankCredited;
      const deficitExcess = totalCollected - totSaleVal;

      // Update KPI Cards & Form Readouts
      document.getElementById('m6-kpi-units').textContent = `${totOut} → ${totSold}`;
      document.getElementById('m6-kpi-ret').textContent = `Unsold Returned: ${totRet} pcs`;
      document.getElementById('m6-kpi-sale').textContent = fmtINR(totSaleVal);
      document.getElementById('m6-kpi-dispval').textContent = `Dispatch Value: ${fmtINR(totDispVal)}`;
      document.getElementById('m6-kpi-open').textContent = fmtINR(shift.openingCash);
      document.getElementById('m6-kpi-brought').textContent = `Total Cash Brought: ${fmtINR(shift.cashBrought)}`;
      document.getElementById('m6-kpi-coll').textContent = fmtINR(totalCollected);
      document.getElementById('m6-kpi-split').textContent = `Cash ${fmtINR(actualCashInHand)} + Bank/UPI ${fmtINR(shift.bankCredited)}`;

      const defKpi = document.getElementById('m6-kpi-deficit');
      const defBadge = document.getElementById('m6-kpi-defbadge');
      const defInp = document.getElementById('m6-deficit-disp');
      document.getElementById('m6-actual-cash-disp').value = fmtINR(actualCashInHand);

      if (deficitExcess === 0) {
        defKpi.textContent = fmtINR(0);
        defKpi.style.color = 'var(--emerald-600)';
        defBadge.textContent = 'Balanced (₹0)';
        defBadge.className = 'badge badge-emerald';
        defInp.value = '₹0 (Exact Match)';
      } else if (deficitExcess > 0) {
        defKpi.textContent = `+${fmtINR(deficitExcess)}`;
        defKpi.style.color = 'var(--amber-600)';
        defBadge.textContent = 'Excess Cash';
        defBadge.className = 'badge badge-amber';
        defInp.value = `+${fmtINR(deficitExcess)} (Excess)`;
      } else {
        defKpi.textContent = `-${fmtINR(Math.abs(deficitExcess))}`;
        defKpi.style.color = 'var(--rose-600)';
        defBadge.textContent = 'Cash Deficit';
        defBadge.className = 'badge badge-rose';
        defInp.value = `-${fmtINR(Math.abs(deficitExcess))} (Shortage → Payroll)`;
      }

      const totRowOut = document.getElementById('m6-tot-out');
      if (totRowOut) {
        totRowOut.textContent = totOut;
        document.getElementById('m6-tot-ret').textContent = totRet;
        document.getElementById('m6-tot-melt').textContent = totMelt;
        document.getElementById('m6-tot-sold').textContent = totSold;
        document.getElementById('m6-tot-dispval').textContent = fmtINR(totDispVal);
        document.getElementById('m6-tot-saleval').textContent = fmtINR(totSaleVal);
      }

      return { totOut, totRet, totMelt, totSold, totDispVal, totSaleVal, actualCashInHand, totalCollected, deficitExcess };
    }

    function renderModule6() {
      const shift = state.cartShifts[state.activeCartVid];
      const skuBody = document.getElementById('m6-sku-tbody');
      if (!shift) {
        document.getElementById('m6-kpi-units').textContent = '0 → 0';
        document.getElementById('m6-kpi-ret').textContent = 'Unsold Returned: 0 pcs';
        document.getElementById('m6-kpi-sale').textContent = fmtINR(0);
        document.getElementById('m6-kpi-dispval').textContent = 'Dispatch Value: ' + fmtINR(0);
        document.getElementById('m6-kpi-open').textContent = fmtINR(0);
        document.getElementById('m6-kpi-brought').textContent = 'Total Cash Brought: ' + fmtINR(0);
        document.getElementById('m6-kpi-coll').textContent = fmtINR(0);
        document.getElementById('m6-kpi-split').textContent = 'Cash ₹0 + Bank/UPI ₹0';
        document.getElementById('m6-kpi-deficit').textContent = fmtINR(0);
        document.getElementById('m6-actual-cash-disp').value = fmtINR(0);
        document.getElementById('m6-deficit-disp').value = '₹0 (No active shift)';
        if (skuBody) {
          skuBody.innerHTML = `<tr><td class="td-left" colspan="10" style="padding:18px;color:var(--slate-500);">No cart shift data. Module 6 backend is not implemented yet.</td></tr>`;
        }
        const statusBadge = document.getElementById('m6-status-badge');
        if (statusBadge) {
          statusBadge.textContent = 'Backend Pending';
          statusBadge.className = 'badge badge-slate';
        }
        return;
      }

      document.getElementById('m6-emp').value = shift.emp;
      document.getElementById('m6-shift').value = shift.shift;
      document.getElementById('m6-zone').value = shift.zone;
      document.getElementById('m6-date').value = shift.date;
      document.getElementById('m6-time').value = shift.dispatchTime;
      document.getElementById('m6-open-cash').value = shift.openingCash;
      document.getElementById('m6-cash-brought').value = shift.cashBrought;
      document.getElementById('m6-bank-credit').value = shift.bankCredited;

      const statusBadge = document.getElementById('m6-status-badge');
      const settleBtn = document.getElementById('m6-settle-btn');
      if (shift.settled) {
        statusBadge.textContent = 'Settled & Synced to ERP';
        statusBadge.className = 'badge badge-emerald';
        settleBtn.textContent = 'Shift Settled ✓';
      } else {
        statusBadge.textContent = 'Active Shift (Awaiting Settlement)';
        statusBadge.className = 'badge badge-amber';
        settleBtn.innerHTML = '<i data-lucide="check-circle-2" style="width: 13px; height: 13px;"></i> Settle Shift &amp; Sync Stock/Accounts';
      }

      const rowsHtml = shift.rows.map((r, i) => {
        const sold = Math.max(0, r.stockOut - r.retQty - r.meltDmg);
        const zBadge = r.zone === 'DEEP FREEZE 1' ? 'badge-sky' : r.zone === 'DEEP FREEZE 2' ? 'badge-indigo' : 'badge-emerald';
        return `
          <tr>
            <td class="td-left"><span class="badge ${zBadge}">${r.zone}</span></td>
            <td class="td-left"><strong>${r.flavour}</strong></td>
            <td class="td-center num">${r.size}</td>
            <td class="td-right">₹${r.mrp}</td>
            <td class="td-right"><input type="number" class="control num" min="0" value="${r.stockOut}" style="height:28px;width:76px;text-align:right;" oninput="updateCartSKURow(${i}, 'stockOut', this.value)" /></td>
            <td class="td-right"><input type="number" class="control num" min="0" value="${r.retQty}" style="height:28px;width:76px;text-align:right;" oninput="updateCartSKURow(${i}, 'retQty', this.value)" /></td>
            <td class="td-right"><input type="number" class="control num" min="0" value="${r.meltDmg}" style="height:28px;width:72px;text-align:right;" oninput="updateCartSKURow(${i}, 'meltDmg', this.value)" /></td>
            <td class="td-right" id="m6-sold-${i}"><strong>${sold}</strong></td>
            <td class="td-right" id="m6-dispval-${i}">${fmtINR(r.stockOut * r.mrp)}</td>
            <td class="td-right" id="m6-saleval-${i}" style="color:var(--emerald-600);"><strong>${fmtINR(sold * r.mrp)}</strong></td>
          </tr>
        `;
      }).join('');

      document.getElementById('m6-sku-tbody').innerHTML = rowsHtml + `
        <tr style="background:#0f172a;color:#ffffff;font-weight:800;">
          <td class="td-left" colspan="4">SHIFT TOTAL (ALL 21 SKUs)</td>
          <td class="td-right" id="m6-tot-out">449</td>
          <td class="td-right" id="m6-tot-ret">317</td>
          <td class="td-right" id="m6-tot-melt">0</td>
          <td class="td-right" id="m6-tot-sold" style="color:#38bdf8;">132</td>
          <td class="td-right" id="m6-tot-dispval">₹9,275</td>
          <td class="td-right" id="m6-tot-saleval" style="color:#34d399;">₹2,935</td>
        </tr>
      `;

      recalcCartMetrics();
    }

    function settleCartShift() {
      if (window.M6 && typeof window.M6.boot === 'function') {
        // Laravel-backed Module 6 handles settlement.
        return;
      }
      return blockUnimplemented('Module 6 Cart & Field Sales');
      const shift = state.cartShifts[state.activeCartVid];
      if (!shift) return;
      if (shift.settled) {
        toast('Already Settled', `${shift.vid} shift has already been posted to Accounts & Freezer Zones.`, 'info');
        return;
      }

      const sums = recalcCartMetrics();
      shift.settled = true;

      // 1. Auto-sync Net Dispatch (Sold + Melt) into DEEP FREEZE 1, DEEP FREEZE 2 & UN-FREEZE (Unsold Returns stay in freezer!)
      shift.rows.forEach(r => {
        const sold = Math.max(0, r.stockOut - r.retQty - r.meltDmg);
        const netDeduct = sold + r.meltDmg;
        const zoneItem = state.frozenZones.find(z => z.id === r.skuId);
        if (zoneItem && netDeduct > 0) {
          zoneItem.netSale += netDeduct;
        }
        if (r.meltDmg > 0) {
          state.wastagePcs += r.meltDmg;
          state.wastageValue += r.meltDmg * r.mrp;
        }
      });

      // 2. Post Actual Sales Cash (Cash Brought - Opening Cash) and Bank/UPI Credit to Module 9 Double-Entry Accounts
      if (sums.actualCashInHand > 0) {
        postDoubleEntry('Mod 6 Cart Shift', 'Cash-in-Hand', 'Sales Revenue (Cart, POS & Franchise)', sums.actualCashInHand, `${shift.vid} (${shift.emp}) net sales cash (Brought ₹${shift.cashBrought} − Float ₹${shift.openingCash})`);
      }
      if (shift.bankCredited > 0) {
        postDoubleEntry('Mod 6 Cart Shift', 'HDFC Current Bank', 'Sales Revenue (Cart, POS & Franchise)', shift.bankCredited, `${shift.vid} (${shift.emp}) bank/UPI collection`);
      }

      // 3. Sync Employee Incentives & any Cash Deficit deduction into Module 13 Payroll + Module 14 Targets
      const emp = state.employees.find(e => e.name.toLowerCase() === shift.emp.toLowerCase());
      if (emp) {
        emp.soldPcs += sums.totSold;
        const kkSold = shift.rows.filter(r => r.flavour === 'KALA KHATTA').reduce((s, r) => s + Math.max(0, r.stockOut - r.retQty - r.meltDmg), 0);
        emp.kkPcs += kkSold;
        if (sums.deficitExcess < 0) {
          emp.penalty += Math.abs(sums.deficitExcess);
        }
      }
      const tgt = state.targets.find(t => t.entity.includes(shift.vid));
      if (tgt) {
        tgt.actualPcs += sums.totSold;
        tgt.revenue += sums.totSaleVal;
      }

      addAudit(state.activeRole, `Settled ${shift.vid} (${shift.emp}): ${sums.totSold} sold (${fmtINR(sums.totSaleVal)}), ${sums.totRet} unsold returned to Freezers, Cash ${fmtINR(sums.actualCashInHand)} + Bank ${fmtINR(shift.bankCredited)}, Deficit/Excess ${fmtINR(sums.deficitExcess)}.`);
      toast('Cart Shift Settled', `Freezer Live Stock, Double-Entry Accounts & Payroll Incentives updated!`, 'ok');
      refreshAll();
    }

    /* =========================================================================
       MODULE 7: COUNTER DIRECT POS
       ========================================================================= */
    function renderPOS() {
      const zone = document.getElementById('pos-zone-select').value;
      const items = state.frozenZones.filter(i => i.zone === zone && getLiveFrozenPcs(i) > 0);
      const grid = document.getElementById('pos-tiles-container');
      if (items.length === 0) {
        grid.innerHTML = `<div style="padding:10px;background:var(--amber-50);border:1px solid #fde68a;border-radius:8px;font-size:12px;">No stock available in ${zone}.</div>`;
      } else {
        if (!items.some(i => i.id === state.selectedPOSId)) {
          state.selectedPOSId = items[0].id;
          document.getElementById('pos-price').value = items[0].mrp;
        }
        grid.innerHTML = items.map(i => {
          const live = getLiveFrozenPcs(i);
          return `
            <button type="button" class="pos-tile ${i.id === state.selectedPOSId ? 'selected' : ''}" onclick="selectPOSTile('${i.id}', ${i.mrp})">
              <div style="display:flex;justify-content:space-between;align-items:center;"><strong>${i.flavour} (${i.size})</strong><span class="num" style="color:var(--emerald-600);font-weight:700;">₹${i.mrp}</span></div>
              <div class="num" style="font-size:11px;color:var(--text-muted);">Live: ${live} ${i.zone === 'UN-FREEZE' ? 'packs' : 'pcs'}</div>
            </button>
          `;
        }).join('');
      }
      updatePOSBillPreview();

      document.getElementById('pos-cash-sum').textContent = fmtINR(state.posCashTotals.Cash);
      document.getElementById('pos-upi-sum').textContent = fmtINR(state.posCashTotals.UPI);
      document.getElementById('pos-card-sum').textContent = fmtINR(state.posCashTotals.Card);

      document.getElementById('pos-bills-body').innerHTML = state.posBills.length
        ? state.posBills.map(b => `
        <tr>
          <td class="td-left num"><strong>${b.id}</strong><div style="font-size:10px;color:var(--text-muted);">${b.payMode}</div></td>
          <td class="td-left">${b.flavour}<div style="font-size:10px;color:var(--text-muted);">${b.qtyPcs} units</div></td>
          <td class="td-right"><strong>${fmtINR(b.total)}</strong></td>
          <td class="td-center">${b.returned ? '<span class="badge badge-rose">Returned</span>' : `<button class="btn btn-xs btn-danger-outline" onclick="returnPOSBill('${b.id}')">Return</button>`}</td>
        </tr>
      `).join('')
        : `<tr><td class="td-left" colspan="4" style="padding:14px;color:var(--slate-500);">No POS bills. Module 7 backend is not implemented yet.</td></tr>`;
    }

    function selectPOSTile(id, mrp) {
      state.selectedPOSId = id;
      document.getElementById('pos-price').value = mrp;
      renderPOS();
    }

    function updatePOSBillPreview() {
      const qty = Math.max(1, Number(document.getElementById('pos-qty').value) || 0);
      const price = Math.max(0, Number(document.getElementById('pos-price').value) || 0);
      const disc = Math.min(50, Math.max(0, Number(document.getElementById('pos-discount').value) || 0));
      document.getElementById('pos-unit-pill').textContent = convertUnits(qty).pktsText;
      document.getElementById('pos-net-pill').textContent = fmtINR(qty * price * (1 - disc / 100));
      document.getElementById('pos-disc-alert').classList.toggle('hidden', disc <= 10);
    }

    function handleCompletePOSSale() {
      return blockUnimplemented('Module 7 Counter POS');
      const item = state.frozenZones.find(i => i.id === state.selectedPOSId);
      if (!item) return;
      const qty = Math.max(1, Number(document.getElementById('pos-qty').value) || 0);
      const price = Math.max(0, Number(document.getElementById('pos-price').value) || 0);
      const disc = Math.min(50, Math.max(0, Number(document.getElementById('pos-discount').value) || 0));
      const payMode = document.getElementById('pos-pay-mode').value;
      if (qty > getLiveFrozenPcs(item)) { toast('Insufficient Stock', `Only ${getLiveFrozenPcs(item)} available in ${item.zone}.`, 'warn'); return; }

      const net = Number((qty * price * (1 - disc / 100)).toFixed(2));
      item.netSale += qty;
      const billId = `BILL-${8041 + state.posBills.length}`;
      state.posBills.unshift({ id: billId, zone: item.zone, flavour: `${item.flavour} (${item.size})`, skuId: item.id, qtyPcs: qty, total: net, payMode, returned: false });
      state.posCashTotals[payMode] += net;

      const drAccount = payMode === 'Cash' ? 'Cash-in-Hand' : payMode === 'UPI' ? 'UPI Merchant Pool' : 'HDFC Current Bank';
      postDoubleEntry('Mod 7 POS', drAccount, 'Sales Revenue (Cart, POS & Franchise)', net, `Counter POS ${billId} (${qty} units ${item.flavour})`);

      if (disc > 10) {
        state.governanceApprovals.unshift({ id: `APP-${501 + state.governanceApprovals.length}`, category: 'Sales Correction Approval', by: `${state.activeRole} (${item.zone})`, detail: `${disc}% POS Discount on ${billId} (Net ${fmtINR(net)})`, status: 'Pending' });
      }
      addAudit(state.activeRole, `Generated ${billId} (${fmtINR(net)} via ${payMode}) → deducted from ${item.zone} & posted to Module 9.`);
      document.getElementById('receipt-body').innerHTML = `
        <div style="text-align:center;border-bottom:1px dashed var(--border-med);padding-bottom:6px;"><strong>ICY POPPS INDIA — COUNTER POS</strong><div style="font-size:11px;color:var(--text-muted);">${item.zone}</div></div>
        <div style="display:flex;justify-content:space-between;"><span>Bill: <strong>${billId}</strong></span><span>Mode: <strong>${payMode}</strong></span></div>
        <div style="border-top:1px dashed var(--border-med);border-bottom:1px dashed var(--border-med);padding:6px 0;">
          <div style="display:flex;justify-content:space-between;"><strong>${item.flavour} (${item.size})</strong><strong>${fmtINR(qty * price)}</strong></div>
          <div style="font-size:11px;color:var(--text-muted);">${qty} units × ₹${price}</div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:14px;font-weight:800;"><span>NET PAID</span><span>${fmtINR(net)}</span></div>
      `;
      openModal('receipt-modal');
      refreshAll();
    }

    function returnPOSBill(billId) {
      return blockUnimplemented('Module 7 Counter POS');
      const b = state.posBills.find(x => x.id === billId);
      if (!b || b.returned) return;
      b.returned = true;
      const target = state.frozenZones.find(i => i.id === b.skuId);
      if (target) target.netSale = Math.max(0, target.netSale - b.qtyPcs);
      state.posCashTotals[b.payMode] = Math.max(0, state.posCashTotals[b.payMode] - b.total);
      const crAccount = b.payMode === 'Cash' ? 'Cash-in-Hand' : b.payMode === 'UPI' ? 'UPI Merchant Pool' : 'HDFC Current Bank';
      postDoubleEntry('Mod 7 Return', 'Sales Revenue (Cart, POS & Franchise)', crAccount, b.total, `Sales return reversal for ${b.id}`);
      toast('Sales Return', `${b.id} reversed & stock restored to ${b.zone}.`, 'warn');
      refreshAll();
    }

    function handleCloseCounterDay() {
      return blockUnimplemented('Module 7 Counter POS');
      const total = state.posCashTotals.Cash + state.posCashTotals.UPI + state.posCashTotals.Card;
      state.posCashTotals = { Cash: 0, UPI: 0, Card: 0 };
      toast('Counter Day Closed', `Reconciled ${fmtINR(total)} register total.`, 'ok');
      refreshAll();
    }

    /* =========================================================================
       MODULE 8: FRANCHISE & PARTNER MANAGEMENT
       ========================================================================= */
    function renderModule8() {
      const sel = document.getElementById('fran-select');
      if (window.M8) { window.M8.render(); return; }
      if (!sel) return;
      const prev = sel.value;
      sel.innerHTML = state.franchises.length
        ? state.franchises.map(f => `<option value="${f.id}" ${f.id === prev ? 'selected' : ''}>${f.code || f.id} — ${f.name} (${f.partner || ''})</option>`).join('')
        : '<option value="">No franchise outlets in database</option>';
      syncFranchiseModelUI();

      if (!state.franchises.length) {
        document.getElementById('m8-fran-body').innerHTML = `<tr><td class="td-left" colspan="7" style="padding:14px;color:var(--slate-500);">No franchise partners loaded. Allocation targets appear after Module 5 / master seed; full Module 8 CRM is pending.</td></tr>`;
        document.getElementById('fran-prev-turn').textContent = fmtINR(0);
        document.getElementById('fran-prev-brand').textContent = fmtINR(0);
        document.getElementById('fran-prev-partner').textContent = fmtINR(0);
        return;
      }

      document.getElementById('m8-fran-body').innerHTML = state.franchises.map(f => {
        let modelDesc = `${f.rateVal}% of Turnover`;
        if (f.model === 'PER_PIECE') modelDesc = `₹${f.rateVal} / piece sold`;
        else if (f.model === 'FIXED_FEE') modelDesc = `₹${f.rateVal.toLocaleString('en-IN')} Fixed Fee`;
        else if (f.model === 'CUSTOM_HYBRID') modelDesc = `₹${f.hybridBase.toLocaleString('en-IN')} Base + ${f.rateVal}% Turnover`;

        return `
          <tr>
            <td class="td-left"><strong class="num">${f.id}</strong> — <strong>${f.name}</strong><div style="font-size:11px;color:var(--text-muted);">Partner: ${f.partner}</div></td>
            <td class="td-left"><span class="badge badge-emerald">${f.kyc}</span><div style="font-size:11px;color:var(--text-muted);">Valid till: ${f.validTill}</div></td>
            <td class="td-left"><span class="badge badge-indigo">${modelDesc}</span></td>
            <td class="td-right"><strong>${f.stockPcs.toLocaleString('en-IN')} pcs</strong><div style="font-size:10px;color:var(--text-muted);">${convertUnits(f.stockPcs).pktsText}</div></td>
            <td class="td-right">${fmtINR(f.turnover)}</td>
            <td class="td-right" style="color:var(--sky-700);"><strong>${fmtINR(f.receivable)}</strong></td>
            <td class="td-center">${f.receivable > 0 ? `<button class="btn btn-xs btn-success" onclick="settleFranchiseReceivable('${f.id}')">Settle Payment</button>` : '<span class="badge badge-slate">Settled</span>'}</td>
          </tr>
        `;
      }).join('');
    }

    function syncFranchiseModelUI() {
      const f = state.franchises.find(x => x.id === document.getElementById('fran-select').value);
      if (!f) return;
      document.getElementById('fran-model-type').value = f.model;
      document.getElementById('fran-rate-val').value = f.rateVal;
      document.getElementById('fran-hybrid-base').value = f.hybridBase || 0;
      recalcFranchiseShare();
    }

    function calcFranchiseShareAmount(model, rateVal, hybridBase, soldPcs, turnover) {
      if (model === 'PCT_TURNOVER') return turnover * (rateVal / 100);
      if (model === 'PER_PIECE') return soldPcs * rateVal;
      if (model === 'FIXED_FEE') return rateVal;
      return hybridBase + (turnover * (rateVal / 100));
    }

    function recalcFranchiseShare() {
      const model = document.getElementById('fran-model-type').value;
      const rateVal = Math.max(0, Number(document.getElementById('fran-rate-val').value) || 0);
      const hybridBase = Math.max(0, Number(document.getElementById('fran-hybrid-base').value) || 0);
      const soldPcs = Math.max(0, Number(document.getElementById('fran-sold-pcs').value) || 0);
      const price = Math.max(0, Number(document.getElementById('fran-sell-price').value) || 0);
      const turnover = soldPcs * price;
      const brandShare = calcFranchiseShareAmount(model, rateVal, hybridBase, soldPcs, turnover);
      document.getElementById('fran-prev-turn').textContent = fmtINR(turnover);
      document.getElementById('fran-prev-brand').textContent = fmtINR(brandShare);
      document.getElementById('fran-prev-partner').textContent = fmtINR(Math.max(0, turnover - brandShare));
    }

    function handleFranchiseReportAndSettle(e) {
      e.preventDefault();
      return blockUnimplemented('Module 8 Franchise & Partners');
      e.preventDefault();
      const f = state.franchises.find(x => x.id === document.getElementById('fran-select').value);
      if (!f) return;
      const model = document.getElementById('fran-model-type').value;
      const rateVal = Math.max(0, Number(document.getElementById('fran-rate-val').value) || 0);
      const hybridBase = Math.max(0, Number(document.getElementById('fran-hybrid-base').value) || 0);
      const soldPcs = Math.max(0, Number(document.getElementById('fran-sold-pcs').value) || 0);
      const retDmg = Math.max(0, Number(document.getElementById('fran-ret-dmg').value) || 0);
      const price = Math.max(0, Number(document.getElementById('fran-sell-price').value) || 0);
      if (soldPcs + retDmg > f.stockPcs) { toast('Exceeds Franchise Stock', `${f.name} only holds ${f.stockPcs} pcs.`, 'warn'); return; }

      const turnover = soldPcs * price;
      const brandShare = Number(calcFranchiseShareAmount(model, rateVal, hybridBase, soldPcs, turnover).toFixed(2));
      f.model = model; f.rateVal = rateVal; f.hybridBase = hybridBase;
      f.stockPcs -= (soldPcs + retDmg); f.turnover += turnover; f.receivable += brandShare;
      if (retDmg > 0) { state.wastagePcs += retDmg; state.wastageValue += retDmg * price; }

      postDoubleEntry('Mod 8 Franchise', 'Accounts Receivable (Franchise)', 'Sales Revenue (Cart, POS & Franchise)', brandShare, `Franchise royalty accrued from ${f.name} (${soldPcs} pcs sold)`);
      addAudit(state.activeRole, `Recorded ${soldPcs} pcs sales for ${f.name}. Accrued ${fmtINR(brandShare)} royalty receivable.`);
      toast('Franchise Sales Posted', `Brand share ${fmtINR(brandShare)} added to Receivable & P&L.`, 'ok');
      refreshAll();
    }

    function settleFranchiseReceivable(franId) {
      return blockUnimplemented('Module 8 Franchise & Partners');
      const f = state.franchises.find(x => x.id === franId);
      if (!f || f.receivable <= 0) return;
      const amt = f.receivable;
      f.receivable = 0;
      postDoubleEntry('Mod 8 Settlement', 'HDFC Current Bank', 'Accounts Receivable (Franchise)', amt, `Franchise royalty settlement received from ${f.name}`);
      addAudit(state.activeRole, `Settled ${fmtINR(amt)} from ${f.name} into HDFC Current Bank.`);
      toast('Franchise Settled', `Received ${fmtINR(amt)} into Bank Account.`, 'ok');
      refreshAll();
    }

    function handleRegisterFranchise(e) {
      e.preventDefault();
      return blockUnimplemented('Module 8 Franchise & Partners');
    }

    /* =========================================================================
       MODULE 9: DOUBLE-ENTRY ACCOUNTS & FINANCIAL STATEMENTS
       ========================================================================= */
    function renderModule9() {
      const cash = state.accounts.find(a => a.code === '1010')?.balance || 0;
      const bank = state.accounts.find(a => a.code === '1020')?.balance || 0;
      const upi = state.accounts.find(a => a.code === '1030')?.balance || 0;

      document.getElementById('acc-cash-bal').textContent = fmtINR(cash);
      document.getElementById('acc-bank-bal').textContent = fmtINR(bank);
      document.getElementById('acc-upi-bal').textContent = fmtINR(upi);

      const opts = state.accounts.map(a => `<option value="${a.name}">${a.code} — ${a.name} (${a.normal})</option>`).join('');
      const drSel = document.getElementById('jv-dr-acc');
      const crSel = document.getElementById('jv-cr-acc');
      if (!drSel.innerHTML) { drSel.innerHTML = opts; crSel.innerHTML = opts; applyJVPreset(); }

      document.getElementById('m9-gl-body').innerHTML = state.journals.map(j => `
        <tr>
          <td class="td-left num"><strong>${j.id}</strong></td>
          <td class="td-left"><span class="badge badge-slate">${j.source}</span><div style="font-size:10px;color:var(--text-muted);">${j.date}</div></td>
          <td class="td-left" style="color:var(--emerald-600);"><strong>Dr: ${j.dr}</strong></td>
          <td class="td-left" style="color:var(--sky-700);"><strong>Cr: ${j.cr}</strong></td>
          <td class="td-left" style="white-space:normal;">${j.narration}</td>
          <td class="td-right"><strong>${fmtINR(j.amount)}</strong></td>
          <td class="td-center"><button class="btn btn-xs ${j.recon ? 'btn-success' : 'btn-outline'}" onclick="toggleRecon('${j.id}')">${j.recon ? 'Reconciled' : 'Pending'}</button></td>
        </tr>
      `).join('');

      let totalDr = 0, totalCr = 0;
      const tbRows = state.accounts.map(a => {
        const dr = a.normal === 'Dr' ? a.balance : 0;
        const cr = a.normal === 'Cr' ? a.balance : 0;
        totalDr += dr; totalCr += cr;
        return `<tr><td class="td-left num">${a.code}</td><td class="td-left"><strong>${a.name}</strong></td><td class="td-left"><span class="badge badge-slate">${a.group}</span></td><td class="td-right">${dr > 0 ? fmtINR(dr) : '—'}</td><td class="td-right">${cr > 0 ? fmtINR(cr) : '—'}</td></tr>`;
      }).join('');

      document.getElementById('m9-tb-body').innerHTML = tbRows + `
        <tr style="background:#0f172a;color:#ffffff;font-weight:800;">
          <td class="td-left" colspan="3">TRIAL BALANCE TOTAL (DOUBLE-ENTRY VERIFIED)</td>
          <td class="td-right" style="color:#34d399;">${fmtINR(totalDr)}</td>
          <td class="td-right" style="color:#38bdf8;">${fmtINR(totalCr)}</td>
        </tr>
      `;
      document.getElementById('acc-trial-total').textContent = fmtINR(totalDr);
      document.getElementById('acc-dr-cr-diff').textContent = `Total Dr = Total Cr (Diff: ${fmtINR(Math.abs(totalDr - totalCr))})`;

      const rev = state.accounts.find(a => a.code === '4010')?.balance || 0;
      const cogs = state.accounts.find(a => a.code === '5010')?.balance || 0;
      const opex = state.accounts.find(a => a.code === '5020')?.balance || 0;
      const grossProfit = rev - cogs;
      const netProfit = grossProfit - opex;

      document.getElementById('m9-pl-content').innerHTML = `
        <div class="table-wrap">
          <table>
            <thead><tr><th class="th-left" colspan="2">Profit &amp; Loss Statement (Live)</th></tr></thead>
            <tbody>
              <tr><td class="td-left">Sales &amp; Franchise Revenue (4010)</td><td class="td-right" style="color:var(--emerald-600);"><strong>${fmtINR(rev)}</strong></td></tr>
              <tr><td class="td-left">Less: Cost of Goods Sold / Liquid Purchases (5010)</td><td class="td-right" style="color:var(--rose-600);">-${fmtINR(cogs)}</td></tr>
              <tr style="background:#f8fafc;"><td class="td-left"><strong>Gross Profit</strong></td><td class="td-right"><strong>${fmtINR(grossProfit)}</strong></td></tr>
              <tr><td class="td-left">Less: Operating &amp; Payroll Expenses (5020)</td><td class="td-right" style="color:var(--rose-600);">-${fmtINR(opex)}</td></tr>
              <tr style="background:#0f172a;color:#ffffff;"><td class="td-left"><strong>NET PROFIT</strong></td><td class="td-right" style="color:#34d399;"><strong>${fmtINR(netProfit)}</strong></td></tr>
            </tbody>
          </table>
        </div>
        <div class="callout callout-emerald" style="align-items:flex-start;flex-direction:column;">
          <strong>Real-Time Double-Entry Synchronization:</strong>
          <span>Every Cart Shift Settlement (Cash Brought − Opening Cash + Bank/UPI), Counter POS Bill, Franchise Settlement, Supplier Payment, Expense Entry, and Payroll Run automatically posts balanced Dr/Cr vouchers into this P&amp;L and Balance Sheet.</span>
        </div>
      `;

      const totalAssets = state.accounts.filter(a => a.group.includes('Asset')).reduce((s, a) => s + a.balance, 0);
      const totalLiabEq = state.accounts.filter(a => a.group.includes('Liability') || a.group === 'Equity').reduce((s, a) => s + a.balance, 0) + netProfit;

      document.getElementById('m9-bs-content').innerHTML = `
        <div class="table-wrap">
          <table>
            <thead><tr><th class="th-left" colspan="2">Balance Sheet (Assets = Liabilities + Equity)</th></tr></thead>
            <tbody>
              <tr><td class="td-left">Cash, Bank &amp; UPI Balances</td><td class="td-right">${fmtINR(cash + bank + upi)}</td></tr>
              <tr><td class="td-left">Franchise Receivables, Advances &amp; Inventory</td><td class="td-right">${fmtINR(totalAssets - (cash + bank + upi) - 645200)}</td></tr>
              <tr><td class="td-left">Fixed Assets (Freezers &amp; SPV Carts)</td><td class="td-right">${fmtINR(645200)}</td></tr>
              <tr style="background:#f8fafc;"><td class="td-left"><strong>TOTAL ASSETS</strong></td><td class="td-right"><strong>${fmtINR(totalAssets)}</strong></td></tr>
              <tr><td class="td-left">Supplier Payables &amp; Equipment Loan</td><td class="td-right">${fmtINR((state.accounts.find(a=>a.code==='2010')?.balance||0) + (state.accounts.find(a=>a.code==='2200')?.balance||0))}</td></tr>
              <tr><td class="td-left">Owner Capital + Current Net Profit</td><td class="td-right">${fmtINR((state.accounts.find(a=>a.code==='3000')?.balance||0) + netProfit)}</td></tr>
              <tr style="background:#0f172a;color:#ffffff;"><td class="td-left"><strong>TOTAL LIABILITIES &amp; EQUITY</strong></td><td class="td-right" style="color:#38bdf8;"><strong>${fmtINR(totalLiabEq)}</strong></td></tr>
            </tbody>
          </table>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th class="th-left" colspan="2">Cash Flow Statement Summary</th></tr></thead>
            <tbody>
              <tr><td class="td-left">Operating Cash Inflows (Sales &amp; Franchise)</td><td class="td-right" style="color:var(--emerald-600);">+${fmtINR(rev)}</td></tr>
              <tr><td class="td-left">Operating Cash Outflows (Purchases &amp; Expenses)</td><td class="td-right" style="color:var(--rose-600);">-${fmtINR(cogs + opex)}</td></tr>
              <tr><td class="td-left">Financing (Equipment Term Loan)</td><td class="td-right">+${fmtINR(185000)}</td></tr>
              <tr style="background:#f8fafc;"><td class="td-left"><strong>Closing Cash, Bank &amp; UPI Liquidity</strong></td><td class="td-right"><strong>${fmtINR(cash + bank + upi)}</strong></td></tr>
            </tbody>
          </table>
        </div>
      `;
    }

    function applyJVPreset() {
      const p = document.getElementById('jv-preset').value;
      const dr = document.getElementById('jv-dr-acc');
      const cr = document.getElementById('jv-cr-acc');
      const nar = document.getElementById('jv-narration');
      if (p === 'CASH_BANK') { dr.value = 'HDFC Current Bank'; cr.value = 'Cash-in-Hand'; nar.value = 'Cash-to-Bank deposit into HDFC Current A/C'; }
      else if (p === 'UPI_BANK') { dr.value = 'HDFC Current Bank'; cr.value = 'UPI Merchant Pool'; nar.value = 'UPI QR batch settlement to Bank'; }
      else if (p === 'LOAN_IN') { dr.value = 'HDFC Current Bank'; cr.value = 'Equipment Term Loan'; nar.value = 'Cold-chain freezer loan disbursement received'; }
    }

    function handleManualJournal(e) {
      e.preventDefault();
      return blockUnimplemented('Module 9 Accounts');
      e.preventDefault();
      const dr = document.getElementById('jv-dr-acc').value;
      const cr = document.getElementById('jv-cr-acc').value;
      const amt = Math.max(1, Number(document.getElementById('jv-amount').value) || 0);
      const nar = document.getElementById('jv-narration').value.trim();
      if (dr === cr) { toast('Invalid Entry', 'Debit and Credit accounts must be different.', 'warn'); return; }
      postDoubleEntry('Mod 9 Manual JV', dr, cr, amt, nar);
      addAudit(state.activeRole, `Posted Manual Double-Entry Voucher: Dr ${dr} / Cr ${cr} for ${fmtINR(amt)}.`);
      toast('Voucher Posted', `Balanced Dr/Cr entry of ${fmtINR(amt)} recorded.`, 'ok');
      refreshAll();
    }

    function toggleRecon(jvId) {
      const j = state.journals.find(x => x.id === jvId);
      if (j) { j.recon = !j.recon; renderModule9(); }
    }

    /* =========================================================================
       MODULE 11: HR & EMPLOYEE MANAGEMENT
       ========================================================================= */
    function renderModule11() {
      document.getElementById('adv-emp-select').innerHTML = state.employees.filter(e => e.status === 'Active').map(e => `<option value="${e.id}">${e.id} — ${e.name} (${e.desig})</option>`).join('');
      document.getElementById('m11-emp-body').innerHTML = state.employees.map(emp => `
        <tr>
          <td class="td-left"><strong class="num">${emp.id}</strong> — <strong>${emp.name}</strong><div style="font-size:11px;color:var(--text-muted);">Base: ${fmtINR(emp.baseSal)}/mo</div></td>
          <td class="td-left"><strong>${emp.desig}</strong><div style="font-size:11px;color:var(--text-muted);">${emp.dept}</div></td>
          <td class="td-left"><span class="badge badge-emerald">${emp.kyc}</span><div style="font-size:11px;color:var(--text-muted);">Joined: ${emp.joining}</div></td>
          <td class="td-left num">Shift: ${emp.shift}<div style="font-size:11px;color:var(--sky-700);">VID: <strong>${emp.cartId}</strong></div></td>
          <td class="td-center"><button class="btn btn-xs btn-outline num" onclick="cycleAttendance('${emp.id}')" title="Click to toggle days present">${emp.daysPresent} / 30 Days</button></td>
          <td class="td-right" style="color:var(--amber-600);">${fmtINR(emp.advance)}</td>
          <td class="td-center">
            ${emp.status === 'Active'
              ? `<div style="display:flex;gap:4px;justify-content:center;"><span class="badge badge-emerald">Active</span><button class="btn btn-xs btn-danger-outline" onclick="offboardEmployee('${emp.id}')">Exit</button></div>`
              : `<span class="badge badge-rose">${emp.status}</span>`}
          </td>
        </tr>
      `).join('');
    }

    function cycleAttendance(empId) {
      const emp = state.employees.find(e => e.id === empId);
      if (!emp) return;
      emp.daysPresent = emp.daysPresent >= 30 ? 26 : emp.daysPresent + 1;
      refreshAll();
    }

    function handleAddEmployee(e) {
      e.preventDefault();
      return blockUnimplemented('Module 11 HR & Employees');
      e.preventDefault();
      const id = `EMP-00${state.employees.length + 1}`;
      state.employees.push({ id, name: document.getElementById('emp-new-name').value.trim(), desig: document.getElementById('emp-new-desig').value.trim(), dept: document.getElementById('emp-new-dept').value, kyc: 'Aadhaar + PAN Verified', joining: '2026-12-02', shift: 'MORNING', cartId: 'Unassigned', daysPresent: 30, baseSal: Number(document.getElementById('emp-new-sal').value) || 14000, advance: 0, penalty: 0, soldPcs: 0, kkPcs: 0, paidThisMonth: false, status: 'Active' });
      closeModal('add-emp-modal');
      toast('Employee Onboarded', `${id} added to HR & Payroll.`, 'ok');
      refreshAll();
    }

    function handleIssueAdvance(e) {
      e.preventDefault();
      return blockUnimplemented('Module 11 HR & Employees');
      e.preventDefault();
      const emp = state.employees.find(x => x.id === document.getElementById('adv-emp-select').value);
      const amt = Math.max(100, Number(document.getElementById('adv-amount').value) || 0);
      const payAcc = document.getElementById('adv-pay-acc').value;
      if (!emp) return;
      emp.advance += amt;
      postDoubleEntry('Mod 11 HR Advance', 'Employee Advances Receivable', payAcc, amt, `Salary advance issued to ${emp.name} (${emp.id})`);
      addAudit(state.activeRole, `Issued ${fmtINR(amt)} advance to ${emp.name} via ${payAcc}.`);
      toast('Advance Issued', `${fmtINR(amt)} recorded in Employee Advance Ledger.`, 'ok');
      closeModal('emp-advance-modal');
      refreshAll();
    }

    function offboardEmployee(empId) {
      const emp = state.employees.find(x => x.id === empId);
      if (emp) { emp.status = 'Resigned'; addAudit(state.activeRole, `Marked ${emp.name} (${emp.id}) as Resigned.`); refreshAll(); }
    }

    /* =========================================================================
       MODULE 12: RECRUITMENT & HR LEAD MANAGEMENT
       ========================================================================= */
    function handleAddCandidate(e) {
      e.preventDefault();
      return blockUnimplemented('Module 12 Recruitment');
      e.preventDefault();
      const id = `LEAD-${101 + state.candidates.length}`;
      state.candidates.unshift({
        id,
        name: document.getElementById('rec-name').value.trim(),
        phone: document.getElementById('rec-phone').value.trim(),
        position: document.getElementById('rec-pos').value,
        source: document.getElementById('rec-source').value,
        interviewDate: document.getElementById('rec-date').value,
        docStatus: 'Verified',
        stage: 'Selected',
        followUp: 'Ready for offer & onboarding',
        converted: false
      });
      toast('Candidate Registered', `${id} added to Recruitment Pipeline.`, 'ok');
      refreshAll();
    }

    function convertLeadToEmployee(leadId) {
      return blockUnimplemented('Module 12 Recruitment');
      const lead = state.candidates.find(c => c.id === leadId);
      if (!lead || lead.converted) return;
      lead.converted = true;
      lead.stage = 'Hired & Converted';
      const empId = `EMP-00${state.employees.length + 1}`;
      state.employees.push({
        id: empId,
        name: lead.name,
        desig: lead.position,
        dept: lead.position.includes('Cart') ? 'Field Sales' : lead.position.includes('Freezer') ? 'Cold Chain & Operations' : 'Accounts & Admin',
        kyc: 'Verified via Recruitment',
        joining: '2026-12-02',
        shift: 'MORNING',
        cartId: 'Unassigned',
        daysPresent: 30,
        baseSal: 13500,
        advance: 0,
        penalty: 0,
        soldPcs: 0,
        kkPcs: 0,
        paidThisMonth: false,
        status: 'Active'
      });
      addAudit(state.activeRole, `Converted Recruitment Lead ${lead.name} (${lead.id}) → Employee ${empId} in Module 11 & Module 13 Payroll.`);
      toast('Lead Converted to Employee', `${lead.name} is now ${empId} in HR & Payroll!`, 'ok');
      refreshAll();
    }

    function renderModule12() {
      document.getElementById('m12-rec-body').innerHTML = state.candidates.map(c => {
        const badge = c.converted ? 'badge-indigo' : c.stage === 'Selected' ? 'badge-emerald' : 'badge-amber';
        return `
          <tr>
            <td class="td-left"><strong class="num">${c.id}</strong> — <strong>${c.name}</strong><div class="num" style="font-size:11px;color:var(--text-muted);">${c.phone}</div></td>
            <td class="td-left"><strong>${c.position}</strong><div style="font-size:11px;color:var(--text-muted);">Source: ${c.source}</div></td>
            <td class="td-left num">${c.interviewDate}</td>
            <td class="td-center"><span class="badge ${c.docStatus === 'Verified' ? 'badge-emerald' : 'badge-amber'}">${c.docStatus}</span></td>
            <td class="td-center"><span class="badge ${badge}">${c.stage}</span></td>
            <td class="td-left" style="font-size:11.5px;">${c.followUp}</td>
            <td class="td-center">
              ${c.converted
                ? '<span class="badge badge-slate">In HR Roster</span>'
                : `<button class="btn btn-xs btn-success" onclick="convertLeadToEmployee('${c.id}')">Convert to Employee →</button>`}
            </td>
          </tr>
        `;
      }).join('');
    }

    /* =========================================================================
       MODULE 13: SALARY, INCENTIVE & PAYROLL MANAGEMENT
       ========================================================================= */
    function calcEmployeePayroll(emp) {
      const perPc = Number(document.getElementById('rule-per-pc')?.value) || 0.5;
      const flavBonus = Number(document.getElementById('rule-flavour-bonus')?.value) || 0.25;
      const tgtBonus = Number(document.getElementById('rule-target-bonus')?.value) || 1500;
      const workDays = Math.max(1, Number(document.getElementById('rule-work-days')?.value) || 30);

      const attPay = Math.round((emp.baseSal / workDays) * emp.daysPresent);
      const tgtObj = state.targets.find(t => t.entity.toLowerCase().includes(emp.name.toLowerCase()));
      const hitTarget = tgtObj && tgtObj.actualPcs >= tgtObj.monthlyPcs;
      const incentive = Math.round((emp.soldPcs * perPc) + (emp.kkPcs * flavBonus) + (hitTarget ? tgtBonus : 0));
      const deductions = emp.advance + emp.penalty;
      const netPayable = Math.max(0, attPay + incentive - deductions);
      return { attPay, incentive, deductions, netPayable, hitTarget };
    }

    function renderModule13() {
      document.getElementById('m13-pay-body').innerHTML = state.employees.filter(e => e.status === 'Active').map(emp => {
        const p = calcEmployeePayroll(emp);
        return `
          <tr>
            <td class="td-left"><strong class="num">${emp.id}</strong> — <strong>${emp.name}</strong><div style="font-size:11px;color:var(--text-muted);">${emp.desig} (${emp.daysPresent}/30d)</div></td>
            <td class="td-right">${fmtINR(emp.baseSal)}</td>
            <td class="td-right">${fmtINR(p.attPay)}</td>
            <td class="td-right" style="color:var(--emerald-600);"><strong>+${fmtINR(p.incentive)}</strong></td>
            <td class="td-right" style="color:var(--rose-600);">-${fmtINR(p.deductions)}</td>
            <td class="td-right"><strong>${fmtINR(p.netPayable)}</strong></td>
            <td class="td-center">${emp.paidThisMonth ? '<span class="badge badge-emerald">Paid</span>' : '<span class="badge badge-amber">Ready</span>'}</td>
            <td class="td-center">
              <div style="display:flex;gap:5px;justify-content:center;">
                <button class="btn btn-xs btn-outline" onclick="openSalarySlip('${emp.id}')">Slip</button>
                ${emp.paidThisMonth ? '' : `<button class="btn btn-xs btn-success" onclick="disbursePayroll('${emp.id}')">Pay Now</button>`}
              </div>
            </td>
          </tr>
        `;
      }).join('');
    }

    function openSalarySlip(empId) {
      const emp = state.employees.find(e => e.id === empId);
      if (!emp) return;
      const p = calcEmployeePayroll(emp);
      document.getElementById('receipt-body').innerHTML = `
        <div style="text-align:center;border-bottom:1px dashed var(--border-med);padding-bottom:6px;"><strong>ICY POPPS INDIA — SALARY SLIP</strong><div style="font-size:11px;color:var(--text-muted);">Pay Period: December 2026</div></div>
        <div style="display:flex;justify-content:space-between;"><span>Emp: <strong>${emp.name} (${emp.id})</strong></span><span>Days: <strong>${emp.daysPresent}/30</strong></span></div>
        <div style="border-top:1px dashed var(--border-med);border-bottom:1px dashed var(--border-med);padding:6px 0;display:flex;flex-direction:column;gap:4px;">
          <div style="display:flex;justify-content:space-between;"><span>Attendance-Adjusted Base</span><span>${fmtINR(p.attPay)}</span></div>
          <div style="display:flex;justify-content:space-between;color:var(--emerald-600);"><span>Sales &amp; Flavour Incentives</span><span>+${fmtINR(p.incentive)}</span></div>
          <div style="display:flex;justify-content:space-between;color:var(--rose-600);"><span>Advance &amp; Cart Deficit Deductions</span><span>-${fmtINR(p.deductions)}</span></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:14px;font-weight:800;"><span>NET SALARY PAYABLE</span><span>${fmtINR(p.netPayable)}</span></div>
      `;
      openModal('receipt-modal');
    }

    function disbursePayroll(empId) {
      const emp = state.employees.find(e => e.id === empId);
      if (!emp || emp.paidThisMonth) return;
      const p = calcEmployeePayroll(emp);
      const advRecovered = emp.advance;
      emp.advance = 0;
      emp.paidThisMonth = true;

      state.expenses.unshift({ id: `EXP-${301 + state.expenses.length}`, date: '2026-12-02', category: 'Salary and incentives', branch: 'Central Cold Storage (Kolkata)', dept: emp.dept, asset: emp.cartId !== '—' ? emp.cartId : 'General / Branch', note: `Payroll & Incentives: ${emp.name} (${emp.id})`, payAcc: 'HDFC Current Bank', amount: p.attPay + p.incentive });
      postDoubleEntry('Mod 13 Payroll', 'Operating & Payroll Expenses', 'HDFC Current Bank', p.netPayable, `Net salary & incentives disbursed to ${emp.name} (${emp.id})`);
      if (advRecovered > 0) postDoubleEntry('Mod 13 Payroll', 'Operating & Payroll Expenses', 'Employee Advances Receivable', advRecovered, `Advance recovered from ${emp.name} salary`);

      addAudit(state.activeRole, `Disbursed payroll for ${emp.name}: Net ${fmtINR(p.netPayable)} + Advance Recovery ${fmtINR(advRecovered)} → synced to Module 9 & 10.`);
      toast('Payroll Disbursed', `Paid ${fmtINR(p.netPayable)} to ${emp.name}.`, 'ok');
      refreshAll();
    }

    /* =========================================================================
       MODULE 14: SALES TARGET & PERFORMANCE MANAGEMENT
       ========================================================================= */
    function renderModule14() {
      const sel = document.getElementById('tgt-entity-select');
      const prev = sel.value;
      sel.innerHTML = state.targets.map(t => `<option value="${t.id}" ${t.id === prev ? 'selected' : ''}>${t.segment}: ${t.entity}</option>`).join('');

      const ranked = [...state.targets].sort((a, b) => (b.actualPcs / b.monthlyPcs) - (a.actualPcs / a.monthlyPcs));
      document.getElementById('m14-rank-body').innerHTML = ranked.map((t, idx) => {
        const pct = Math.round((t.actualPcs / t.monthlyPcs) * 100);
        const asp = t.actualPcs > 0 ? (t.revenue / t.actualPcs).toFixed(2) : '0.00';
        const eligible = pct >= 100;
        return `
          <tr>
            <td class="td-center"><span class="badge ${idx === 0 ? 'badge-amber' : 'badge-slate'} num">#${idx + 1}</span></td>
            <td class="td-left"><span class="badge badge-sky">${t.segment}</span> <strong>${t.entity}</strong></td>
            <td class="td-right">${t.monthlyPcs.toLocaleString('en-IN')} pcs</td>
            <td class="td-right"><strong>${t.actualPcs.toLocaleString('en-IN')} pcs</strong></td>
            <td class="td-right" style="color:${eligible ? 'var(--emerald-600)' : 'var(--amber-600)'};"><strong>${pct}%</strong></td>
            <td class="td-right">₹${asp}</td>
            <td class="td-right"><strong>${fmtINR(t.revenue)}</strong></td>
            <td class="td-right" style="color:var(--emerald-600);">${t.growth}</td>
            <td class="td-center">${eligible ? '<span class="badge badge-emerald">Eligible (100%+)</span>' : '<span class="badge badge-amber">In Progress</span>'}</td>
          </tr>
        `;
      }).join('');
    }

    function handleUpdateTarget(e) {
      e.preventDefault();
      return blockUnimplemented('Module 14 Sales Targets');
      e.preventDefault();
      const t = state.targets.find(x => x.id === document.getElementById('tgt-entity-select').value);
      if (!t) return;
      t.dailyPcs = Number(document.getElementById('tgt-daily-pcs').value) || t.dailyPcs;
      t.monthlyPcs = Number(document.getElementById('tgt-monthly-pcs').value) || t.monthlyPcs;
      toast('Target Updated', `Updated target for ${t.entity} to ${t.monthlyPcs.toLocaleString('en-IN')} pcs/mo.`, 'ok');
      refreshAll();
    }

    /* =========================================================================
       MODULE 15: REPORTING & BUSINESS INTELLIGENCE (BI)
       ========================================================================= */
    let currentBIHeaders = [];
    let currentBIRows = [];

    function renderModule15() {
      const rpt = document.getElementById('bi-report-select').value;
      const box = document.getElementById('m15-report-table');

      if (rpt === 'FLAVOUR_SALES') {
        currentBIHeaders = ['Flavour / Product', 'Sizes', 'Pieces / Packs Sold', 'Packets (36s)', 'Boxes (432s)', 'Revenue (₹)'];
        currentBIRows = [];
      } else if (rpt === 'SIZE_SALES') {
        currentBIHeaders = ['Pack Size', 'Unit Price', 'Total Units Sold', 'Boxes (432s)', 'Gross Revenue'];
        currentBIRows = [];
      } else if (rpt === 'DAILY_MONTHLY') {
        currentBIHeaders = ['Period / Channel', 'Units Sold', 'Gross Sales', 'Direct Cost', 'Net Contribution'];
        currentBIRows = [];
      } else if (rpt === 'CART_SALES') {
        currentBIHeaders = ['Vehicle ID', 'Rider & Zone', 'Opening Cash', 'Cash Brought', 'Bank/UPI Credited', 'Actual Sale', 'Deficit / Excess'];
        currentBIRows = Object.values(state.cartShifts).map(c => {
          let fin = 0;
          c.rows.forEach(r => {
            const s = Math.max(0, r.stockOut - r.retQty - r.meltDmg);
            fin += s * r.mrp;
          });
          const def = ((c.cashBrought - c.openingCash) + c.bankCredited) - fin;
          return [c.vid, `${c.emp} (${c.zone})`, fmtINR(c.openingCash), fmtINR(c.cashBrought), fmtINR(c.bankCredited), fmtINR(fin), fmtINR(def)];
        });
      } else if (rpt === 'EMP_SALES') {
        currentBIHeaders = ['Emp ID', 'Employee Name', 'Vehicle / Dept', 'Days Present', 'Units Sold', 'Monthly Base'];
        currentBIRows = state.employees.map(e => [e.id, e.name, e.cartId !== '—' ? e.cartId : e.dept, `${e.daysPresent}/30`, `${e.soldPcs} pcs`, fmtINR(e.baseSal)]);
      } else if (rpt === 'FRAN_SALES') {
        currentBIHeaders = ['Franchise ID', 'Outlet Name', 'Share Model', 'Stock Held', 'Turnover', 'Brand Receivable'];
        currentBIRows = state.franchises.map(f => [f.id, f.name, f.model, `${f.stockPcs} pcs`, fmtINR(f.turnover), fmtINR(f.receivable)]);
      } else if (rpt === 'PURCHASE_SUP') {
        currentBIHeaders = ['PO #', 'Supplier', 'Product & Size', 'Ordered Pcs', 'Amount', 'Status'];
        currentBIRows = state.purchaseOrders.map(p => [p.id, p.supplier, `${p.flavour} ${p.size}`, `${p.orderedPcs} pcs`, fmtINR(p.orderedPcs * p.rate), p.status]);
      } else if (rpt === 'LIQUID_STOCK') {
        currentBIHeaders = ['Product & Size', 'Batch', 'Warehouse', 'Pieces', 'Packets (36s)', 'Boxes (432s)'];
        currentBIRows = state.liquidInventory.map(i => [`${i.flavour} ${i.size}`, i.batch, i.location, `${i.pcs} pcs`, convertUnits(i.pcs).pktsText, convertUnits(i.pcs).boxesText]);
      } else if (rpt === 'FROZEN_STOCK') {
        currentBIHeaders = ['Storage Zone', 'Product & Size', 'Live Stock (pcs)', 'Packets (36s)', 'Boxes (432s)'];
        currentBIRows = state.frozenZones.map(i => {
          const live = getLiveFrozenPcs(i);
          return [i.zone, `${i.flavour} (${i.size})`, `${live}`, i.zone === 'UN-FREEZE' ? '—' : convertUnits(live).pktsText, i.zone === 'UN-FREEZE' ? '—' : convertUnits(live).boxesText];
        });
      } else if (rpt === 'FREEZER_UTIL') {
        currentBIHeaders = ['Storage Zone', 'Dedicated SKU', 'Capacity (pcs)', 'Temp (°C)', 'Maintenance Status'];
        currentBIRows = state.freezers.map(f => [f.id, f.dedicated, `${f.capacityPcs} pcs`, `${f.tempC}°C`, f.maintenance]);
      } else if (rpt === 'WASTAGE') {
        currentBIHeaders = ['Loss Stage', 'Recorded Quantity', 'Estimated Value', 'Control Action'];
        currentBIRows = state.wastagePcs > 0
          ? [['Recorded Wastage (posted modules)', `${state.wastagePcs} pcs`, fmtINR(state.wastageValue), 'From live module postings only']]
          : [];
      } else if (rpt === 'EXPENSE') {
        currentBIHeaders = ['Date', 'Category', 'Branch', 'Asset / Vehicle', 'Amount'];
        currentBIRows = state.expenses.map(x => [x.date, x.category, x.branch, x.asset, fmtINR(x.amount)]);
      } else {
        currentBIHeaders = ['Financial Metric', 'Ledger Account', 'Current Balance'];
        currentBIRows = state.accounts.map(a => [a.group, `${a.code} — ${a.name}`, fmtINR(a.balance)]);
      }

      const bodyHtml = currentBIRows.length
        ? currentBIRows.map(r => `<tr>${r.map((c, i) => `<td class="${i >= r.length - 2 ? 'td-right' : 'td-left'}">${c}</td>`).join('')}</tr>`).join('')
        : `<tr><td class="td-left" colspan="${Math.max(1, currentBIHeaders.length)}" style="padding:16px;color:var(--slate-500);">No records found. Reports use live database-backed state only (Modules 2–5 where implemented).</td></tr>`;
      box.innerHTML = `
        <table>
          <thead><tr>${currentBIHeaders.map((h, i) => `<th class="${i >= currentBIHeaders.length - 2 ? 'th-right' : 'th-left'}">${h}</th>`).join('')}</tr></thead>
          <tbody>${bodyHtml}</tbody>
        </table>
      `;
    }

    function exportCurrentReportCSV() {
      const csv = [currentBIHeaders.join(','), ...currentBIRows.map(r => r.map(v => `"${String(v).replace(/"/g, '""')}"`).join(','))].join('\n');
      const a = document.createElement('a');
      a.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv);
      a.download = `icy-popps-${document.getElementById('bi-report-select').value.toLowerCase()}.csv`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      toast('Report Exported', 'Downloaded CSV report file.', 'ok');
    }

    /* =========================================================================
       MODULE 16: AUDIT, SECURITY & APPROVAL MANAGEMENT
       ========================================================================= */
    function renderModule16() {
      document.getElementById('m16-role-label').textContent = state.activeRole;
      const pending = state.governanceApprovals.filter(g => g.status === 'Pending');
      document.getElementById('m16-app-badge').textContent = `${pending.length} Pending`;

      document.getElementById('m16-app-body').innerHTML = state.governanceApprovals.length
        ? state.governanceApprovals.map(g => {
        const badge = g.status === 'Approved' ? 'badge-emerald' : g.status === 'Rejected' ? 'badge-rose' : 'badge-amber';
        return `
          <tr>
            <td class="td-left num"><strong>${g.id}</strong></td>
            <td class="td-left"><span class="badge badge-indigo">${g.category}</span></td>
            <td class="td-left">${g.by}</td>
            <td class="td-left" style="white-space:normal;">${g.detail}</td>
            <td class="td-center"><span class="badge ${badge}">${g.status}</span></td>
            <td class="td-center">
              ${g.status === 'Pending'
                ? `<div style="display:flex;gap:5px;justify-content:center;">
                    <button class="btn btn-xs btn-success" onclick="decideGovernance('${g.id}', 'Approved')">Approve</button>
                    <button class="btn btn-xs btn-danger-outline" onclick="decideGovernance('${g.id}', 'Rejected')">Reject</button>
                   </div>`
                : '—'}
            </td>
          </tr>
        `;
      }).join('')
        : `<tr><td class="td-left" colspan="6" style="padding:14px;color:var(--slate-500);">No pending governance approvals.</td></tr>`;

      document.getElementById('m16-audit-body').innerHTML = state.auditLogs.length
        ? state.auditLogs.map(a => `
        <tr>
          <td class="td-left num" style="color:var(--text-muted);">${a.time}</td>
          <td class="td-left"><strong>${a.user}</strong></td>
          <td class="td-left" style="white-space:normal;">${a.msg}</td>
        </tr>
      `).join('')
        : `<tr><td class="td-left" colspan="3" style="padding:14px;color:var(--slate-500);">No client-side audit entries. Posted module actions are stored in the database audit log.</td></tr>`;

      document.getElementById('m16-edit-body').innerHTML = state.editHistory.map(e => `
        <tr>
          <td class="td-left num"><strong>${e.record}</strong></td>
          <td class="td-left"><span class="badge badge-slate">${e.type}</span></td>
          <td class="td-left" style="white-space:normal;">${e.change}</td>
        </tr>
      `).join('');
    }

    function decideGovernance(id, decision) {
      return blockUnimplemented('Module 16 Audit & Approvals');
      if (!canApprove()) {
        toast('RBAC Permission Denied', `Role "${state.activeRole}" cannot approve governance requests. Switch to Business Owner or Manager.`, 'warn');
        return;
      }
      const g = state.governanceApprovals.find(x => x.id === id);
      if (!g) return;
      g.status = decision;
      state.editHistory.unshift({ record: g.id, type: g.category, change: `Pending → ${decision} (signed off by ${state.activeRole})` });
      addAudit(state.activeRole, `${decision} [${g.id}] ${g.category}: ${g.detail}`);
      toast(`Request ${decision}`, `${g.id} marked ${decision}.`, decision === 'Approved' ? 'ok' : 'warn');
      refreshAll();
    }

    /* =========================================================================
       MASTER REACTIVE RENDER LOOP
       ========================================================================= */
    function refreshAll() {
      // Liquid transfer selects are owned by Module 3 API boot — do not overwrite with empty prototype state.
      renderModule1();
      renderModule2();
      renderModule3();
      renderModule4();
      renderModule5();
      renderModule6();
      renderModule8();
      renderModule9();
      renderModule11();
      renderModule12();
      renderModule13();
      renderModule14();
      renderModule15();
      renderModule16();
      lucide.createIcons();
    }

    

    /* =========================================================================
       LARAVEL PHASE-1 ROUTING BRIDGE (prototype UI preserved)
       ========================================================================= */
    const ERP_ROUTE_MAP = {
      mod1: '/modules/admin-business',
      mod2: '/modules/supplier-purchase',
      mod3: '/modules/grn-liquid-stock',
      mod4: '/modules/freezer-freezing',
      mod5: '/modules/frozen-warehouse',
      mod6: '/modules/cart-field-sales',
      mod7: '/modules/counter-pos',
      mod8: '/modules/franchise-partners',
      mod9: '/modules/accounts',
      mod10: '/modules/expense-cost',
      mod11: '/modules/hr-employees',
      mod12: '/modules/recruitment-leads',
      mod13: '/modules/salary-incentives',
      mod14: '/modules/sales-targets-kpi',
      mod15: '/modules/reports-bi',
      mod16: '/modules/audit-security'
    };

    const ERP_ROUTE_TO_MODULE = Object.fromEntries(
      Object.entries(ERP_ROUTE_MAP).map(([k, v]) => [v, k])
    );

    const __switchModuleOriginal = switchModule;
    switchModule = function (modKey, options = {}) {
      __switchModuleOriginal(modKey);
      if (options.skipHistory) return;
      const path = ERP_ROUTE_MAP[modKey];
      if (path && window.location.pathname !== path) {
        window.history.pushState({ module: modKey }, '', path);
      }
    };

    window.addEventListener('popstate', (event) => {
      const mod = (event.state && event.state.module)
        || ERP_ROUTE_TO_MODULE[window.location.pathname]
        || (window.ERP_INITIAL_MODULE || 'mod1');
      switchModule(mod, { skipHistory: true });
    });

    window.onload = function () {
      const shell = document.querySelector('.app-shell');
      if (shell && localStorage.getItem('erp.sidebarCollapsed') === '1' && !window.matchMedia('(max-width: 1024px)').matches) {
        shell.classList.add('sidebar-collapsed');
      }
      const bootModule = window.ERP_INITIAL_MODULE || 'mod1';
      if (bootModule && bootModule !== 'mod1') {
        switchModule(bootModule, { skipHistory: true });
      } else {
        refreshAll();
        void refreshDashboardFinancials();
        void refreshDashboardOperatingCounts();
      }
      if (window.lucide) lucide.createIcons();
    };

    window.toggleSidebarCollapse = toggleSidebarCollapse;
    window.toggleUserMenu = toggleUserMenu;
    window.closeUserMenu = closeUserMenu;
