@php
    $statusClass = [
        'pending' => 'warn', 'awaiting_payment' => 'warn',
        'paid' => 'ok', 'completed' => 'ok',
        'processing' => 'info', 'shipping' => 'info',
        'cancelled' => 'muted',
    ][$order->status] ?? 'muted';
@endphp
<span class="badge badge-{{ $statusClass }}">{{ $order->statusLabel() }}</span>
