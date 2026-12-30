<?php

namespace Tests\Feature;

use App\Livewire\Pemasukan;
use App\Models\Income;
use App\Services\IncomeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class IncomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-12-03 09:00:00');
    }

    public function test_salary_is_recorded_once_after_payday(): void
    {
        $incomes = app(IncomeService::class);
        $incomes->setSalary(4_000_000, 1);

        $incomes->coverage('2026-12');
        $incomes->coverage('2026-12');

        $this->assertSame(1, Income::where('kind', 'gaji')->count());
        $this->assertSame('2026-12-01', Income::first()->received_on->toDateString());
    }

    public function test_salary_is_not_recorded_before_payday_or_backdated(): void
    {
        $incomes = app(IncomeService::class);
        $incomes->setSalary(4_000_000, 25);

        $incomes->coverage('2026-12');
        $incomes->history(6);

        $this->assertSame(0, Income::count());
    }

    public function test_reimbursement_does_not_count_toward_covering_the_house(): void
    {
        $incomes = app(IncomeService::class);
        $incomes->setSalary(4_000_000, 1);
        Income::create(['name' => 'Bensin & tol', 'amount' => 800_000, 'kind' => 'penggantian', 'received_on' => '2026-12-02']);

        $coverage = $incomes->coverage('2026-12');

        $this->assertSame(4_000_000, $coverage['income']);
        $this->assertSame(800_000, $coverage['reimbursed']);
        $this->assertSame(max(0, $coverage['needs'] - 4_000_000), $coverage['gap']);
    }

    public function test_side_income_closes_the_gap(): void
    {
        $incomes = app(IncomeService::class);
        $needs = $incomes->coverage('2026-12')['needs'];

        Income::create(['name' => 'Proyek', 'amount' => $needs + 100_000, 'kind' => 'sampingan', 'received_on' => '2026-12-02']);
        $coverage = $incomes->coverage('2026-12');

        $this->assertSame(0, $coverage['gap']);
        $this->assertSame(100_000, $coverage['surplus']);
        $this->assertSame(100, $coverage['covered_pct']);
    }

    public function test_income_form_validates_and_saves(): void
    {
        Livewire::test(Pemasukan::class)
            ->set('form.name', '')
            ->set('form.amount', '')
            ->call('addIncome')
            ->assertHasErrors(['form.name', 'form.amount'])
            ->set('form.name', 'Honor narasumber')
            ->set('form.amount', 750000)
            ->set('form.kind', 'tunjangan')
            ->set('form.received_on', '2026-12-02')
            ->call('addIncome')
            ->assertHasNoErrors()
            ->assertSee('Honor narasumber');

        $this->assertDatabaseHas('incomes', ['name' => 'Honor narasumber', 'amount' => 750000, 'kind' => 'tunjangan']);
    }

    public function test_pages_render(): void
    {
        $this->get('/pemasukan')->assertOk()->assertSee('Catat pemasukan');
        $this->get('/')->assertOk()->assertSee('Kebutuhan rumah ditutup');
    }
}
