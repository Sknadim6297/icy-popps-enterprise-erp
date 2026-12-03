@php
  $authUser = auth()->user();
  $authName = $authUser?->name ?? 'User';
  $authEmail = $authUser?->email ?? '';
  $authRole = $authUser?->roles->first()?->name ?? 'Authenticated';
  $initials = collect(preg_split('/\s+/', trim($authName)))
      ->filter()
      ->take(2)
      ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))
      ->implode('') ?: 'U';
@endphp
<header class="topbar">
  <div class="topbar-left">
    <button type="button" class="topbar-icon-btn" id="sidebar-toggle-btn" onclick="toggleSidebarCollapse()" title="Collapse / expand sidebar" aria-label="Toggle sidebar">
      <i data-lucide="panel-left" style="width: 17px; height: 17px;"></i>
    </button>
    <button type="button" class="topbar-icon-btn mobile-menu-btn" onclick="toggleSidebar(true)" title="Open menu" aria-label="Open menu">
      <i data-lucide="menu" style="width: 17px; height: 17px;"></i>
    </button>

    <div class="page-title-wrap">
      <span class="topbar-mod-badge" id="topbar-mod-num" aria-hidden="true">01</span>
      <div class="page-title-text">
        <h1 class="page-title" id="topbar-title">Admin &amp; Business</h1>
        <p class="page-group" id="topbar-group">Supply Chain &amp; Cold Ops</p>
      </div>
    </div>
  </div>

  <div class="topbar-controls">
    <div class="top-chip" title="Available liquid stock (pcs)">
      <i data-lucide="droplets" style="width: 13px; height: 13px; color: var(--sky-600);"></i>
      <span>Liquid</span>
      <strong id="top-liq-pcs">0 pcs</strong>
    </div>
    <div class="top-chip" title="Ready frozen warehouse stock (pcs) — excludes cart inventory">
      <i data-lucide="snowflake" style="width: 13px; height: 13px; color: #4f46e5;"></i>
      <span>Frozen</span>
      <strong id="top-frz-pcs">0 pcs</strong>
    </div>
    <div class="top-chip" title="Cash + bank + UPI liquidity">
      <i data-lucide="landmark" style="width: 13px; height: 13px; color: var(--emerald-600);"></i>
      <span>Liquidity</span>
      <strong id="top-cash-bank">₹0.00</strong>
    </div>

    <select id="active-role-select" class="role-select" disabled title="Logged-in session role. Authorization is enforced by the server — this control cannot grant permissions.">
      <option value="{{ $authRole }}" selected>Role: {{ $authRole }}</option>
    </select>

    <button type="button" class="topbar-icon-btn" id="mask-btn" onclick="toggleFinancialMask()" title="Toggle Sensitive Financial Masking">
      <i data-lucide="eye" style="width: 15px; height: 15px;"></i>
    </button>
    <button type="button" class="topbar-icon-btn" onclick="resetDemoData()" title="Refresh client cache from database modules">
      <i data-lucide="rotate-ccw" style="width: 15px; height: 15px;"></i>
    </button>

    <div class="user-menu" id="user-menu">
      <button type="button" class="user-menu-trigger" onclick="toggleUserMenu(event)" aria-haspopup="true" aria-expanded="false" id="user-menu-btn" title="{{ $authName }}">
        <span class="user-avatar">{{ $initials }}</span>
        <span class="user-meta hide-md">
          <span class="user-name">{{ $authName }}</span>
          <span class="user-role">{{ $authRole }}</span>
        </span>
        <i data-lucide="chevron-down" class="user-chevron hide-md" style="width: 14px; height: 14px;"></i>
      </button>
      <div class="user-menu-dropdown" id="user-menu-dropdown" hidden>
        <div class="user-menu-head">
          <div class="user-menu-name">{{ $authName }}</div>
          <div class="user-menu-email">{{ $authEmail }}</div>
          <div class="user-menu-role-pill">{{ $authRole }}</div>
        </div>
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="user-menu-logout">
            <i data-lucide="log-out" style="width: 14px; height: 14px;"></i>
            Sign out
          </button>
        </form>
      </div>
    </div>
  </div>
</header>
