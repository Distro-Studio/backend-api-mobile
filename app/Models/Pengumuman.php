<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pengumuman extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $table = 'pengumumans';

    /** Pengumuman yang sedang tayang untuk karyawan ini, termasuk pada hari terakhirnya. */
    public function scopeUntukUser($query, int $userId)
    {
        $hariIni = now()->format('Y-m-d');

        return $query->where('tgl_mulai', '<=', $hariIni)->where('tgl_berakhir', '>=', $hariIni)
            ->where(fn($q) => $q->where('tipe', 'terbuka')->orWhereJsonContains('user_id', $userId));
    }
}
