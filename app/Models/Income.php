<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Income extends Model
{
    /** Jenis pemasukan => label. "penggantian" = uang kantor yang mengganti ongkos kerja, bukan pemasukan. */
    public const KINDS = [
        'gaji' => 'Gaji',
        'tunjangan' => 'Tunjangan / honor',
        'sampingan' => 'Sampingan / proyek',
        'penggantian' => 'Penggantian (bensin, tol)',
        'lainnya' => 'Lainnya',
    ];

    /** Jenis yang tidak dihitung sebagai pemasukan untuk menutup kebutuhan rumah. */
    public const NOT_INCOME = ['penggantian'];

    protected $fillable = ['name', 'amount', 'kind', 'received_on', 'note'];

    protected $casts = ['amount' => 'integer', 'received_on' => 'date'];

    public function countsAsIncome(): bool
    {
        return ! in_array($this->kind, self::NOT_INCOME, true);
    }
}
