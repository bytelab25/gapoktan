<?php

namespace App\Http\Controllers;

use App\Models\KelompokTani;
use App\Models\LogAktivitas;
use App\Models\Pinjaman;
use App\Services\SetoranPinjaman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KelompokTaniController extends Controller
{
    public function index(Request $request): View
    {
        $cari = $request->string('cari')->trim()->value();
        $status = $request->string('status')->trim()->value();

        $kelompok = KelompokTani::query()
            ->with('pinjaman.pembayaran')
            ->when($cari, fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nama_kelompok', 'like', "%{$cari}%")
                ->orWhere('nama_ketua', 'like', "%{$cari}%")))
            ->when($status === 'aktif', fn ($query) => $query->aktif())
            ->when($status === 'nonaktif', fn ($query) => $query->nonaktif())
            ->latest('id')
            ->paginate($request->integer('per_halaman', 10))
            ->withQueryString();

        return view('kelompok.index', [
            'daftarKelompok' => $kelompok,
            'status' => $status,
            'totalPinjaman' => Pinjaman::with('pembayaran')
                ->where('status', '!=', Pinjaman::STATUS_LUNAS)
                ->get()
                ->sum(fn (Pinjaman $pinjaman) => $pinjaman->sisa_pokok),
            'jumlahAktif' => KelompokTani::aktif()->count(),
            'jumlahNonaktif' => KelompokTani::nonaktif()->count(),
        ]);
    }

    public function create(): View
    {
        return view('kelompok.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);
        $data['kode'] = $this->kodeBerikutnya();

        $kelompok = KelompokTani::create($data);

        LogAktivitas::catat(
            LogAktivitas::TINDAKAN_INPUT,
            "Menambahkan kelompok tani {$kelompok->nama_kelompok}",
            $kelompok->kode,
        );

        return redirect()
            ->route('kelompok.show', $kelompok)
            ->with('sukses', 'Kelompok tani berhasil dibuat.');
    }

    public function show(KelompokTani $kelompok): View
    {
        return view('kelompok.show', [
            'kelompok' => $kelompok->load('pinjaman.pembayaran'),
        ]);
    }

    public function transaksi(Request $request, KelompokTani $kelompok): View
    {
        $status = $request->string('status')->trim()->value();

        $pinjaman = $kelompok->pinjaman()
            ->with('pembayaran')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('tanggal_transaksi')
            ->latest('id')
            ->paginate($request->integer('per_halaman', 10))
            ->withQueryString();

        return view('kelompok.transaksi', [
            'kelompok' => $kelompok,
            'status' => $status,
            'daftarPinjaman' => $pinjaman,
            // Hanya kewajiban yang belum terbayar: sisa pokok dan bunga terhutang hari ini.
            'totalPinjaman' => $kelompok->load('pinjaman.pembayaran')->total_pinjaman,
            'totalBunga' => (new SetoranPinjaman($kelompok))->totalBungaTerhutang(),
        ]);
    }

    public function edit(KelompokTani $kelompok): View
    {
        return view('kelompok.edit', [
            'kelompok' => $kelompok,
        ]);
    }

    public function update(Request $request, KelompokTani $kelompok): RedirectResponse
    {
        $kelompok->update($this->validasi($request, $kelompok));

        LogAktivitas::catat(
            LogAktivitas::TINDAKAN_SUNTING,
            "Mengubah data kelompok tani {$kelompok->nama_kelompok}",
            $kelompok->kode,
        );

        return redirect()
            ->route('kelompok.show', $kelompok)
            ->with('sukses', 'Data kelompok tani berhasil diperbarui.');
    }

    public function ubahStatus(KelompokTani $kelompok): RedirectResponse
    {
        $kelompok->update(['aktif' => ! $kelompok->aktif]);

        $labelStatus = $kelompok->aktif ? 'Aktif' : 'Alumni / Nonaktif';

        LogAktivitas::catat(
            LogAktivitas::TINDAKAN_SUNTING,
            "Mengubah status kelompok tani {$kelompok->nama_kelompok} menjadi {$labelStatus}",
            $kelompok->kode,
        );

        return back()->with('sukses', "Status {$kelompok->nama_kelompok} berhasil diubah menjadi {$labelStatus}.");
    }

    public function destroy(KelompokTani $kelompok): RedirectResponse
    {
        // Riwayat keuangan kelompok harus tetap utuh, jadi penghapusan ditolak
        // selama masih ada pinjaman atau transaksi yang tercatat.
        if ($kelompok->pinjaman()->exists() || $kelompok->danaTalangan()->exists() || $kelompok->transaksiKas()->exists()) {
            return back()->with('gagal', 'Kelompok tani tidak bisa dihapus karena masih punya riwayat transaksi. Gunakan tombol Nonaktifkan agar menjadi Alumni / Nonaktif.');
        }

        $nama = $kelompok->nama_kelompok;
        $kode = $kelompok->kode;
        $kelompok->delete();

        LogAktivitas::catat(LogAktivitas::TINDAKAN_HAPUS, "Menghapus kelompok tani {$nama}", $kode);

        return redirect()
            ->route('kelompok.index')
            ->with('sukses', 'Kelompok tani berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, ?KelompokTani $kelompok = null): array
    {
        return $request->validate([
            'nama_kelompok' => ['required', 'string', 'max:255'],
            'nama_ketua' => ['required', 'string', 'max:255'],
            'nik_ketua' => ['required', 'digits:16'],
            'no_hp' => ['required', 'string', 'max:20'],
            'alamat' => ['required', 'string', 'max:255'],
        ], attributes: [
            'nama_kelompok' => 'nama kelompok tani',
            'nama_ketua' => 'nama ketua',
            'nik_ketua' => 'NIK ketua',
            'no_hp' => 'nomor HP',
        ]);
    }

    private function kodeBerikutnya(): string
    {
        return sprintf('KT-%03d', KelompokTani::max('id') + 1);
    }
}
