<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelompokTani extends Model
{
    use HasFactory;

    protected $table = 'kelompok_tani';

    protected $fillable = [
        'kode',
        'nama_kelompok',
        'nama_ketua',
        'nik_ketua',
        'no_hp',
        'alamat',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }

    public function pinjaman(): HasMany
    {
        return $this->hasMany(Pinjaman::class);
    }

    public function danaTalangan(): HasMany
    {
        return $this->hasMany(DanaTalangan::class);
    }

    public function transaksiKas(): HasMany
    {
        return $this->hasMany(TransaksiKas::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNonaktif(Builder $query): Builder
    {
        return $query->where('aktif', false);
    }

    /**
     * Sisa pokok dari seluruh pinjaman kelompok yang belum lunas.
     */
    public function getTotalPinjamanAttribute(): float
    {
        return (float) $this->pinjaman
            ->where('status', '!=', Pinjaman::STATUS_LUNAS)
            ->sum(fn (Pinjaman $pinjaman) => $pinjaman->sisa_pokok);
    }

    /**
     * Status kelompok terhadap kewajibannya. Sama seperti status satu
     * pinjaman, "menunggak" berarti kelompok sudah menyetor sebagian (bunga
     * atau pokok) tapi belum melunasi semuanya.
     *
     * - lunas       : tidak ada pinjaman aktif tersisa
     * - belum bayar : punya pinjaman aktif dan belum pernah menyetor sepeser pun
     * - menunggak   : punya pinjaman aktif dan sudah menyetor sebagian
     */
    public function getStatusPinjamanAttribute(): string
    {
        $aktif = $this->pinjaman->where('status', '!=', Pinjaman::STATUS_LUNAS);

        if ($aktif->isEmpty()) {
            return Pinjaman::STATUS_LUNAS;
        }

        $sudahMenyetor = $aktif->contains(fn (Pinjaman $pinjaman) => $pinjaman->pembayaran->isNotEmpty());

        return $sudahMenyetor ? Pinjaman::STATUS_MENUNGGAK : Pinjaman::STATUS_BELUM_BAYAR;
    }

    /**
     * Pinjaman aktif yang belum menerima setoran sepeser pun.
     *
     * @return Collection<int, Pinjaman>
     */
    public function pinjamanBelumDibayar(): Collection
    {
        return $this->pinjaman
            ->filter(fn (Pinjaman $pinjaman) => $pinjaman->status !== Pinjaman::STATUS_LUNAS
                && $pinjaman->pembayaran->isEmpty())
            ->values();
    }

    /**
     * Kelompok berstatus Alumni / Nonaktif atau yang masih punya satu pinjaman
     * berstatus belum bayar tidak boleh menambah pinjaman baru.
     */
    public function bisaMengajukanPinjaman(): bool
    {
        return $this->aktif && $this->pinjamanBelumDibayar()->isEmpty();
    }

    public function pesanTidakBisaMeminjam(): string
    {
        if (! $this->aktif) {
            return $this->nama_kelompok.' berstatus Alumni / Nonaktif, jadi tidak bisa mengajukan pinjaman baru.';
        }

        return $this->nama_kelompok.' masih punya pinjaman berstatus Belum Bayar ('
            .$this->pinjamanBelumDibayar()->pluck('kode')->implode(', ')
            .'), jadi belum bisa mengajukan pinjaman baru.';
    }
}
