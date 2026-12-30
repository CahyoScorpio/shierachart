<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsAllocation extends Model
{
    /** Dibagi dari hemat belanja bulan itu. */
    public const SOURCE_HEMAT = 'hemat';

    /** Uang dari luar anggaran yang disimpan di tujuan ini (mis. saldo awal dana darurat). */
    public const SOURCE_SETORAN = 'setoran';

    protected $fillable = ['month', 'savings_goal_id', 'amount', 'source', 'note'];

    protected $casts = ['amount' => 'integer'];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class, 'savings_goal_id');
    }
}
