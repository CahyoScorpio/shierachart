<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixedExpense extends Model
{
    protected $fillable = ['name', 'amount', 'active'];

    protected $casts = ['amount' => 'integer', 'active' => 'boolean'];
}
