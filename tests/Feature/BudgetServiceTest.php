<?php

namespace Tests\Feature;

use App\Models\FixedExpense;
use App\Models\Product;
use App\Models\Store;
use App\Services\BudgetService;
use App\Services\PurchaseRecorder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BudgetServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-11-24 10:00:00');
    }

    public function test_shopping_budget_is_total_minus_fixed_expenses(): void
    {
        $summary = app(BudgetService::class)->summary('2026-11');

        $this->assertSame(5_000_000, $summary['total']);
        $this->assertSame(500_000, $summary['fixed']);
        $this->assertSame(4_500_000, $summary['shopping_budget']);
        $this->assertSame(4_500_000, $summary['remaining']);
        $this->assertSame(7, $summary['days_left']);
    }

    public function test_purchases_reduce_remaining(): void
    {
        $store = Store::first();
        $product = Product::first();
        app(PurchaseRecorder::class)->record($store->id, '2026-11-20', [
            ['product_id' => $product->id, 'qty' => 2, 'unit_price' => 50_000],
        ]);

        $summary = app(BudgetService::class)->summary('2026-11');
        $this->assertSame(100_000, $summary['spent']);
        $this->assertSame(4_400_000, $summary['remaining']);
    }

    public function test_adjusting_next_month_does_not_touch_this_month_and_is_copied_forward(): void
    {
        $budgets = app(BudgetService::class);
        $budgets->forMonth('2026-11');
        $budgets->setTotal('2026-12', 6_000_000);

        $this->assertSame(5_000_000, $budgets->summary('2026-11')['total']);
        $this->assertSame(5_500_000, $budgets->summary('2026-12')['shopping_budget']);
        // Januari belum diatur → menyalin Desember
        $this->assertSame(6_000_000, $budgets->forMonth('2027-01')->total_amount);
    }

    public function test_changing_fixed_expense_keeps_past_months(): void
    {
        $budgets = app(BudgetService::class);
        $budgets->forMonth('2026-10');
        $budgets->forMonth('2026-11');

        FixedExpense::where('name', 'Internet')->update(['amount' => 300_000]);
        FixedExpense::create(['name' => 'Air', 'amount' => 100_000]);
        $budgets->syncFixedExpensesFrom('2026-11');

        $this->assertSame(500_000, $budgets->summary('2026-10')['fixed']);
        $this->assertSame(700_000, $budgets->summary('2026-11')['fixed']);
    }
}
