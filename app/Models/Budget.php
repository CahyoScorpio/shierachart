<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Budget extends Model
{
    protected $fillable = ['month', 'total_amount'];

    protected $casts = ['total_amount' => 'integer'];

    public function fixedExpenses(): HasMany
    {
        return $this->hasMany(BudgetFixedExpense::class);
    }
}
