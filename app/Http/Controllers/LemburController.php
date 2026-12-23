<?php

namespace App\Http\Controllers;

use App\Http\Resources\DataResource;
use App\Http\Resources\WithoutDataResource;
use App\Models\Lembur;
use App\Models\NonShift;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LemburController extends Controller
{
  private const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

  public function getstatistik()
  {
    try {
      $lemburs = $this->lemburBulanIni();

      return response()->json(new DataResource(Response::HTTP_OK, 'Statistik lembur berhasil didapatkan', [
        'total_lembur' => $lemburs->count(),
        'total_waktu' => $lemburs->sum(fn ($lembur) => (int) $lembur->durasi),
      ]), Response::HTTP_OK);
    } catch (\Exception $e) {
      return $this->gagal('getstatistik', $e);
    }
  }

  public function getriwayat(Request $request)
  {
    try {
      $nonShifts = NonShift::all()->keyBy('nama');

      $data = $this->lemburBulanIni()->map(function ($item) use ($nonShifts) {
        // Lembur di luar jadwal memakai jamnya sendiri, tanpa jadwal shift
        $jam = $item->tipe_lembur === 'luar_jadwal'
          ? null
          : ($item->jadwal?->shift ?? $nonShifts->get(self::HARI[Carbon::parse($item->tgl_pengajuan)->dayOfWeek]));

        return [
          'id' => $item->id,
          'user_id' => $item->user_id,
          'jadwal_id' => $item->jadwal_id,
          'tipe_lembur' => $item->tipe_lembur,
          'tgl_pengajuan' => $item->tgl_pengajuan,
          'durasi' => $item->durasi,
          'catatan' => $item->catatan,
          'jadwal' => [
            'id' => $item->jadwal?->id,
            'tgl_mulai' => $item->jadwal?->tgl_mulai,
            'tgl_selesai' => $item->jadwal?->tgl_selesai,
            'jam_from' => $jam->jam_from ?? $item->jam_mulai,
            'jam_to' => $jam->jam_to ?? $item->jam_selesai,
          ],
          'created_at' => $item->created_at,
          'updated_at' => $item->updated_at,
        ];
      })->values();

      return response()->json([
        'status' => Response::HTTP_OK,
        'message' => 'Riwayat lembur berhasil didapatkan',
        'data' => $data
      ], Response::HTTP_OK);
    } catch (\Exception $e) {
      return $this->gagal('getriwayat', $e);
    }
  }

  /** Lembur berdasarkan tanggal lemburnya, bukan tanggal admin menginput. */
  private function lemburBulanIni(): Collection
  {
    return Lembur::with('jadwal.shift')
      ->where('user_id', Auth::id())
      ->where('tgl_pengajuan', 'like', '%-' . Carbon::now('Asia/Jakarta')->format('m-Y')) // tersimpan sebagai d-m-Y
      ->get()
      ->sortBy(fn ($lembur) => Carbon::parse($lembur->tgl_pengajuan)->timestamp)
      ->values();
  }

  private function gagal(string $fungsi, \Exception $e)
  {
    Log::error("| Lembur | - Error function {$fungsi}: " . $e->getMessage());

    return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan, silakan coba lagi nanti'), Response::HTTP_INTERNAL_SERVER_ERROR);
  }
}
