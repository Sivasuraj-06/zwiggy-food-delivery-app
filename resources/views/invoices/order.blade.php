<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $order->reference }}</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 640px; margin: 2rem auto; color: #222; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: .4rem .5rem; border-bottom: 1px solid #ddd; text-align: left; }
        td.num, th.num { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #222; }
    </style>
</head>
<body>
    <h1>Zwiggy Invoice</h1>
    <p>
        <strong>Order:</strong> {{ $order->reference }}<br>
        <strong>Date:</strong> {{ optional($order->placed_at ?? $order->created_at)->format('d M Y, H:i') }}<br>
        <strong>Restaurant:</strong> {{ $order->restaurant->name }}<br>
        <strong>Customer:</strong> {{ $order->user->name }}<br>
        <strong>Deliver to:</strong> {{ $order->delivery_line1 }}, {{ $order->delivery_city }} {{ $order->delivery_pincode }}<br>
        <strong>Payment:</strong> {{ strtoupper($order->payment_method->value) }} ({{ $order->payment_status->value }})
    </p>
    <table>
        <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->name }}</td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="num">{{ number_format($item->unit_price_paise / 100, 2) }}</td>
                <td class="num">{{ number_format($item->line_total_paise / 100, 2) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="3">Subtotal</td><td class="num">{{ number_format($order->subtotal_paise / 100, 2) }}</td></tr>
        @if ($order->discount_paise > 0)
            <tr><td colspan="3">Discount @if($order->coupon_code)({{ $order->coupon_code }})@endif</td><td class="num">-{{ number_format($order->discount_paise / 100, 2) }}</td></tr>
        @endif
        <tr><td colspan="3">GST</td><td class="num">{{ number_format($order->tax_paise / 100, 2) }}</td></tr>
        <tr><td colspan="3">Delivery fee</td><td class="num">{{ number_format($order->delivery_fee_paise / 100, 2) }}</td></tr>
        <tr class="total"><td colspan="3">Total (INR)</td><td class="num">{{ number_format($order->total_paise / 100, 2) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
