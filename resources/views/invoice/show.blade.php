<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $inv['status'] === 'paid' ? 'Receipt' : 'Invoice' }} {{ $inv['number'] }} | HEXAGON</title>
<style>
  * { box-sizing: border-box; margin: 0; }
  body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; background: #f2f3f5; color: #0a0b0d; padding: 24px 12px; }
  .doc { max-width: 720px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 8px 30px rgba(10,11,13,.08); }
  .band { background: #0a0b0d; color: #fff; padding: 28px 32px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
  .brand { font-size: 20px; font-weight: 800; letter-spacing: .14em; }
  .tag { color: #9aa0a8; font-size: 12px; margin-top: 4px; }
  .kind { text-align: right; }
  .kind .lbl { font-size: 11px; letter-spacing: .14em; text-transform: uppercase; color: #9aa0a8; }
  .kind .no { font-size: 18px; font-weight: 700; }
  .body { padding: 28px 32px 32px; }
  .hero { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; }
  .amount { font-size: 34px; font-weight: 800; letter-spacing: -.01em; }
  .lbl { font-size: 11px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #5f646d; }
  .status { display: inline-block; padding: 6px 14px; border-radius: 999px; font-size: 12px; font-weight: 700; letter-spacing: .08em; }
  .status.paid { background: #d9f7e6; color: #0a6e39; }
  .status.overdue { background: #fde3e1; color: #a8231b; }
  .status.due { background: #fdf0d8; color: #8f5400; }
  .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px 24px; margin: 22px 0; padding: 18px 0; border-top: 1px solid #e8eaed; border-bottom: 1px solid #e8eaed; }
  .meta dt { font-size: 11px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #5f646d; }
  .meta dd { font-size: 14px; font-weight: 600; margin-top: 3px; }
  .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; font-size: 14px; line-height: 1.6; }
  .parties strong { display: block; margin-bottom: 2px; }
  table.items { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
  table.items th { text-align: left; font-size: 11px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #5f646d; padding: 0 0 10px; border-bottom: 1px solid #0a0b0d; }
  table.items th.r, table.items td.r { text-align: right; }
  table.items td { padding: 12px 0; border-bottom: 1px solid #e8eaed; font-size: 15px; }
  .totals { margin-top: 14px; margin-left: auto; width: 100%; max-width: 340px; }
  .totals div { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; }
  .totals .disc { color: #0a7a3e; }
  .totals .grand { border-top: 1px solid #0a0b0d; margin-top: 8px; padding-top: 14px; font-size: 20px; font-weight: 800; }
  .pay { margin-top: 24px; padding: 18px; background: #f2f3f5; border-radius: 14px; font-size: 14px; line-height: 1.7; }
  .pay b { display: inline-block; min-width: 110px; }
  .pay-note { margin-top: 10px; font-size: 13px; color: #5f646d; }
  .terms { margin-top: 26px; }
  .terms ol { margin: 8px 0 0; padding-left: 20px; color: #5f646d; font-size: 13px; line-height: 1.7; }
  .foot { margin-top: 30px; padding-top: 18px; border-top: 1px solid #e8eaed; display: flex; flex-wrap: wrap; gap: 6px 20px; font-size: 12.5px; color: #5f646d; }
  .foot a { color: inherit; }
  @media (max-width: 560px) { .parties { grid-template-columns: 1fr; } .body, .band { padding-left: 20px; padding-right: 20px; } }
</style>
</head>
<body>
@php
  $paid = $inv['status'] === 'paid';
  $status = $paid ? 'paid' : ($inv['overdue'] ? 'overdue' : 'due');
  $statusLabel = $paid ? 'PAID' : ($inv['overdue'] ? 'OVERDUE' : 'DUE ' . strtoupper(\Carbon\Carbon::parse($inv['due_date'])->format('j M Y')));
  $biz = $business;
  $method = $paid && $inv['method'] ? ($methods[$inv['method']] ?? $inv['method']) : '';
  $money = fn ($n) => 'Rs ' . number_format((int) $n);
@endphp
<article class="doc">
  <header class="band">
    <div>
      <div class="brand">{{ $biz['name'] }}</div>
      <div class="tag">{{ $biz['address'] }}{{ $biz['phone'] ? ' · ' . $biz['phone'] : '' }}</div>
    </div>
    <div class="kind">
      <div class="lbl">{{ $paid ? 'Receipt' : 'Invoice' }}</div>
      <div class="no">{{ $inv['number'] }}</div>
    </div>
  </header>
  <div class="body">
    <div class="hero">
      <div>
        <div class="lbl">{{ $paid ? 'Amount paid' : 'Amount due' }}</div>
        <div class="amount">{{ $money($inv['total']) }}</div>
      </div>
      <span class="status {{ $status }}">{{ $statusLabel }}</span>
    </div>

    <dl class="meta">
      <div><dt>Issued</dt><dd>{{ \Carbon\Carbon::parse($inv['issue_date'])->format('j M Y') }}</dd></div>
      <div><dt>{{ $paid ? 'Paid' : 'Due' }}</dt><dd>{{ \Carbon\Carbon::parse($paid ? $inv['paid_at'] : $inv['due_date'])->format('j M Y') }}</dd></div>
      @if ($inv['period_start'])
      <div><dt>Service period</dt><dd>{{ \Carbon\Carbon::parse($inv['period_start'])->format('j M') }} to {{ \Carbon\Carbon::parse($inv['period_end'])->format('j M Y') }}</dd></div>
      <div><dt>Schedule</dt><dd>Monday to Saturday</dd></div>
      @endif
      @if ($paid && $method)<div><dt>Paid by</dt><dd>{{ $method }}</dd></div>@endif
      @if ($paid && $inv['pay_ref'])<div><dt>Reference</dt><dd>{{ $inv['pay_ref'] }}</dd></div>@endif
    </dl>

    <div class="parties">
      <div><p class="lbl">Billed to</p><p style="margin-top:6px"><strong>{{ $inv['customer']['name'] }}</strong><br>{{ $inv['customer']['phone'] }}@if($inv['customer']['email'])<br>{{ $inv['customer']['email'] }}@endif @if($inv['customer']['address'])<br>{{ $inv['customer']['address'] }}@endif</p></div>
      <div><p class="lbl">From</p><p style="margin-top:6px"><strong>{{ $biz['name'] }}</strong><br>{{ $biz['address'] }}@if($biz['email'])<br>{{ $biz['email'] }}@endif</p></div>
    </div>

    <table class="items">
      <thead><tr><th style="width:36px">#</th><th>Description</th><th class="r">Amount</th></tr></thead>
      <tbody>
        @foreach ($inv['items'] as $i => $it)
        <tr><td style="color:#5f646d;font-size:13px">{{ $i < 9 ? '0' : '' }}{{ $i + 1 }}</td><td>{{ $it['label'] }}</td><td class="r">{{ $money($it['amount']) }}</td></tr>
        @endforeach
      </tbody>
    </table>

    <div class="totals">
      @if ($inv['discount'] > 0)
      <div><span>Subtotal</span><span class="r">{{ $money($inv['subtotal'] ?: $inv['total'] + $inv['discount']) }}</span></div>
      <div class="disc"><span>{{ $inv['discount_note'] ?: 'Discount' }}</span><span class="r">&minus;{{ $money($inv['discount']) }}</span></div>
      @endif
      <div class="grand"><span>{{ $paid ? 'Total paid' : 'Total due' }}</span><span class="r">{{ $money($inv['total']) }}</span></div>
    </div>

    @if (!$paid)
    <div class="pay">
      <p class="lbl" style="margin-bottom:8px">Payment details</p>
      @if ($biz['pay_bank'])<div><b>Bank transfer</b>{!! nl2br(e($biz['pay_bank'])) !!}</div>@endif
      @if ($biz['pay_jazzcash'])<div><b>JazzCash</b>{{ $biz['pay_jazzcash'] }}</div>@endif
      @if ($biz['pay_easypaisa'])<div><b>Easypaisa</b>{{ $biz['pay_easypaisa'] }}</div>@endif
      <div><b>Cash</b>Welcome too</div>
      <p class="pay-note">Once paid, share a screenshot of the payment on WhatsApp at {{ $biz['phone'] }}.</p>
    </div>
    @endif

    @if (!empty($biz['terms']))
    <section class="terms"><p class="lbl">Terms and conditions</p><ol>@foreach ($biz['terms'] as $t)<li>{{ $t }}</li>@endforeach</ol></section>
    @endif

    <footer class="foot">
      <span>{{ $biz['name'] }}</span>
      @if ($biz['phone'])<a href="tel:{{ preg_replace('/\D/', '', $biz['whatsapp'] ?: $biz['phone']) }}">{{ $biz['phone'] }}</a>@endif
      @if ($biz['email'])<a href="mailto:{{ $biz['email'] }}">{{ $biz['email'] }}</a>@endif
      @if ($biz['website'])<a href="{{ $biz['website'] }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', rtrim($biz['website'], '/')) }}</a>@endif
    </footer>
  </div>
</article>
</body>
</html>
