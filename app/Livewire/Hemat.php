<?php

namespace App\Livewire;

use App\Models\SavingsAllocation;
use App\Models\SavingsGoal;
use App\Services\BudgetService;
use App\Services\SavingsService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Penghematan')]
class Hemat extends Component
{
    public string $month;

    public $goalId = '';

    public $amount = '';

    public string $note = '';

    public function mount(): void
    {
        $this->month = BudgetService::monthKey();
        $this->goalId = (string) (SavingsGoal::orderBy('id')->value('id') ?? '');
    }

    public function allocate(SavingsService $savings): void
    {
        $max = $savings->unallocatedInMonth($this->month);
        $this->validate([
            'goalId' => 'required|exists:savings_goals,id',
            'amount' => "required|integer|min:1000|max:{$max}",
            'note' => 'nullable|string|max:255',
        ], ['amount.max' => 'Maksimal '.rp($max).' (hemat yang belum dialokasikan).']);

        SavingsAllocation::create([
            'month' => $this->month,
            'savings_goal_id' => $this->goalId,
            'amount' => (int) $this->amount,
            'note' => $this->note ?: null,
        ]);
        $this->reset('amount', 'note');
        $this->dispatch('toast', message: 'Hemat dialokasikan.');
    }

    public function deleteAllocation(int $id): void
    {
        SavingsAllocation::whereKey($id)->delete();
    }

    public function render(SavingsService $savings)
    {
        $history = $savings->monthlyHistory(6);

        return view('livewire.hemat', [
            'realized' => $savings->realizedInMonth($this->month),
            'allocated' => $savings->allocatedInMonth($this->month),
            'unallocated' => $savings->unallocatedInMonth($this->month),
            'opportunities' => $savings->opportunities(),
            'history' => $history,
            'historyMax' => max(1, $history->max(fn ($h) => abs($h['saved']))),
            'goals' => SavingsGoal::orderBy('id')->get(),
            'allocations' => SavingsAllocation::with('goal')->where('month', $this->month)->latest()->get(),
            'goalTotals' => SavingsGoal::withSum('allocations', 'amount')->get(),
        ]);
    }
}
