@props(['order'])
@php($statusCls = ['pending' => 'warn', 'awaiting_payment' => 'warn', 'paid' => 'ok', 'processing' => 'info', 'shipping' => 'info', 'completed' => 'ok', 'cancelled' => 'muted'][$order->status] ?? 'muted')
@php($payCls = ['paid' => 'ok', 'unpaid' => 'warn', 'failed' => 'danger', 'refunded' => 'muted'][$order->payment_status] ?? 'muted')
<span class="badge badge-{{ $statusCls }}">{{ $order->statusLabel() }}</span>
<span class="badge badge-{{ $payCls }}">{{ $order->paymentStatusLabel() }}</span>
