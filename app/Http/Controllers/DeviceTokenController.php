<?php

namespace App\Http\Controllers;

use App\Http\Resources\WithoutDataResource;
use App\Models\UserDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'device_token' => 'required|string|max:255',
            'platform' => 'nullable|in:web,android,ios,desktop',
            'device_info' => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(new WithoutDataResource(Response::HTTP_NOT_ACCEPTABLE, $validator->messages()), Response::HTTP_NOT_ACCEPTABLE);
        }

        // Satu HP yang dipakai bergantian hanya menerima push milik karyawan yang terakhir login
        UserDeviceToken::where('device_token', $request->device_token)->where('user_id', '!=', Auth::id())->delete();
        UserDeviceToken::updateOrCreate(
            ['user_id' => Auth::id(), 'device_token' => $request->device_token],
            ['platform' => $request->input('platform', 'web'), 'device_info' => $request->device_info]
        );

        return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Perangkat berhasil didaftarkan'), Response::HTTP_OK);
    }

    public function destroy(Request $request)
    {
        UserDeviceToken::where('user_id', Auth::id())->where('device_token', (string) $request->device_token)->delete();

        return response()->json(new WithoutDataResource(Response::HTTP_OK, 'Perangkat berhasil dihapus'), Response::HTTP_OK);
    }
}
