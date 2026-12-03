<aside id="sidebar" class="sidebar" aria-label="Main navigation">
  <div class="sidebar-brand">
    <div class="brand-lockup">
      <div class="brand-icon" title="ICY POPPS ERP">
        <i data-lucide="snowflake" style="width: 18px; height: 18px;"></i>
      </div>
      <div class="brand-text">
        <div class="brand-title">ICY POPPS ERP</div>
        <div class="brand-sub">Enterprise 16-Module Suite</div>
      </div>
    </div>
  </div>

  <div class="unit-rule-box" title="Packaging conversion">
    <div class="unit-rule-title">
      <i data-lucide="package" style="width: 11px; height: 11px;"></i>
      <span class="unit-rule-label">Packaging Conversion</span>
    </div>
    <div class="unit-rule-rows">
      <div class="unit-rule-row"><span>1 Packet</span><span>36 pcs</span></div>
      <div class="unit-rule-row"><span>1 Box</span><span>12 Pkts</span></div>
      <div class="unit-rule-row"><span>1 Box Total</span><span>432 pcs</span></div>
    </div>
  </div>

  <nav class="nav-list">
    <div class="nav-section-label">Supply Chain &amp; Cold Ops (1–5)</div>
    <button type="button" class="nav-item active" id="nav-mod1" data-module="mod1" data-tooltip="Admin &amp; Business" onclick="switchModule('mod1')">
      <span class="nav-item-left">
        <span class="nav-mod-num">1</span>
        <i data-lucide="building-2" class="nav-icon"></i>
        <span class="nav-label">Admin &amp; Business</span>
      </span>
      <span class="nav-badge ok">HQ</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod2" data-module="mod2" data-tooltip="Supplier &amp; Purchase" onclick="switchModule('mod2')">
      <span class="nav-item-left">
        <span class="nav-mod-num">2</span>
        <i data-lucide="truck" class="nav-icon"></i>
        <span class="nav-label">Supplier &amp; Purchase</span>
      </span>
      <span class="nav-badge" id="sb-pos">0</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod3" data-module="mod3" data-tooltip="GRN &amp; Liquid Stock" onclick="switchModule('mod3')">
      <span class="nav-item-left">
        <span class="nav-mod-num">3</span>
        <i data-lucide="clipboard-check" class="nav-icon"></i>
        <span class="nav-label">GRN &amp; Liquid Stock</span>
      </span>
      <span class="nav-badge danger" id="sb-low">0 Low</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod4" data-module="mod4" data-tooltip="Freezer &amp; Freezing" onclick="switchModule('mod4')">
      <span class="nav-item-left">
        <span class="nav-mod-num">4</span>
        <i data-lucide="thermometer-snowflake" class="nav-icon"></i>
        <span class="nav-label">Freezer &amp; Freezing</span>
      </span>
      <span class="nav-badge" id="sb-frz">0 Run</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod5" data-module="mod5" data-tooltip="Frozen Warehouse" onclick="switchModule('mod5')">
      <span class="nav-item-left">
        <span class="nav-mod-num">5</span>
        <i data-lucide="warehouse" class="nav-icon"></i>
        <span class="nav-label">Frozen Warehouse</span>
      </span>
      <span class="nav-badge" id="sb-frozen">0 Box</span>
    </button>

    <div class="nav-section-label">Sales, Partners &amp; Finance (6–10)</div>
    <button type="button" class="nav-item" id="nav-mod6" data-module="mod6" data-tooltip="Cart &amp; Field Sales" onclick="switchModule('mod6')">
      <span class="nav-item-left">
        <span class="nav-mod-num">6</span>
        <i data-lucide="bike" class="nav-icon"></i>
        <span class="nav-label">Cart &amp; Field Sales</span>
      </span>
      <span class="nav-badge ok" id="sb-carts">0 VIDs</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod7" data-module="mod7" data-tooltip="Counter Direct POS" onclick="switchModule('mod7')">
      <span class="nav-item-left">
        <span class="nav-mod-num">7</span>
        <i data-lucide="store" class="nav-icon"></i>
        <span class="nav-label">Counter Direct POS</span>
      </span>
      <span class="nav-badge">POS</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod8" data-module="mod8" data-tooltip="Franchise &amp; Partners" onclick="switchModule('mod8')">
      <span class="nav-item-left">
        <span class="nav-mod-num">8</span>
        <i data-lucide="handshake" class="nav-icon"></i>
        <span class="nav-label">Franchise &amp; Partners</span>
      </span>
      <span class="nav-badge ok" id="sb-fran">0 Active</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod9" data-module="mod9" data-tooltip="Accounts (Double-Entry)" onclick="switchModule('mod9')">
      <span class="nav-item-left">
        <span class="nav-mod-num">9</span>
        <i data-lucide="book-open" class="nav-icon"></i>
        <span class="nav-label">Accounts (Double-Entry)</span>
      </span>
      <span class="nav-badge ok">Dr=Cr</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod10" data-module="mod10" data-tooltip="Expense &amp; Cost Mgmt" onclick="switchModule('mod10')">
      <span class="nav-item-left">
        <span class="nav-mod-num">10</span>
        <i data-lucide="wallet" class="nav-icon"></i>
        <span class="nav-label">Expense &amp; Cost Mgmt</span>
      </span>
      <span class="nav-badge">11 Cats</span>
    </button>

    <div class="nav-section-label">Workforce, Targets &amp; BI (11–16)</div>
    <button type="button" class="nav-item" id="nav-mod11" data-module="mod11" data-tooltip="HR &amp; Employees" onclick="switchModule('mod11')">
      <span class="nav-item-left">
        <span class="nav-mod-num">11</span>
        <i data-lucide="users" class="nav-icon"></i>
        <span class="nav-label">HR &amp; Employees</span>
      </span>
      <span class="nav-badge" id="sb-hr">0 Staff</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod12" data-module="mod12" data-tooltip="Recruitment &amp; Leads" onclick="switchModule('mod12')">
      <span class="nav-item-left">
        <span class="nav-mod-num">12</span>
        <i data-lucide="user-plus" class="nav-icon"></i>
        <span class="nav-label">Recruitment &amp; Leads</span>
      </span>
      <span class="nav-badge" id="sb-rec">0 Leads</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod13" data-module="mod13" data-tooltip="Salary &amp; Incentives" onclick="switchModule('mod13')">
      <span class="nav-item-left">
        <span class="nav-mod-num">13</span>
        <i data-lucide="banknote" class="nav-icon"></i>
        <span class="nav-label">Salary &amp; Incentives</span>
      </span>
      <span class="nav-badge ok">Payroll</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod14" data-module="mod14" data-tooltip="Sales Targets &amp; KPI" onclick="switchModule('mod14')">
      <span class="nav-item-left">
        <span class="nav-mod-num">14</span>
        <i data-lucide="target" class="nav-icon"></i>
        <span class="nav-label">Sales Targets &amp; KPI</span>
      </span>
      <span class="nav-badge">Rank</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod15" data-module="mod15" data-tooltip="Reports &amp; BI Suite" onclick="switchModule('mod15')">
      <span class="nav-item-left">
        <span class="nav-mod-num">15</span>
        <i data-lucide="bar-chart-3" class="nav-icon"></i>
        <span class="nav-label">Reports &amp; BI Suite</span>
      </span>
      <span class="nav-badge">17 Rpts</span>
    </button>
    <button type="button" class="nav-item" id="nav-mod16" data-module="mod16" data-tooltip="Audit, Security &amp; Approvals" onclick="switchModule('mod16')">
      <span class="nav-item-left">
        <span class="nav-mod-num">16</span>
        <i data-lucide="shield-check" class="nav-icon"></i>
        <span class="nav-label">Audit, Security &amp; Approvals</span>
      </span>
      <span class="nav-badge warn" id="sb-approvals">0</span>
    </button>
  </nav>
</aside>
