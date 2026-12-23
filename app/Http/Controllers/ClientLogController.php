<?php

namespace App\Http\Controllers;

use App\Http\Resources\WithoutDataResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Mencatat error frontend mobile supaya layar putih di HP karyawan bisa dilacak. */
class ClientLogController extends Controller
{
  public function store(Request $request)
  {
    $data = $request->validate([
      'message' => 'required|string|max:1000',
      'stack' => 'nullable|string|max:5000',
      'url' => 'nullable|string|max:500',
      'versi_aplikasi' => 'nullable|string|max:50',
    ]);

    Log::channel('client')->error($data['message'], [
      'user_id' => $request->user('sanctum')?->id,
      'browser' => substr((string) $request->userAgent(), 0, 500),
      'ip' => $request->ip(),
    ] + $data);

    return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Laporan error tersimpan'), Response::HTTP_OK);
  }
}
