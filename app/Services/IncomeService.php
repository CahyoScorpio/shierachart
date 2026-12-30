<?php

namespace App\Services;

use App\Models\Income;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pemasukan pribadi dan seberapa jauh pemasukan itu menutup kebutuhan rumah.
 * Gaji bulanan diatur sekali (nominal + tanggal gajian) lalu dicatat otomatis tiap bulan
 * saat tanggal gajian lewat; penggantian bensin/tol dicatat terpisah dan tidak dihitung pemasukan.
 */
class IncomeService
{
    public const SALARY_KEY = 'gaji_bulanan';

    public const PAYDAY_KEY = 'tanggal_gajian';

    /** Bulan pertama gaji diatur; gaji tidak dicatat mundur sebelum bulan ini. */
    public const START_KEY = 'pemasukan_mulai';

    public function __construct(private BudgetService $budgets) {}

    public function salary(): int
    {
        return (int) Setting::get(self::SALARY_KEY, '0');
    }

    public function payday(): int
    {
        return max(1, min(28, (int) Setting::get(self::PAYDAY_KEY, '1')));
    }

    public function setSalary(int $amount, int $payday): void
    {
        Setting::put(self::SALARY_KEY, (string) max(0, $amount));
        Setting::put(self::PAYDAY_KEY, (string) max(1, min(28, $payday)));

        if (Setting::get(self::START_KEY) === null) {
            Setting::put(self::START_KEY, BudgetService::monthKey());
        }
    }

    /**
     * Catat gaji bulan itu kalau tanggal gajian sudah lewat dan belum ada catatan gaji.
     * Catatan yang sudah ada (termasuk yang diubah manual) tidak disentuh.
     */
    public function ensureSalary(string $month, ?Carbon $today = null): void
    {
        $today ??= now();
        $salary = $this->salary();
        $startMonth = Setting::get(self::START_KEY);
        if ($salary <= 0 || $startMonth === null || $month < $startMonth) {
            return;
        }

        $payDate = BudgetService::monthStart($month)->day($this->payday());
        if ($today->copy()->startOfDay()->lt($payDate)) {
            return;
        }

        if ($this->inMonth($month)->contains('kind', 'gaji')) {
            return;
        }

        Income::create([
            'name' => 'Gaji '.bulan($month),
            'amount' => $salary,
            'kind' => 'gaji',
            'received_on' => $payDate->toDateString(),
        ]);
    }

    /** @return Collection<int, Income> */
    public function inMonth(string $month): Collection
    {
        $start = BudgetService::monthStart($month);

        return Income::whereBetween('received_on', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->orderBy('received_on')->orderBy('id')->get();
    }

    /**
     * Ringkasan "rumah ketutup": kebutuhan rumah bulan itu dibanding pemasukan sendiri.
     * Kebutuhan = anggaran bulan itu, atau biaya tetap + belanja tercatat bila itu lebih besar.
     */
    public function coverage(string $month, ?Carbon $today = null): array
    {
        $this->ensureSalary($month, $today);

        $summary = $this->budgets->summary($month, $today);
        $needs = max($summary['total'], $summary['fixed'] + $summary['spent']);

        $incomes = $this->inMonth($month);
        $income = (int) $incomes->filter->countsAsIncome()->sum('amount');
        $reimbursed = (int) $incomes->reject->countsAsIncome()->sum('amount');

        return [
            'month' => $month,
            'needs' => $needs,
            'fixed' => $summary['fixed'],
            'spent' => $summary['spent'],
            'budget' => $summary['total'],
            'income' => $income,
            'reimbursed' => $reimbursed,
            'gap' => max(0, $needs - $income),
            'surplus' => max(0, $income - $needs),
            'covered_pct' => $needs > 0 ? (int) min(100, floor($income / $needs * 100)) : 100,
        ];
    }

    /**
     * Riwayat beberapa bulan terakhir (terlama dulu), hanya sejak pemasukan mulai dicatat
     * supaya bulan sebelum aplikasi dipakai tidak tampil seolah "kurang".
     */
    public function history(int $months = 6, ?Carbon $today = null): array
    {
        $today ??= now();
        $current = BudgetService::monthKey($today);
        $firstIncome = Income::min('received_on');
        $startMonth = collect([Setting::get(self::START_KEY), $firstIncome ? substr((string) $firstIncome, 0, 7) : null])
            ->filter()->min() ?? $current;

        return collect(range($months - 1, 0))
            ->map(fn (int $back) => BudgetService::monthKey($today->copy()->startOfMonth()->subMonths($back)))
            ->filter(fn (string $month) => $month >= $startMonth)
            ->map(fn (string $month) => $this->coverage($month, $today))
            ->values()
            ->all();
    }
}
