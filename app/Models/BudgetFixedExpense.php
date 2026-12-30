<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetFixedExpense extends Model
{
    protected $fillable = ['budget_id', 'fixed_expense_id', 'name', 'amount'];

    protected $casts = ['amount' => 'integer'];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }
}
