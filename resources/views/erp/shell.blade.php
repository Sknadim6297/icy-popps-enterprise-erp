@extends('layouts.app')

@section('title', ($pageTitle ?? 'Icy Popps ERP') . ' — Icy Popps ERP')

@section('body')
  @include('partials.toast')

  <div class="app-shell">
    @include('partials.sidebar')

    <div class="content-column">
      @include('partials.header')

      <main class="main-scroll">
        <div class="workspace-container">
          @include('modules.admin-business')
          @include('modules.supplier-purchase')
          @include('modules.grn-liquid-stock')
          @include('modules.freezer-freezing')
          @include('modules.frozen-warehouse')
          @include('modules.cart-field-sales')
          @include('modules.counter-pos')
          @include('modules.franchise-partners')
          @include('modules.accounts')
          @include('modules.expense-cost')
          @include('modules.hr-employees')
          @include('modules.recruitment-leads')
          @include('modules.salary-incentives')
          @include('modules.sales-targets-kpi')
          @include('modules.reports-bi')
          @include('modules.audit-security')
        </div>
      </main>
    </div>
  </div>

  @include('partials.modals')

  <script>
    window.ERP_INITIAL_MODULE = @json($activeModule ?? 'mod1');
  </script>
  <script src="{{ asset('assets/js/erp-prototype.js') }}"></script>
  <script src="{{ asset('assets/js/module2-procurement.js') }}"></script>
  <script src="{{ asset('assets/js/module3-inventory.js') }}"></script>
  <script src="{{ asset('assets/js/module4-freezer.js') }}"></script>
  <script src="{{ asset('assets/js/module5-frozen.js') }}"></script>
  <script src="{{ asset('assets/js/module6-cart.js') }}"></script>
  <script src="{{ asset('assets/js/module7-pos.js') }}"></script>
  <script src="{{ asset('assets/js/module8-franchise.js') }}"></script>
  <script src="{{ asset('assets/js/module9-accounting.js') }}"></script>
  <script src="{{ asset('assets/js/module10-expenses.js') }}"></script>
@endsection
