<?php

namespace App\Http\Controllers;

use App\Http\Resources\DataResource;
use App\Http\Resources\WithoutDataResource;
use App\Models\Diklat;
use App\Models\PesertaDiklat;
use App\Models\PresensiDiklat;
use App\Services\KodePresensiDiklat;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PresensiDiklatController extends Controller
{
    private const TOLERANSI_MENIT = 60;
    private const JEDA_PULANG_MENIT = 5;

    /** Pindaian pertama mencatat jam masuk, pindaian berikutnya mencatat jam keluar. */
    public function store(Request $request)
    {
        $kode = $request->input('kode');
        $diklat = is_string($kode) ? KodePresensiDiklat::periksa($kode) : null;
        if (!$diklat) {
            return $this->tolak(Response::HTTP_BAD_REQUEST, 'Kode QR tidak berlaku. Silakan pindai ulang kode terbaru di layar panitia.');
        }
        if ($diklat->kategori_diklat_id != 1 || $diklat->status_diklat_id != 6) {
            return $this->tolak(Response::HTTP_BAD_REQUEST, 'Diklat ini belum disetujui.');
        }
        if (!PesertaDiklat::where('diklat_id', $diklat->id)->where('peserta', Auth::id())->exists()) {
            return $this->tolak(Response::HTTP_FORBIDDEN, 'Anda tidak terdaftar sebagai peserta diklat ini.');
        }
        $tanggal = $this->tanggalPelaksanaan($diklat);
        if (!$tanggal) {
            return $this->tolak(Response::HTTP_BAD_REQUEST, 'Presensi hanya bisa dilakukan pada waktu pelaksanaan diklat.');
        }

        $sekarang = Carbon::now();
        $presensi = PresensiDiklat::firstOrCreate(
            ['diklat_id' => $diklat->id, 'user_id' => Auth::id(), 'tanggal' => $tanggal],
            ['hadir' => true, 'jam_masuk' => $sekarang->format('Y-m-d H:i:s'), 'metode' => 'qr', 'lat' => $request->lat, 'long' => $request->long]
        );
        if ($presensi->wasRecentlyCreated) {
            return response()->json(new DataResource(Response::HTTP_OK, "Presensi masuk diklat '{$diklat->nama}' berhasil", $presensi), Response::HTTP_OK);
        }
        if (!$presensi->hadir) {
            return $this->tolak(Response::HTTP_BAD_REQUEST, 'Kehadiran Anda sudah dikoreksi panitia. Silakan hubungi panitia diklat.');
        }
        if ($presensi->jam_masuk && $sekarang->diffInMinutes(Carbon::parse($presensi->jam_masuk)) < self::JEDA_PULANG_MENIT) {
            return response()->json(new DataResource(Response::HTTP_OK, 'Presensi masuk Anda sudah tercatat', $presensi), Response::HTTP_OK);
        }
        $presensi->update(['jam_keluar' => $sekarang->format('Y-m-d H:i:s')]);

        return response()->json(new DataResource(Response::HTTP_OK, "Presensi pulang diklat '{$diklat->nama}' berhasil", $presensi), Response::HTTP_OK);
    }

    /** Hari diklat yang sedang berlangsung. Kemarin ikut diperiksa untuk sesi yang melewati tengah malam. */
    private function tanggalPelaksanaan(Diklat $diklat): ?string
    {
        foreach ([Carbon::today(), Carbon::yesterday()] as $hari) {
            if ($hari->lt(Carbon::parse($diklat->tgl_mulai)->startOfDay()) || $hari->gt(Carbon::parse($diklat->tgl_selesai)->startOfDay())) {
                continue;
            }
            $mulai = $hari->copy()->setTimeFromTimeString($diklat->jam_mulai);
            $selesai = $hari->copy()->setTimeFromTimeString($diklat->jam_selesai);
            if ($selesai->lt($mulai)) {
                $selesai->addDay();
            }
            if (Carbon::now()->between($mulai->subMinutes(self::TOLERANSI_MENIT), $selesai->addMinutes(self::TOLERANSI_MENIT))) {
                return $hari->format('Y-m-d');
            }
        }

        return null;
    }

    private function tolak(int $status, string $pesan)
    {
        return response()->json(new WithoutDataResource($status, $pesan), $status);
    }
}
