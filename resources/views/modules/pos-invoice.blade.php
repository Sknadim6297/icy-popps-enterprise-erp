<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Invoice {{ $sale['invoice_number'] }} · {{ $businessName }}</title>
  <style>
    body{margin:0;padding:24px;background:#eef2f5;color:#17212b;font:14px/1.45 "Segoe UI",sans-serif}
    .invoice{max-width:760px;margin:0 auto;padding:32px;background:#fff;border:1px solid #d9e0e6;border-radius:8px}
    .brand{display:flex;justify-content:space-between;gap:20px;padding-bottom:18px;border-bottom:2px solid #15966a}
    .brand h1{margin:0;font-size:22px}.brand p{margin:4px 0;color:#627181}.label{color:#657584;font-size:11px;text-transform:uppercase}
    .meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:20px 0}
    .meta strong{display:block;margin-top:3px;overflow-wrap:anywhere}
    table{width:100%;border-collapse:collapse}th,td{padding:10px 8px;border-bottom:1px solid #e6ebef;text-align:left}th:last-child,td:last-child{text-align:right}
    .muted{display:block;color:#687785;font-size:11px}.totals{width:min(100%,360px);margin:18px 0 0 auto}.totals div{display:flex;justify-content:space-between;gap:16px;padding:5px 0}.grand{border-top:2px solid #17212b;margin-top:6px;padding-top:10px!important;font-size:18px;font-weight:750}
    .footer{margin-top:24px;padding-top:14px;border-top:1px dashed #b6c1ca;color:#657584;text-align:center;font-size:12px}
    .toolbar{max-width:760px;margin:0 auto 12px;display:flex;justify-content:flex-end}.toolbar button{border:0;border-radius:5px;padding:10px 14px;background:#087f5b;color:#fff;font-weight:700;cursor:pointer}
    @media(max-width:560px){body{padding:10px}.invoice{padding:18px}.meta{grid-template-columns:1fr 1fr}.brand h1{font-size:18px}th,td{padding:7px 4px;font-size:12px}}
    @media print{body{padding:0;background:#fff}.toolbar{display:none}.invoice{max-width:none;border:0;border-radius:0;padding:0}}
  </style>
</head>
<body>
  @php($refundTotal = collect($sale['returns'] ?? [])->sum('refund_amount'))
  <div class="toolbar"><button type="button" onclick="window.print()">Print invoice</button></div>
  <main class="invoice">
    <header class="brand"><div><h1>{{ $businessName }}</h1><p>Counter sales invoice</p></div><div style="text-align:right"><span class="label">Invoice reference</span><strong style="display:block">{{ $sale['invoice_number'] }}</strong></div></header>
    <section class="meta">
      <div><span class="label">Issued</span><strong>{{ $sale['sold_at'] }}</strong></div>
      <div><span class="label">Counter</span><strong>{{ $sale['counter'] }} · {{ $sale['counter_code'] }}</strong></div>
      <div><span class="label">Operator</span><strong>{{ $sale['operator_name'] }}</strong></div>
      <div><span class="label">Payment</span><strong>{{ $sale['payment_method'] }}@if($sale['payment_reference']) · {{ $sale['payment_reference'] }}@endif</strong></div>
    </section>
    <table><thead><tr><th>Product</th><th>Quantity</th><th>Unit price</th><th>Net</th></tr></thead><tbody>
      @foreach($sale['items'] as $item)
        <tr><td>{{ $item['product_name'] }}<span class="muted">{{ $item['flavor_name'] }} · {{ $item['size_name'] }}</span></td><td>{{ $item['quantity_units'] }} {{ strtolower($item['unit_code']) }}<span class="muted">{{ $item['quantity_pcs'] }} pcs</span></td><td>₹{{ number_format($item['unit_price'], 2) }}</td><td>₹{{ number_format($item['net_amount'], 2) }}</td></tr>
      @endforeach
    </tbody></table>
    <section class="totals">
      <div><span>Subtotal</span><strong>₹{{ number_format($sale['subtotal'], 2) }}</strong></div>
      <div><span>Discount ({{ number_format($sale['discount_percent'], 2) }}%)</span><strong>−₹{{ number_format($sale['discount_amount'], 2) }}</strong></div>
      <div><span>Original invoice total</span><strong>₹{{ number_format($sale['total_amount'], 2) }}</strong></div>
      <div><span>Refund amount</span><strong>−₹{{ number_format($refundTotal, 2) }}</strong></div>
      <div class="grand"><span>Net amount</span><strong>₹{{ number_format(max(0, $sale['total_amount'] - $refundTotal), 2) }}</strong></div>
      @if($sale['payment_method'] === 'CASH')
        <div><span>Cash received</span><strong>₹{{ number_format($sale['cash_received'] ?? 0, 2) }}</strong></div>
        <div><span>Change</span><strong>₹{{ number_format($sale['change_given'], 2) }}</strong></div>
      @endif
    </section>
    @if(count($sale['returns'] ?? []))
      <section class="footer"><strong>Returns and refunds</strong><br>
        @foreach($sale['returns'] as $return)
          {{ $return['return_number'] }} · {{ $return['refund_method'] }} · ₹{{ number_format($return['refund_amount'], 2) }} · {{ $return['reason'] }}<br>
        @endforeach
      </section>
    @endif
    <footer class="footer">Thank you. This invoice records the collection entered at the counter; it does not represent gateway verification.</footer>
  </main>
</body>
</html>