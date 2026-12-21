<x-app-layout title="Kelompok Tani">
    <x-page-header judul="Kelompok Tani"
                   deskripsi="Data kelompok tani binaan Gapoktan Swagotra Arthagiri.">
        <x-slot:aksi>
            @can('kelola')
                <a href="{{ route('kelompok.create') }}" class="btn-primary">
                    <x-icon name="plus" class="h-4 w-4" />
                    Buat Kelompok Tani
                </a>
            @endcan
        </x-slot:aksi>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat-card label="Total Pinjaman Berjalan" :nilai="rupiah($totalPinjaman)" ikon="bank" />
        <x-stat-card label="Kelompok Aktif" :nilai="$jumlahAktif" ikon="kelompok" warna="biru" />
        <x-stat-card label="Alumni / Nonaktif" :nilai="$jumlahNonaktif" ikon="riwayat" warna="kuning" />
    </div>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
            <h2 class="text-lg font-semibold text-slate-900">Data Kelompok Tani</h2>

            <form method="GET" class="flex flex-wrap items-center gap-3">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                        <x-icon name="cari" class="h-4 w-4" />
                    </span>
                    <input type="search" name="cari" value="{{ request('cari') }}"
                           placeholder="Cari kelompok atau ketua"
                           class="input-field w-64 py-2 pl-9 text-sm">
                </div>

                <select name="status" onchange="this.form.submit()" class="input-field w-48 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="aktif" @selected(($status ?? request('status')) === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected(($status ?? request('status')) === 'nonaktif')>Alumni / Nonaktif</option>
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head">
                    <tr>
                        <th class="px-6 py-3.5 text-left">ID</th>
                        <th class="px-6 py-3.5 text-left">Kelompok Tani</th>
                        <th class="px-6 py-3.5 text-left">Ketua</th>
                        <th class="px-6 py-3.5 text-right">Total Pinjaman</th>
                        <th class="px-6 py-3.5 text-left">Status Kelompok</th>
                        @can('kelola')
                            <th class="px-6 py-3.5 text-right">Aksi</th>
                        @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($daftarKelompok as $kelompok)
                        <tr @class(['cursor-pointer hover:bg-slate-50/60', 'bg-slate-50/50 text-slate-500' => ! $kelompok->aktif])
                            onclick="window.location='{{ route('kelompok.show', $kelompok) }}'">
                            <td class="px-6 py-4 font-medium text-brand-700">{{ $kelompok->kode }}</td>
                            <td class="px-6 py-4">
                                <p class="font-semibold text-slate-900">{{ $kelompok->nama_kelompok }}</p>
                                <p class="text-xs text-slate-500">{{ $kelompok->alamat }}</p>
                            </td>
                            <td class="px-6 py-4 text-slate-600">{{ $kelompok->nama_ketua }}</td>
                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <span class="font-semibold text-slate-900">{{ rupiah($kelompok->total_pinjaman) }}</span>
                                @if ($kelompok->pinjaman->isNotEmpty())
                                    <div class="mt-1">
                                        <x-status-badge :status="$kelompok->status_pinjaman" />
                                    </div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-6 py-4">
                                @if ($kelompok->aktif)
                                    <span class="badge bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-600/20">Aktif</span>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-500/20">Alumni / Nonaktif</span>
                                @endif
                            </td>
                            @can('kelola')
                                <td class="whitespace-nowrap px-6 py-4 text-right" onclick="event.stopPropagation()">
                                    @if ($kelompok->aktif)
                                        <form method="POST" action="{{ route('kelompok.status', $kelompok) }}" class="inline"
                                              onsubmit="return konfirmasiAksi(this, 'Nonaktifkan kelompok ini?', @js('Kelompok ' . $kelompok->nama_kelompok . ' akan diberi status Alumni / Nonaktif dan tidak dapat mengajukan pinjaman baru. Riwayat pinjaman serta laporan tetap tersimpan.'), 'Ya, nonaktifkan')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-ghost btn-sm text-danger-600 hover:border-danger-200 hover:bg-danger-50">
                                                Nonaktifkan
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('kelompok.status', $kelompok) }}" class="inline"
                                              onsubmit="return konfirmasiAksi(this, 'Aktifkan kembali kelompok ini?', @js('Kelompok ' . $kelompok->nama_kelompok . ' akan diaktifkan kembali dan dapat mengajukan pinjaman baru.'), 'Ya, aktifkan')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-ghost btn-sm text-brand-700 hover:border-brand-200 hover:bg-brand-50">
                                                Aktifkan
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <x-empty-state :kolom="auth()->user()?->bisaKelola() ? '6' : '5'" pesan="Belum ada kelompok tani untuk filter ini.">
                            <x-slot:aksi>
                                @can('kelola')
                                    <a href="{{ route('kelompok.create') }}" class="btn-primary">Buat Kelompok Tani</a>
                                @endcan
                            </x-slot:aksi>
                        </x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-tabel-kaki :paginator="$daftarKelompok" />
    </div>
</x-app-layout>
