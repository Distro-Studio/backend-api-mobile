<?php

namespace App\Http\Controllers;

use App\Http\Resources\DataResource;
use App\Http\Resources\WithoutDataResource;
use App\Models\Cuti;
use App\Models\HakCuti;
use App\Models\Notifikasi;
use App\Models\TipeCuti;
use App\Services\HakCutiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\DB;

class CutiCotroller extends Controller
{
  public function __construct(private HakCutiService $hakCutiService)
  {
  }

  public function getstatistik()
  {
    // try {
    //   $tipecuti = TipeCuti::all();
    //   // $startDate = Carbon::now('Asia/Jakarta')->startOfMonth()->addDay();
    //   // $endDate = Carbon::now()->endOfMonth();

    //   // if ($request->tgl_mulai != null) {
    //   //     $startDate = Carbon::parse($request->tgl_mulai);
    //   // }

    //   // if ($request->tgl_selesai != null) {
    //   //     $endDate = Carbon::parse($request->tgl_selesai)->tomorrow();
    //   // }

    //   foreach ($tipecuti as $leaveType) {
    //     // $leaveType->used = Cuti::where('tipe_cuti_id', $leaveType->id)->where('status_cuti_id', 2)->where('user_id', Auth::user()->id)->whereBetween('created_at', [$startDate, $endDate])->count();
    //     $usedDays = Cuti::where('tipe_cuti_id', $leaveType->id)
    //       ->where('status_cuti_id', 4) // Only consider approved leaves
    //       ->where('user_id', Auth::user()->id)
    //       ->whereYear('created_at', Carbon::now()->year) // Within the current year
    //       ->get()
    //       ->sum(function ($cuti) {
    //         $tglFrom = Carbon::parse($cuti->tgl_from);
    //         $tglTo = Carbon::parse($cuti->tgl_to);
    //         return $tglFrom->diffInDays($tglTo) + 1;
    //       });
    //     $leaveType->used = $usedDays;
    //   }
    //   // return response()->json(new DataResource(Response::HTTP_OK, 'List statistik cuti berhasil didapatkan', $startDate), Response::HTTP_OK);
    //   return response()->json(new DataResource(Response::HTTP_OK, 'List statistik cuti berhasil didapatkan', $tipecuti), Response::HTTP_OK);
    // } catch (\Exception $e) {
    //   // return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e), Response::HTTP_INTERNAL_SERVER_ERROR);
    //   return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    // }

    try {
        $hakcuti = HakCuti::with('tipecuti')->where('data_karyawan_id', Auth::user()->data_karyawan_id)->get();
        $hakcuti = $hakcuti->filter(fn ($item) => $item->tipecuti)->map(function ($item) {
                $item->forceFill($this->hakCutiService->ringkasan($item, Auth::id(), $item->tipecuti));
                $item->nama = $item->tipecuti->nama;  // Menambahkan nama dari relasi tipecuti
                return $item;
            })->values();
        return response()->json(new DataResource(Response::HTTP_OK, 'List statistik cuti berhasil didapatkan', $hakcuti), Response::HTTP_OK);
    } catch (\Exception $e) {
        return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function getriwayat(Request $request)
  {
    try {
      $query = Cuti::query();
      $query->where('user_id', Auth::user()->id);

      $tgl_mulai = Carbon::now('Asia/Jakarta')->startOfMonth();
      $tgl_selesai = Carbon::now('Asia/Jakarta')->endOfMonth();

      if ($request->tgl_mulai != null) {
        $tgl_mulai = Carbon::parse($request->tgl_mulai);
      }

      if ($request->tgl_selesai != null) {
          $tgl_selesai = Carbon::parse($request->tgl_selesai);
      }

      $query->whereBetween(
            DB::raw("STR_TO_DATE(tgl_from, '%d-%m-%Y')"),
            [$tgl_mulai->toDateString(), $tgl_selesai->toDateString()]
        );

      if ($request->filled('jenis')) {
        $query->where('tipe_cuti_id', $request->jenis);
      }

      if ($request->filled('status')) {
        $query->where('status_cuti_id', $request->status);
      }

      $offset = 4;

      if ($request->filled('offset')) {
        $offset = $request->offset;
      }
      $query->with('tipeCuti', 'statuscuti');
      $cutis = $query->paginate($offset);
      // dd($query->toSql(), $query->getBindings());
      // dd($tgl_mulai);
      return response()->json(new DataResource(Response::HTTP_OK, 'List statistik cuti berhasil didapatkan '. $tgl_mulai . ' ' . $tgl_selesai, $cutis), Response::HTTP_OK);
    } catch (\Exception $e) {
      // return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e), Response::HTTP_INTERNAL_SERVER_ERROR);
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function storecuti(Request $request)
  {
    $validator = Validator::make($request->all(), [
      'tgl_mulai' => 'date|required',
      'tgl_selesai' => 'required|date|after_or_equal:tgl_mulai',
      'jenis_cuti' => 'required',
    ], [
      'tgl_mulai.required' => 'Tanggal mulai tidak boleh kosong',
      'tgl_mulai.date' => 'Tanggal mulai harus berupa tanggal',
      'tgl_selesai.date' => 'Tanggal mulai harus berupa tanggal',
      'tgl_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai',
      'tgl_selesai.required' => 'Tanggal selesai tidak boleh kosong',
      'jenis_cuti.required' => 'Jenis/Tipe cuti tidak boleh kosong',
    ]);

    if ($validator->fails()) {
      return response()->json(new WithoutDataResource(Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors()), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    try {
      $startDate = Carbon::parse($request->tgl_mulai);
      $endDate = Carbon::parse($request->tgl_selesai);

      if ($this->hakCutiService->bentrok(Auth::id(), $startDate, $endDate)) {
        return response()->json(new WithoutDataResource(Response::HTTP_NOT_ACCEPTABLE, 'Tanggal cuti bertabrakan dengan pengajuan cuti yang sudah ada'), Response::HTTP_NOT_ACCEPTABLE);
      }

      $hakcuti = HakCuti::with('tipecuti')
        ->where('data_karyawan_id', Auth::user()->data_karyawan_id)
        ->where('tipe_cuti_id', $request->jenis_cuti)
        ->first();
      if (!$hakcuti || !$hakcuti->tipecuti) {
        return response()->json(new WithoutDataResource(Response::HTTP_NOT_ACCEPTABLE, 'Anda belum memiliki hak untuk jenis cuti ini, silakan hubungi HR'), Response::HTTP_NOT_ACCEPTABLE);
      }

      $sisa = $this->hakCutiService->kekuranganKuota($hakcuti, Auth::id(), $hakcuti->tipecuti, $startDate, $endDate);
      if (!is_null($sisa)) {
        return response()->json(new WithoutDataResource(Response::HTTP_NOT_ACCEPTABLE, "Kuota cuti tidak mencukupi. Sisa kuota: {$sisa} hari"), Response::HTTP_NOT_ACCEPTABLE);
      }

      $durasi = $startDate->diffInDays($endDate) + 1;
      $terpakai = $this->hakCutiService->terpakai(Auth::id(), $hakcuti->tipecuti, ...HakCutiService::tahun($startDate->year));

      $cutis = Cuti::create([
        'user_id' => Auth::user()->id,
        'tipe_cuti_id' => $request->jenis_cuti,
        'hak_cuti_id' => $hakcuti->id,
        'tgl_from' => $startDate->format('d-m-Y'),
        'tgl_to' => $endDate->format('d-m-Y'),
        'durasi' => $durasi,
        'sisa_kuota' => $hakcuti->tipecuti->is_unlimited ? 0 : max(0, $hakcuti->kuota - $terpakai - $durasi),
        'status_cuti_id' => 1
      ]);

      $notifikasi = Notifikasi::create([
        'kategori_notifikasi_id' => 1,
        'user_id' => Auth::user()->id,
        'message' => 'Pengajuan Cuti ' . Auth::user()->nama . ' berhasil terkirim',
        'is_read' => 0,
        'is_verifikasi' => 1,
      ]);

      Notifikasi::create([
        'kategori_notifikasi_id' => 1,
        'user_id' => 1,
        'message' => 'Pengajuan Cuti ' . Auth::user()->nama . ' berhasil terkirim',
        'is_read' => 0,
        'is_verifikasi' => 1,
      ]);

      return response()->json(new DataResource(Response::HTTP_OK, 'Cuti berhasil diajukan', $cutis), Response::HTTP_OK);
    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function getalltipecuti()
  {
    try {
      $tipecuti = TipeCuti::all();
      return response()->json(new DataResource(Response::HTTP_OK, 'List tipe cuti berhasil didapatkan', $tipecuti), Response::HTTP_OK);
    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }
}
