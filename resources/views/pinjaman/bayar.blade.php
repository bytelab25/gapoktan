@php
    // Data alokasi untuk pratinjau di sisi klien — urutannya sama dengan FIFO di server.
    $antrian = $tagihan->map(fn ($pinjaman) => [
        'kode' => $pinjaman->kode,
        'bunga' => $pinjaman->bungaTerhutang($tanggal),
        'pokok' => $pinjaman->sisa_pokok,
    ])->values();
    $hariIni = $tanggal->isToday();
    $labelTanggal = tanggal_id($tanggal, 'd F Y');
@endphp

<x-app-layout title="Bayar Pinjaman">
    <x-page-header judul="Bayar Pinjaman"
                   :deskripsi="$kelompok->nama_kelompok . ' — ' . $kelompok->kode"
                   :kembali="route('pinjaman.kelompok', $kelompok)" />

    <div x-data="{
             tanggal: '{{ $tanggal->format('Y-m-d') }}',
             tanggalAcuan: '{{ $tanggal->format('Y-m-d') }}',
             memuat: false,
             tunda: null,
             jumlah: {{ (float) old('jumlah', request('jumlah', 0)) }},
             hanyaBunga: @js((bool) old('hanya_bunga', request('hanya_bunga', false))),
             /* Bunga dihitung server per tanggal. Begitu tanggal diganti, halaman
                dimuat ulang otomatis dengan ?tanggal= agar tabel dan ringkasan
                memakai bunga tanggal itu. Isian lain ikut dibawa. Ditunda sebentar
                karena mengetik tahun memicu beberapa perubahan berturut-turut. */
             gantiTanggal() {
                 clearTimeout(this.tunda);
                 if (! /^\d{4}-\d{2}-\d{2}$/.test(this.tanggal) || this.tanggal < '2000-01-01') return;
                 if (this.tanggal === this.tanggalAcuan) { this.memuat = false; return; }
                 this.memuat = true;
                 this.tunda = setTimeout(() => {
                     const param = new URLSearchParams({ tanggal: this.tanggal });
                     if (this.jumlah) param.set('jumlah', Math.round(this.jumlah));
                     if (this.hanyaBunga) param.set('hanya_bunga', 1);
                     window.location.assign(window.location.pathname + '?' + param.toString());
                 }, 700);
             },
             antrian: @js($antrian),
             totalBunga: {{ $totalBunga }},
             totalPelunasan: {{ $totalPelunasan }},
             rupiah(nilai) { return 'Rp ' + formatNominal(nilai) },
             /* Cermin logika server: bunga dulu, lalu pokok, pinjaman tertua lebih dulu.
                Setoran bunga saja tidak pernah memotong pokok. */
             get alokasi() {
                 let sisa = this.jumlah || 0;
                 return this.antrian.map((item) => {
                     const bunga = Math.min(sisa, item.bunga);
                     sisa -= bunga;
                     const pokok = ! this.hanyaBunga && bunga >= item.bunga ? Math.min(sisa, item.pokok) : 0;
                     sisa -= pokok;
                     return { kode: item.kode, bunga, pokok, total: bunga + pokok };
                 });
             },
             get terpakai() { return this.alokasi.reduce((jumlah, item) => jumlah + item.total, 0) },
             get kelebihan() { return Math.max(0, (this.jumlah || 0) - Math.ceil(this.terpakai)) },
             get bungaDibayar() { return this.alokasi.reduce((jumlah, item) => jumlah + item.bunga, 0) },
             get pokokDibayar() { return this.alokasi.reduce((jumlah, item) => jumlah + item.pokok, 0) },
             get sisaSetelahBayar() { return Math.max(0, this.totalPelunasan - this.terpakai) },
         }"
         class="space-y-6">

        {{-- Daftar tagihan dibuat selebar halaman supaya kolom bunga tidak terpotong. --}}
        <div class="relative">
            <div x-show="memuat" x-cloak
                 class="pointer-events-none absolute inset-x-0 top-24 z-10 flex justify-center">
                <span class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-pop ring-1 ring-slate-200">
                    <svg class="h-4 w-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    Menghitung ulang bunga…
                </span>
            </div>
            <div class="card overflow-hidden transition-opacity" x-bind:class="memuat && 'opacity-40'">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Tagihan Kelompok</h2>
                        <p class="mt-0.5 text-sm text-slate-500">
                            Bunga dihitung sampai <span class="font-semibold text-slate-900">{{ $labelTanggal }}</span>
                            @if (! $hariIni)
                                <span class="ml-1 badge bg-warn-100 text-warn-700">Bukan hari ini</span>
                            @endif
                        </p>
                    </div>
                    <span class="badge bg-slate-100 text-slate-600">Urut tertua &rarr; terbaru</span>
                </div>

                @if ($adaSetoranSesudah)
                    <div class="flex items-start gap-2 border-b border-warn-100 bg-warn-50 px-5 py-3 text-sm text-warn-700">
                        <x-icon name="peringatan" class="mt-0.5 h-4 w-4 shrink-0" />
                        <p>
                            Sudah ada setoran setelah {{ $labelTanggal }}. Angka di tabel belum memperhitungkan urutan itu;
                            saat disimpan, semua setoran kelompok ini disusun ulang menurut tanggal sehingga bunga dan
                            pembagiannya bisa berbeda.
                        </p>
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="table-head">
                            <tr>
                                <th class="px-5 py-3 text-left">ID Pinjaman</th>
                                <th class="px-5 py-3 text-left">Deskripsi</th>
                                <th class="px-5 py-3 text-left">Jatuh Tempo</th>
                                <th class="px-5 py-3 text-right">Sisa Pokok</th>
                                <th class="px-5 py-3 text-right">Bunga s.d. {{ tanggal_id($tanggal) }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($tagihan as $urutan => $pinjaman)
                                <tr @class(['bg-danger-50/50' => $pinjaman->lewatJatuhTempo()])>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span class="font-semibold text-slate-900">{{ $pinjaman->kode }}</span>
                                        <span class="ml-2 badge bg-brand-50 text-brand-700">#{{ $urutan + 1 }}</span>
                                        <span class="block text-xs text-slate-500">
                                            Cair {{ tanggal_id($pinjaman->tanggal_transaksi) }} · Termin {{ $pinjaman->termin }}
                                        </span>
                                    </td>
                                    <td class="max-w-xs px-5 py-4 text-slate-600">
                                        {{ $pinjaman->deskripsi ?: '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <x-jatuh-tempo :pinjaman="$pinjaman" />
                                        <span class="block"><x-status-badge :status="$pinjaman->status" /></span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-900">
                                        {{ rupiah($pinjaman->sisa_pokok) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right">
                                        <span class="font-semibold text-warn-700">{{ rupiah($pinjaman->bungaTerhutang($tanggal)) }}</span>
                                        <span class="block text-xs text-slate-500">
                                            {{ (float) $pinjaman->bunga_persen }}% × {{ $pinjaman->bulanBungaBerjalan($tanggal) }} bulan
                                            @if ((float) $pinjaman->tunggakan_bunga > 0)
                                                + tunggakan {{ rupiah($pinjaman->tunggakan_bunga) }}
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <x-empty-state kolom="5"
                                               :pesan="$belumDicairkan->isEmpty()
                                                   ? 'Kelompok ini tidak punya tagihan pinjaman.'
                                                   : 'Pinjaman belum dicairkan. Lihat tanggal pencairan di bawah.'" />
                            @endforelse
                        </tbody>
                        @if ($tagihan->isNotEmpty())
                            <tfoot class="border-t-2 border-slate-200 bg-slate-50/60">
                                <tr>
                                    <td colspan="3" class="px-5 py-3.5 text-right font-semibold text-slate-700">Total</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right font-bold text-slate-900">
                                        {{ rupiah($totalSisaPokok) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right font-bold text-warn-700">
                                        {{ rupiah($totalBunga) }}
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            {{-- Setoran tidak dapat mendahului tanggal pencairan. --}}
            @if ($belumDicairkan->isNotEmpty())
                <div class="card mt-6 overflow-hidden">
                    <div class="flex items-start gap-3 border-b border-slate-200 bg-warn-50 p-5">
                        <x-icon name="peringatan" class="mt-0.5 h-5 w-5 shrink-0 text-warn-700" />
                        <div>
                            <h2 class="text-base font-semibold text-warn-800">Belum Dicairkan</h2>
                            <p class="mt-0.5 text-sm text-warn-800/80">
                                Setoran dapat dicatat mulai tanggal pencairan pinjaman.
                            </p>
                        </div>
                    </div>

                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($belumDicairkan as $pinjaman)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span class="font-semibold text-slate-900">{{ $pinjaman->kode }}</span>
                                        <span class="block text-xs text-slate-500">
                                            Cair {{ tanggal_id($pinjaman->tanggal_transaksi) }}
                                        </span>
                                    </td>
                                    <td class="max-w-xs px-5 py-4 text-slate-600">{{ $pinjaman->deskripsi ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-900">
                                        {{ rupiah($pinjaman->sisa_pokok) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-slate-500">
                                        Bisa disetor mulai
                                        <span class="block font-semibold text-slate-700">
                                            {{ tanggal_id($pinjaman->tanggal_transaksi, 'd F Y') }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid gap-6 lg:grid-cols-5">
            {{-- Pratinjau pembagian setoran --}}
            <div class="card self-start p-5 lg:col-span-3" x-show="jumlah > 0" x-cloak>
                <h2 class="text-base font-semibold text-slate-900">Pembagian Setoran</h2>
                <p class="mt-1 text-xs text-slate-500" x-show="! hanyaBunga">
                    Bunga dilunasi lebih dulu. Sisanya baru memotong pokok, lalu mengalir ke pinjaman berikutnya.
                </p>
                <p class="mt-1 text-xs text-slate-500" x-show="hanyaBunga" x-cloak>
                    Setoran hanya menutup bunga, mulai pinjaman tertua. Pokok semua pinjaman tidak berubah.
                </p>

                <div class="mt-4 space-y-2">
                    <template x-for="baris in alokasi" :key="baris.kode">
                        <div class="flex items-center justify-between gap-4 rounded-lg px-3 py-2.5"
                             :class="baris.total > 0 ? 'bg-brand-50' : 'bg-slate-50'">
                            <span class="text-sm font-semibold"
                                  :class="baris.total > 0 ? 'text-brand-800' : 'text-slate-400'"
                                  x-text="baris.kode"></span>
                            <span class="text-xs" :class="baris.total > 0 ? 'text-brand-800' : 'text-slate-400'">
                                bunga <span x-text="rupiah(baris.bunga)"></span>
                                · pokok <span x-text="rupiah(baris.pokok)"></span>
                            </span>
                        </div>
                    </template>
                </div>
            </div>

        <form method="POST" action="{{ route('pembayaran.store', $kelompok) }}"
              class="card self-start p-6 lg:col-span-2 lg:col-start-4">
            @csrf

            <h2 class="text-lg font-semibold text-slate-900">Form Setoran</h2>

            <div class="mt-5 space-y-5">
                <div>
                    <label for="tanggal" class="label-field">Tanggal</label>
                    <input id="tanggal" name="tanggal" type="date" required
                           x-model="tanggal" x-on:change="gantiTanggal" x-on:input="gantiTanggal"
                           class="input-field">
                    <p class="mt-1.5 text-xs text-slate-500" x-show="! memuat">
                        Bunga dihitung sampai tanggal ini. Ganti tanggal, maka tagihan dan bunga
                        otomatis dihitung ulang.
                    </p>
                    <p class="mt-1.5 text-xs font-semibold text-brand-700" x-show="memuat" x-cloak>
                        Menghitung ulang bunga per tanggal baru…
                    </p>
                    <x-input-error :messages="$errors->get('tanggal')" class="mt-2" />
                </div>

                <x-pilihan-jenis-setoran :nilai="(bool) old('hanya_bunga', false)" />

                <div>
                    <label for="jumlah" class="label-field">Jumlah Setoran</label>
                    <x-input-nominal name="jumlah" :value="old('jumlah', 0)" placeholder="Masukkan Total Bayar" />
                    <div class="mt-2.5 flex flex-wrap gap-2">
                        <button type="button" x-on:click="hanyaBunga = true; jumlah = Math.ceil(totalBunga)" class="chip"
                                @disabled($totalBunga < 0.01)>
                            <x-icon name="persen" class="h-3.5 w-3.5" />
                            Bayar bunga saja
                        </button>
                        <button type="button" x-on:click="hanyaBunga = false; jumlah = Math.ceil(totalPelunasan)" class="chip">
                            <x-icon name="centang" class="h-3.5 w-3.5" />
                            Lunasi semua
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('jumlah')" class="mt-2" />
                </div>

                <div>
                    <label for="deskripsi" class="label-field">Catatan</label>
                    <textarea id="deskripsi" name="deskripsi" rows="3"
                              placeholder="Catatan setoran (opsional)" class="input-field">{{ old('deskripsi') }}</textarea>
                </div>
            </div>

            {{-- Ringkasan mengikuti nominal yang sedang diketik. --}}
            <div class="mt-6 space-y-3 border-t border-slate-200 pt-5 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Total Tagihan <span class="text-xs">per {{ tanggal_id($tanggal) }}</span></span>
                    <span class="font-semibold text-slate-900">{{ rupiah($totalPelunasan) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Bayar Bunga</span>
                    <span class="font-semibold text-warn-700" x-text="rupiah(bungaDibayar)">Rp 0</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Bayar Pinjaman Pokok</span>
                    <span class="font-semibold text-slate-900" x-text="rupiah(pokokDibayar)">Rp 0</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Sisa Pinjaman Semua</span>
                    <span class="font-semibold text-slate-900" x-text="rupiah(sisaSetelahBayar)">{{ rupiah($totalPelunasan) }}</span>
                </div>
                <div class="flex items-center justify-between border-t border-slate-100 pt-3">
                    <span class="font-semibold text-slate-700">Total Bayar</span>
                    <span class="text-xl font-bold text-brand-600" x-text="rupiah(jumlah || 0)">Rp 0</span>
                </div>
                <p x-show="kelebihan > 0" x-cloak class="rounded-lg bg-danger-50 px-3 py-2 text-xs text-danger-700">
                    Setoran melebihi <span x-text="hanyaBunga ? 'total bunga' : 'tagihan'"></span>
                    sebesar <span x-text="rupiah(kelebihan)"></span>.
                </p>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <a href="{{ route('pembayaran.pilih') }}" class="btn-danger">Batalkan</a>
                <button type="submit" class="btn-primary" x-bind:disabled="memuat || @js($tagihan->isEmpty())" @disabled($tagihan->isEmpty())>Catat Setoran</button>
            </div>
        </form>
        </div>
    </div>
</x-app-layout>
