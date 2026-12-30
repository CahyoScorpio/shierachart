<?php

namespace App\Livewire;

use App\Models\Income;
use App\Services\BudgetService;
use App\Services\IncomeService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Pemasukan')]
class Pemasukan extends Component
{
    public string $month;

    public $salary = 0;

    public $payday = 1;

    /** @var array{name: string, amount: mixed, kind: string, received_on: string, note: string} */
    public array $form = [];

    public function mount(IncomeService $incomes): void
    {
        $this->month = BudgetService::monthKey();
        $this->salary = $incomes->salary();
        $this->payday = $incomes->payday();
        $this->resetForm();
    }

    public function saveSalary(IncomeService $incomes): void
    {
        $this->validate([
            'salary' => 'required|integer|min:0',
            'payday' => 'required|integer|min:1|max:28',
        ]);

        $incomes->setSalary((int) $this->salary, (int) $this->payday);
        $this->dispatch('toast', message: 'Gaji bulanan disimpan.');
    }

    public function addIncome(): void
    {
        $this->validate([
            'form.name' => 'required|string|max:100',
            'form.amount' => 'required|integer|min:1',
            'form.kind' => ['required', Rule::in(array_keys(Income::KINDS))],
            'form.received_on' => 'required|date',
            'form.note' => 'nullable|string|max:255',
        ], attributes: [
            'form.name' => 'nama',
            'form.amount' => 'jumlah',
            'form.kind' => 'jenis',
            'form.received_on' => 'tanggal',
        ]);

        $income = Income::create([
            'name' => trim($this->form['name']),
            'amount' => (int) $this->form['amount'],
            'kind' => $this->form['kind'],
            'received_on' => $this->form['received_on'],
            'note' => trim($this->form['note']) ?: null,
        ]);

        $this->month = BudgetService::monthKey($income->received_on);
        $this->resetForm();
        $this->dispatch('toast', message: 'Pemasukan dicatat.');
    }

    public function deleteIncome(int $id): void
    {
        Income::whereKey($id)->delete();
        $this->dispatch('toast', message: 'Catatan dihapus.');
    }

    public function shiftMonth(int $by): void
    {
        $this->month = BudgetService::monthKey(BudgetService::monthStart($this->month)->addMonths($by));
    }

    public function render(IncomeService $incomes)
    {
        return view('livewire.pemasukan', [
            'coverage' => $incomes->coverage($this->month),
            'entries' => $incomes->inMonth($this->month),
            'history' => $incomes->history(6),
            'isCurrentMonth' => $this->month === BudgetService::monthKey(),
        ]);
    }

    private function resetForm(): void
    {
        $this->form = ['name' => '', 'amount' => '', 'kind' => 'sampingan', 'received_on' => now()->toDateString(), 'note' => ''];
        $this->resetValidation();
    }
}
