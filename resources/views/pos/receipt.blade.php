<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Struk {{ $sale->invoice_no }}</title>
<style>
    @page { size: {{ $width }}mm auto; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Courier New", monospace; font-size: {{ $width == '58' ? '10px' : '12px' }}; color: #000; }
    .r { width: {{ $width == '58' ? '48mm' : '72mm' }}; margin: 0 auto; padding: 3mm 0; }
    .c { text-align: center; } .b { font-weight: bold; } .line { border-top: 1px dashed #000; margin: 4px 0; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 0; } .n { text-align: right; white-space: nowrap; }
    .logo { max-width: 60%; max-height: 50px; } .big { font-size: 1.3em; } .copy { border: 1px solid #000; padding: 2px; margin: 3px 0; }
    @media screen { body { background: #eee; } .r { background: #fff; padding: 4mm; margin-top: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
</style></head>
<body>
<div class="r">
    <div class="c">
        @if(setting('receipt_show_logo') == '1')<img src="{{ brand_logo_url() }}" class="logo" alt=""><br>@endif
        <div class="b big">{{ setting('store_name') }}</div>
        <div>{{ setting('store_address') }}</div>
        <div>{{ setting('store_phone') }}</div>
        @if(setting('store_npwp'))<div>NPWP {{ setting('store_npwp') }}</div>@endif
    </div>
    @if($copy)<div class="c copy b">*** CETAK ULANG ***</div>@endif
    @if($sale->status === 'voided')<div class="c copy b">*** DIBATALKAN (VOID) ***</div>@endif
    <div class="line"></div>
    <table>
        <tr><td>No</td><td class="n">{{ $sale->invoice_no }}</td></tr>
        <tr><td>Tgl</td><td class="n">{{ $sale->created_at->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Kasir</td><td class="n">{{ $sale->user->name }}</td></tr>
        @if($sale->customer)<tr><td>Pelanggan</td><td class="n">{{ $sale->customer->name }}</td></tr>@endif
    </table>
    <div class="line"></div>
    <table>
    @foreach($sale->items as $it)
        <tr><td colspan="2">{{ $it->product_name }}</td></tr>
        <tr><td>&nbsp;{{ qty($it->qty) }} x {{ rupiah($it->unit_price, false) }}</td><td class="n">{{ rupiah($it->qty * $it->unit_price, false) }}</td></tr>
        @if($it->promo_discount > 0)<tr><td>&nbsp;Promo</td><td class="n">-{{ rupiah($it->promo_discount, false) }}</td></tr>@endif
        @if($it->discount_amount > 0)<tr><td>&nbsp;Diskon</td><td class="n">-{{ rupiah($it->discount_amount, false) }}</td></tr>@endif
    @endforeach
    </table>
    <div class="line"></div>
    <table>
        <tr><td>Subtotal</td><td class="n">{{ rupiah($sale->subtotal, false) }}</td></tr>
        @php($disc = $sale->item_discount + $sale->promo_discount)
        @if($disc > 0)<tr><td>Hemat promo/diskon</td><td class="n">-{{ rupiah($disc, false) }}</td></tr>@endif
        @if($sale->transaction_discount > 0)<tr><td>Diskon transaksi</td><td class="n">-{{ rupiah($sale->transaction_discount, false) }}</td></tr>@endif
        @if($sale->voucher_discount > 0)<tr><td>Voucher {{ $sale->voucher?->code }}</td><td class="n">-{{ rupiah($sale->voucher_discount, false) }}</td></tr>@endif
        @if($sale->points_discount > 0)<tr><td>Tukar {{ $sale->points_redeemed }} poin</td><td class="n">-{{ rupiah($sale->points_discount, false) }}</td></tr>@endif
        @if(setting('tax_enabled') == '1' && setting('tax_inclusive') != '1' && $sale->tax_amount > 0)<tr><td>{{ setting('tax_name') }} {{ (float) setting('tax_rate') }}%</td><td class="n">{{ rupiah($sale->tax_amount, false) }}</td></tr>@endif
        <tr class="b big"><td>TOTAL</td><td class="n">{{ rupiah($sale->total, false) }}</td></tr>
        @foreach($sale->payments as $p)<tr><td>{{ payment_method_label($p->method) }}{{ $p->reference ? ' ('.$p->reference.')' : '' }}</td><td class="n">{{ rupiah($p->amount, false) }}</td></tr>@endforeach
        <tr class="b"><td>Kembali</td><td class="n">{{ rupiah($sale->change_amount, false) }}</td></tr>
    </table>
    @if(setting('tax_enabled') == '1' && setting('tax_inclusive') == '1' && $sale->tax_amount > 0)
        <div class="line"></div><div>Harga termasuk {{ setting('tax_name') }} {{ (float) setting('tax_rate') }}%: {{ rupiah($sale->tax_amount, false) }}<br>DPP: {{ rupiah($sale->total - $sale->tax_amount, false) }}</div>
    @endif
    @if($sale->customer && $sale->customer->is_member)
        <div class="line"></div><div>Poin didapat: {{ $sale->points_earned }}@if($sale->points_redeemed) · ditukar: {{ $sale->points_redeemed }}@endif<br>Saldo poin: {{ $sale->customer->points }}</div>
    @endif
    @php($saved = $sale->item_discount + $sale->promo_discount + $sale->transaction_discount + $sale->voucher_discount)
    @if($saved > 0)<div class="c b" style="margin-top:4px">Anda hemat {{ rupiah($saved) }}</div>@endif
    <div class="line"></div>
    <div class="c">{!! nl2br(e(setting('receipt_footer'))) !!}</div>
    <div class="c" style="margin-top:6px">{{ count($sale->items) }} item · {{ qty($sale->items->sum('qty')) }} qty</div>
</div>
@if($autoprint)<script>window.onload = function () { setTimeout(function () { window.print(); }, 150); };</script>@endif
</body></html>
