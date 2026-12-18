@php
    $payClass = [
        'paid' => 'ok', 'unpaid' => 'warn', 'failed' => 'danger', 'refunded' => 'muted',
    ][$order->payment_status] ?? 'muted';
@endphp
<span class="badge badge-{{ $payClass }}">{{ $order->paymentStatusLabel() }}</span>
