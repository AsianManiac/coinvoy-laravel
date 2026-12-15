@props(['payment'])
<span {{ $attributes->class(['cv-badge', 'cv-badge-'.$payment->status]) }}>{{ $payment->statusLabel() }}@if ($payment->late) · {{ __('late') }}@endif</span>
