@props(['status'])

@php
    $gaya = match ($status) {
        \App\Models\Pinjaman::STATUS_LUNAS => 'bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-600/20',
        \App\Models\Pinjaman::STATUS_MENUNGGAK => 'bg-warn-50 text-warn-700 ring-1 ring-inset ring-warn-600/20',
        \App\Models\Pinjaman::STATUS_BELUM_BAYAR => 'bg-danger-50 text-danger-700 ring-1 ring-inset ring-danger-600/20',
        default => 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-500/20',
    };
@endphp

<span class="badge {{ $gaya }}">{{ \App\Models\Pinjaman::LABEL_STATUS[$status] ?? $status }}</span>
