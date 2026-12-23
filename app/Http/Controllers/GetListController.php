<?php

namespace App\Http\Controllers;

use App\Helpers\StorageFileHelper;
use App\Http\Resources\DataResource;
use App\Http\Resources\WithoutDataResource;
use App\Models\DataKaryawan;
use App\Models\DetailGaji;
use App\Models\Diklat;
use App\Models\KategoriAgama;
use App\Models\KategoriDarah;
use App\Models\KategoriPendidikan;
use App\Models\LokasiKantor;
use App\Models\Notifikasi;
use App\Models\Penggajian;
use App\Models\Pengumuman;
use App\Models\RiwayatPerubahan;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class GetListController extends Controller
{
  public function getlistagama()
  {
    try {
      $agama = KategoriDarah::select('id', 'label')->get();
      return response()->json(new DataResource(Response::HTTP_OK, 'List agama berhasil didapatkan', $agama), Response::HTTP_OK);
    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Internal Server Error'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }
  public function getlistgoldar()
  {
    try {
      $goldar = KategoriDarah::select('id', 'label')->get();
      return response()->json(new DataResource(Response::HTTP_OK, 'List golongan darah berhasil didapatkan', $goldar), Response::HTTP_OK);
    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Internal Server Error'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function getkaryawanunitkerja(Request $request)
  {
    try {
      $startDate = Carbon::now()->startOfWeek()->format('Y-m-d');
      $endDate = Carbon::now()->endOfWeek()->format('Y-m-d');

      $data = DataKaryawan::select('unit_kerja_id')->where('user_id', Auth::user()->id)->first();
      // $query = DataKaryawan::select('id', 'user_id', 'kompetensi_id')->where('unit_kerja_id', $data->unit_kerja_id)->where('user_id', '!=', Auth::user()->id)->with('user', 'kompetensi', ['jadwal' => function($query) use ($startDate, $endDate) {
      //     if ($startDate && $endDate) {
      //         $query->whereBetween('tgl_mulai', [$startDate, $endDate]);
      //     }
      // }]);
      $query = DataKaryawan::select('id', 'user_id', 'kompetensi_id')
        ->where('unit_kerja_id', $data->unit_kerja_id)
        ->where('user_id', '!=', Auth::user()->id)
        ->whereHas('user', function ($query) {
            $query->where('status_aktif', 2);
        })
        ->with([
          'user',
          'kompetensi',
          'jadwal' => function ($query) use ($startDate, $endDate) {
            if ($startDate && $endDate) {
              $query->whereBetween('tgl_mulai', [$startDate, $endDate]);
            }
          }
        ]);
      $filters = $request->all();
      if (isset($filters['status'])) {
        $statusKaryawan = $filters['status'];
        $query->whereHas('statusKaryawan', function ($karyawan) use ($statusKaryawan) {
          if (is_array($statusKaryawan)) {
            $karyawan->whereIn('id', $statusKaryawan);
          } else {
            $karyawan->where('id', '=', $statusKaryawan);
          }
        });
      }
      $users = $query->get();

      // $user->is_libur = false;
      $today = Carbon::now()->format('Y-m-d');
      $users = $users->map(function ($user) use ($today) {
        $isLibur = $user->jadwal->where('tgl_mulai', $today)
          ->where('shift_id', null)
          ->isNotEmpty();

        $user->is_libur = $isLibur ? true : false;
        return $user;
      });

      return response()->json(new DataResource(Response::HTTP_OK, 'User berhasil didapatkan', $users), Response::HTTP_OK);

    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function getpengumuman(Request $request)
  {
    try {
      $userId = Auth::user()->id;
      $pengumuman = Pengumuman::untukUser($userId)
        ->orderBy('created_at', 'desc')
        ->when($request->limit > 0, fn($query) => $query->take($request->limit))
        ->get();
      $dibaca = DB::table('pengumuman_dibacas')->where('user_id', $userId)->pluck('pengumuman_id');
      // Daftar penerima lain tidak perlu dilihat karyawan
      $pengumuman->each(fn($item) => $item->setAttribute('is_read', $dibaca->contains($item->id) ? 1 : 0)->makeHidden('user_id'));

      if ($pengumuman->isEmpty()) {
        return response()->json(new WithoutDataResource(Response::HTTP_NOT_FOUND, 'Pengumuman tidak ditemukan'), Response::HTTP_NOT_FOUND);
      }

      return response()->json(new DataResource(Response::HTTP_OK, 'Pengumuman berhasil didapatkan', $pengumuman), Response::HTTP_OK);
    } catch (\Exception $e) {
      return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage()), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function bacapengumuman($id)
  {
    $pengumuman = Pengumuman::untukUser(Auth::user()->id)->find($id);
    if (!$pengumuman) {
      return response()->json(new WithoutDataResource(Response::HTTP_NOT_FOUND, 'Pengumuman tidak ditemukan'), Response::HTTP_NOT_FOUND);
    }

    DB::table('pengumuman_dibacas')->insertOrIgnore([
      'pengumuman_id' => $pengumuman->id,
      'user_id' => Auth::user()->id,
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Pengumuman ditandai sudah dibaca'), Response::HTTP_OK);
  }

  public function getlistnotifikasi()
  {
    $user = Auth::user();
    $notifikasi = Notifikasi::where('user_id', $user->id)
      ->orderBy('is_read', 'asc')
      ->orderBy('created_at', 'desc')
      ->get();

    if ($notifikasi->isEmpty()) {
      return response()->json(new WithoutDataResource(Response::HTTP_NOT_FOUND, 'Data notifikasi tidak ditemukan.'), Response::HTTP_NOT_FOUND);
    }

    $formattedData = $notifikasi->map(function ($item) {
        // $item->users->makeHidden('password');
      return [
        'id' => $item->id,
        'kategori_notifikasi' => $item->kategori_notifikasis,
        'user' => $item->users,
        'message' => $item->message,
        'is_read' => $item->is_read,
        'created_at' => $item->created_at,
        'updated_at' => $item->updated_at
      ];
    });

    return response()->json([
      'status' => Response::HTTP_OK,
      'message' => 'Data notifikasi berhasil ditampilkan.',
      'data' => $formattedData
    ], Response::HTTP_OK);
  }

  public function getriwayatperubahan()
  {
    $datakaryawan = DataKaryawan::where('user_id', Auth::user()->id)->first();
    $riwayat = RiwayatPerubahan::where('data_karyawan_id', $datakaryawan->id)->get();

    if (!$riwayat) {
      return response()->json(new WithoutDataResource(Response::HTTP_NOT_FOUND, 'Riwayat perubahan tidak ditemukan'), Response::HTTP_NOT_FOUND);
    }

    $formattedData = $riwayat->map(function($item){
        // 'pendidikan, golongann darah', agama
        // $orinaldata =
        if($item->kolom == 'pendidikan_terakhir') {
            $pendori = KategoriPendidikan::where('id', $item->original_data)->first();
            $pendup = KategoriPendidikan::where('id', $item->updated_data)->first();
            $originaldata = $pendori;
            $updateddata = $pendup;
        }else if($item->kolom == 'golongan_darah') {
            $golori = KategoriDarah::where('id', $item->original_data)->first();
            $golup = KategoriDarah::where('id', $item->updated_data)->first();
            $originaldata = $golori;
            $updateddata = $golup;
        }else if($item->kolom == 'agama') {
            $agamaori = KategoriAgama::where('id', $item->original_data)->first();
            $agamau = KategoriAgama::where('id', $item->updated_data)->first();
            $originaldata = $agamaori;
            $updateddata = $agamau;
        }else if($item->kolom == 'Data Keluarga'){
            $originaldata = json_decode($item->original_data, true); // Decode as array
            $updateddata = json_decode($item->updated_data, true);   // Decode as array

            if($originaldata) {
                // Convert to collection to use map()
                $originaldata = collect($originaldata)->map(function($item){
                    return [
                        "data_keluarga_id" => $item['data_keluarga_id'] ?? null,
                        "hubungan" => $item['hubungan'] ?? null,
                        "nama_keluarga" => $item['nama_keluarga'] ?? null,
                        "status_hidup" => $item['status_hidup'] ?? null,
                        "pendidikan_terakhir" => KategoriPendidikan::where('id', $item['pendidikan_terakhir'])->first() ?? null,
                        "tempat_lahir" => $item['tempat_lahir'] ?? null,
                        "tgl_lahir" => $item['tgl_lahir'] ?? null,
                        "agama" => KategoriAgama::where('id', $item['kategori_agama_id'])->first() ?? null,
                        "goldar" => KategoriDarah::where('id', $item['kategori_darah_id'])->first() ?? null,
                        "jenis_kelamin" => $item['jenis_kelamin'] ?? null,
                        "kategori_agama_id" => KategoriAgama::where('id', $item['kategori_agama_id'])->first() ?? null,
                        "kategori_darah_id" => KategoriDarah::where('id', $item['kategori_darah_id'])->first() ?? null,
                        "no_rm" => $item['no_rm'] ?? null,
                        "pekerjaan" => $item['pekerjaan'] ?? null,
                        "no_hp" => $item['no_hp'] ?? null,
                        "email" => $item['email'] ?? null,
                        "is_bpjs" => $item['is_bpjs'] ?? null,
                        "id" => $item['id'] ?? null
                    ];
                });
            }

            if($updateddata) {
                // Convert to collection to use map()
                $updateddata = collect($updateddata)->map(function($items){
                    return [
                        "data_keluarga_id" => $items['data_keluarga_id'] ?? null,
                        "hubungan" => $items['hubungan'] ?? null,
                        "nama_keluarga" => $items['nama_keluarga'] ?? null,
                        "status_hidup" => $items['status_hidup'] ?? null,
                        "pendidikan_terakhir" => KategoriPendidikan::where('id', $items['pendidikan_terakhir'])->first() ?? null,
                        "tempat_lahir" => $items['tempat_lahir'] ?? null,
                        "tgl_lahir" => $items['tgl_lahir'] ?? null,
                        "agama" => KategoriAgama::where('id', $items['kategori_agama_id'])->first() ?? null,
                        "goldar" => KategoriDarah::where('id', $items['kategori_darah_id'])->first() ?? null,
                        "jenis_kelamin" => $items['jenis_kelamin'] ?? null,
                        "kategori_agama_id" => KategoriAgama::where('id', $items['kategori_agama_id'])->first() ?? null,
                        "kategori_darah_id" => KategoriDarah::where('id', $items['kategori_darah_id'])->first() ?? null,
                        "no_rm" => $items['no_rm'] ?? null,
                        "pekerjaan" => $items['pekerjaan'] ?? null,
                        "no_hp" => $items['no_hp'] ?? null,
                        "email" => $items['email'] ?? null,
                        "is_bpjs" => $items['is_bpjs'] ?? null,
                        "id" => $items['id'] ?? null
                    ];
                });
            }
        }else {
            $originaldata = $item->original_data;
            $updateddata = $item->updated_data;
        }
        return [
            "id" => $item->id,
            "data_karyawan_id" => $item->data_karyawan_id,
            "jenis_perubahan" => $item->jenis_perubahan,
            "kolom" => $item->kolom,
            "original_data" => $originaldata,
            "updated_data" => $updateddata,
            "status_perubahan_id" => $item->status_perubahan_id,
            "verifikator_1" => $item->verifikator_1,
            "alasan" => $item->alasan,
            "created_at" => $item->created_at,
            "updated_at" => $item->updated_data
        ];
    });

    return response()->json(new DataResource(Response::HTTP_OK, 'Riwayat perubahan ditemukan', $formattedData), Response::HTTP_OK);
  }

  public function getalldiklat()
  {
    try {
        $today = now()->format('Y-m-d'); // Format tanggal hari ini

        $diklat = Diklat::where('kategori_diklat_id', 1)->where('status_diklat_id', 6)
                    // Data baru tersimpan Y-m-d H:i:s, data lama d-m-Y
                    ->whereRaw("(CASE WHEN SUBSTR(tgl_mulai, 5, 1) = '-' THEN SUBSTR(tgl_mulai, 1, 10) ELSE STR_TO_DATE(tgl_mulai, '%d-%m-%Y') END) >= ?", [$today])
                    ->with('image')
                    ->get();

        // return response()->json(new DataResource(Response::HTTP_OK, 'List diklat berhasil didapatkan', $diklat->toSql()), Response::HTTP_OK);
        // return response()->json(new DataResource(Response::HTTP_OK, 'List diklat berhasil didapatkan', $diklat->toSql()->get()), Response::HTTP_OK);
        if($diklat->isEmpty()) {
            return response()->json(new WithoutDataResource(Response::HTTP_NOT_FOUND, 'List diklat tidak ditemukan'), Response::HTTP_NOT_FOUND);
        }

        $diklat->map(function($item){
            if($item->gambar != null){
                $item->path = config('storage_server.public_url') . $item->image->path;
                $item->ext = StorageFileHelper::getExtensionFromMimeType($item->ext);
                unset($item->image);
            }
        });


        return response()->json(new DataResource(Response::HTTP_OK, 'List diklat berhasil didapatkan', $diklat), Response::HTTP_OK);
    } catch (\Exception $e) {
        return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage() . ' ' . $e->getLine()), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }

  public function exportslip()
  {
    $user = User::where('id', Auth::user()->id)->first();
    $data = DataKaryawan::where('user_id', $user->id)->with('unitkerja', 'kelompok_gaji', 'ptkp', 'jabatan', 'statusKaryawan')->first();
    $datagaji = Penggajian::where('data_karyawan_id', $data->id)->with('detail_gajis')->first();
    $pdf = Pdf::loadView('slipgaji', ['data' => $data, 'user' => $user, 'gaji' => $datagaji])->setPaper('a4', 'portrait');
    // return $pdf->stream('contoh-pdf.pdf');

    $response = new WithoutDataResource(Response::HTTP_OK, 'Berhasil download slip gaji');
    return response()->json($response, Response::HTTP_OK)->withHeaders([
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="slipgaji.pdf"'
    ])->setContent($pdf->stream('slipgaji.pdf'));
  }

  public function readnotifiaksi(Request $request)
  {
    try {
        // $notifikasi = json_decode($request->notifikasi_id);
        // if (is_string($request->notifikasi_id)) {
        //     $notifikasi_id = explode(',', $request->notifikasi_id); // Ubah string menjadi array
        // }
        $notifikasi = Notifikasi::whereIn('id', json_decode($request->notifikasi_id))->where('user_id', Auth::user()->id)->update(['is_read' => 1]);
        // $notifikasi = Notifikasi::whereIn('id', json_decode($request->notifikasi_id))->whereJsonContains('user_id', Auth::user()->id)->update(['is_read' => 1]);
        // $notifikasi->is_read = 1;
        // $notifikasi->save();
        return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Notifkasi berhasil dibaca'), Response::HTTP_OK);
    } catch (\Exception $e) {
        return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage()), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }


  public function getallpendidikan()
  {
    $kategori_pendidikan = KategoriPendidikan::all();
    if ($kategori_pendidikan->isEmpty()) {
      return response()->json([
        'status' => Response::HTTP_NOT_FOUND,
        'message' => 'Data pendidikan tidak ditemukan.',
      ], Response::HTTP_NOT_FOUND);
    }

    return response()->json([
      'status' => Response::HTTP_OK,
      'message' => 'Retrieving all pendidikan for dropdown',
      'data' => $kategori_pendidikan
    ], Response::HTTP_OK);
  }

  public function destroyreadnotif()
  {
    try {
        $notif = Notifikasi::where('user_id', Auth::user()->id)->where('is_read', 1)->get();

        if($notif->isEmpty()) {
            return response()->json(new WithoutDataResource(Response::HTTP_BAD_REQUEST, 'Notifikasi tidak ditemukan'), Response::HTTP_BAD_REQUEST);
        }

        Notifikasi::where('user_id', Auth::user()->id)->where('is_read', 1)->delete();

        return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Notifkasi berhasil dihapus'), Response::HTTP_OK);
    } catch (\Exception $e) {
        return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Something wrong'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }
  }


  public function countnotif()
  {
    $notif = Notifikasi::where('user_id', Auth::user()->id)->where('is_read', 0)->count();
    $mappingData = [
        'inbox' => $notif,
    ];
    return response()->json(new DataResource(Response::HTTP_OK, 'Notifkasi berhasil dihapus', $mappingData), Response::HTTP_OK);
  }

  public function getofficeloc()
  {
    try {
        $officeloc = LokasiKantor::where('id', 1)->first();
        return response()->json(new DataResource(Response::HTTP_OK, 'Data kantor berhasil didapatkan', $officeloc), Response::HTTP_OK);
    } catch (\Exception $e) {
        return response()->json(new WithoutDataResource(Response::HTTP_INTERNAL_SERVER_ERROR, 'Internal Server Erorr'), Response::HTTP_INTERNAL_SERVER_ERROR);
    }

  }
}
