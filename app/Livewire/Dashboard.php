<?php

namespace App\Livewire;

use App\Models\ScrapeRun;
use App\Models\Store;
use App\Services\BudgetService;
use App\Services\ConsumptionService;
use App\Services\IncomeService;
use App\Services\PriceService;
use App\Services\SavingsService;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Title('Beranda')]
class Dashboard extends Component
{
    public string $month;

    public bool $editingBudget = false;

    #[Validate('required|integer|min:0')]
    public $budgetTotal = 0;

    public function mount(BudgetService $budgets): void
    {
        $this->month = BudgetService::monthKey();
        $this->budgetTotal = $budgets->forMonth($this->month)->total_amount;
    }

    public function saveBudget(BudgetService $budgets): void
    {
        $this->validate();
        $budgets->setTotal($this->month, (int) $this->budgetTotal);
        $this->editingBudget = false;
        $this->dispatch('toast', message: 'Anggaran '.bulan($this->month).' diperbarui.');
    }

    public function render(BudgetService $budgets, ConsumptionService $consumption, SavingsService $savings, PriceService $prices, IncomeService $incomes)
    {
        $failedScrapers = Store::whereNotNull('scraper_key')->where('active', true)->get()
            ->map(fn (Store $s) => [$s, ScrapeRun::where('store_id', $s->id)->latest('ran_at')->first()])
            ->filter(fn ($pair) => $pair[1]?->status === 'failed');

        return view('livewire.dashboard', [
            'summary' => $budgets->summary($this->month),
            'coverage' => $incomes->coverage($this->month),
            'runningOut' => $consumption->runningOutWithin(7),
            'saved' => $savings->realizedInMonth($this->month),
            'potential' => $savings->potentialPerMonth(),
            'promos' => $prices->activePromos(limit: 6),
            'failedScrapers' => $failedScrapers,
        ]);
    }
}
