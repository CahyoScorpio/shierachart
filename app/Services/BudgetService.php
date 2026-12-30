<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\FixedExpense;
use App\Models\Purchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetService
{
    public static function monthKey(?Carbon $date = null): string
    {
        return ($date ?? now())->format('Y-m');
    }

    public static function monthStart(string $month): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
    }

    /**
     * Ambil anggaran bulan tertentu. Kalau belum ada, dibuat dengan menyalin total bulan
     * sebelumnya (atau default) dan snapshot biaya tetap yang aktif.
     */
    public function forMonth(string $month): Budget
    {
        $existing = Budget::where('month', $month)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($month) {
            $previous = Budget::where('month', '<', $month)->orderByDesc('month')->first();

            $budget = Budget::create([
                'month' => $month,
                'total_amount' => $previous?->total_amount ?? config('belanja.default_budget'),
            ]);

            foreach (FixedExpense::where('active', true)->get() as $expense) {
                $budget->fixedExpenses()->create([
                    'fixed_expense_id' => $expense->id,
                    'name' => $expense->name,
                    'amount' => $expense->amount,
                ]);
            }

            return $budget;
        });
    }

    public function setTotal(string $month, int $amount): Budget
    {
        $budget = $this->forMonth($month);
        $budget->update(['total_amount' => max(0, $amount)]);

        return $budget;
    }

    /**
     * Terapkan perubahan master biaya tetap ke bulan ini dan bulan-bulan berikutnya
     * yang sudah dibuat. Bulan lalu tidak disentuh.
     */
    public function syncFixedExpensesFrom(string $fromMonth): void
    {
        $active = FixedExpense::where('active', true)->get()->keyBy('id');

        Budget::where('month', '>=', $fromMonth)->get()->each(function (Budget $budget) use ($active) {
            $budget->fixedExpenses()
                ->whereNotNull('fixed_expense_id')
                ->whereNotIn('fixed_expense_id', $active->keys())
                ->delete();

            foreach ($active as $expense) {
                $budget->fixedExpenses()->updateOrCreate(
                    ['fixed_expense_id' => $expense->id],
                    ['name' => $expense->name, 'amount' => $expense->amount],
                );
            }
        });
    }

    public function spentInMonth(string $month): int
    {
        $start = self::monthStart($month);

        return (int) Purchase::whereBetween('purchased_at', [
            $start->toDateString(),
            $start->copy()->endOfMonth()->toDateString(),
        ])->sum('total');
    }

    /**
     * @return array{month:string,total:int,fixed:int,fixed_items:Collection,shopping_budget:int,spent:int,remaining:int,days_left:int,per_day:int,used_pct:float}
     */
    public function summary(string $month, ?Carbon $today = null): array
    {
        $today ??= now();
        $budget = $this->forMonth($month)->load('fixedExpenses');
        $fixed = (int) $budget->fixedExpenses->sum('amount');
        $shopping = max(0, $budget->total_amount - $fixed);
        $spent = $this->spentInMonth($month);
        $remaining = $shopping - $spent;

        $start = self::monthStart($month);
        $end = $start->copy()->endOfMonth();
        if ($today->lt($start)) {
            $daysLeft = $start->daysInMonth;
        } elseif ($today->gt($end)) {
            $daysLeft = 0;
        } else {
            $daysLeft = (int) $today->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        }

        return [
            'month' => $month,
            'total' => $budget->total_amount,
            'fixed' => $fixed,
            'fixed_items' => $budget->fixedExpenses,
            'shopping_budget' => $shopping,
            'spent' => $spent,
            'remaining' => $remaining,
            'days_left' => $daysLeft,
            'per_day' => $daysLeft > 0 ? intdiv(max(0, $remaining), $daysLeft) : 0,
            'used_pct' => $shopping > 0 ? round(min(100, $spent / $shopping * 100), 1) : 0,
        ];
    }
}
