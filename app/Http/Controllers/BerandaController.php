<?php

namespace App\Http\Controllers;

use App\Services\RingkasanBeranda;
use Illuminate\View\View;

class BerandaController extends Controller
{
    /**
     * Menampilkan ringkasan beranda beserta rincian dana talangan masuk
     * per kelompok tani (dihitung di RingkasanBeranda::data()).
     */
    public function __invoke(): View
    {
        return view('beranda', (new RingkasanBeranda)->data());
    }
}
