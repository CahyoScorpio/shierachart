<?php

namespace Tests\Feature;

use App\Livewire\CatatBelanja;
use App\Models\Product;
use App\Models\SavingsAllocation;
use App\Models\SavingsGoal;
use App\Models\StockEvent;
use App\Models\Store;
use App\Models\StorePrice;
use App\Services\BudgetService;
use App\Services\ConsumptionService;
use App\Services\NextMonthPlanner;
use App\Services\PurchaseRecorder;
use App\Services\SavingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SavingsAndPlannerTest extends TestCase
{
    use RefreshDatabase;

    private Product $beras;

    private Store $superindo;

    private Store $grosir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->beras = Product::where('name', 'Beras 5 kg')->first();
        $this->superindo = Store::where('name', 'Superindo')->first();
        $this->grosir = Store::where('name', 'Grosir Lokal')->first();

        // Beras: 1 karung tiap 15 hari di Superindo @75.000 → butuh 2 karung/bulan
        $recorder = app(PurchaseRecorder::class);
        foreach (['2026-10-10', '2026-10-25', '2026-11-09'] as $date) {
            $recorder->record($this->superindo->id, $date, [
                ['product_id' => $this->beras->id, 'qty' => 1, 'unit_price' => 75_000],
            ]);
        }
        StockEvent::create(['product_id' => $this->beras->id, 'occurred_at' => '2026-11-24']);
    }

    private function priceAt(Store $store, int $price): void
    {
        StorePrice::create([
            'product_id' => $this->beras->id, 'store_id' => $store->id, 'price' => $price,
            'source' => 'manual', 'observed_at' => now(),
        ]);
    }

    public function test_consumption_rate_from_purchase_cycles(): void
    {
        $usage = app(ConsumptionService::class)->forProduct($this->beras);

        $this->assertEqualsWithDelta(2.0, $usage['monthly_need'], 0.01);
        $this->assertSame(15.0, $usage['cycle_days']);
        $this->assertTrue($usage['is_out']);
    }

    public function test_beras_cheaper_at_other_store_saves_per_unit_and_per_month(): void
    {
        $this->priceAt($this->grosir, 68_000);

        $savings = app(SavingsService::class);
        $this->assertSame(75_000, $savings->referencePrice($this->beras));

        $opp = $savings->opportunities()->firstWhere('product.id', $this->beras->id);
        $this->assertSame(7_000, $opp['saving_per_unit']);
        $this->assertSame(14_000, $opp['saving_per_month']);
        $this->assertSame('Grosir Lokal', $opp['best']['store']->name);
    }

    public function test_purchase_at_cheaper_price_records_realized_saving(): void
    {
        $purchase = app(PurchaseRecorder::class)->record($this->grosir->id, '2026-11-24', [
            ['product_id' => $this->beras->id, 'qty' => 2, 'unit_price' => 68_000],
        ]);

        $this->assertSame(14_000, $purchase->items->first()->saved_amount);
        $this->assertSame(14_000, app(SavingsService::class)->realizedInMonth('2026-11'));
    }

    public function test_plan_stays_within_budget_and_picks_cheapest_store(): void
    {
        $this->priceAt($this->superindo, 75_000);
        $this->priceAt($this->grosir, 68_000);

        $plan = app(NextMonthPlanner::class)->plan('2026-12');

        $this->assertLessThanOrEqual($plan['shopping_budget'], $plan['grand_total']);
        $item = $plan['groups']->flatMap->items->firstWhere('product.id', $this->beras->id);
        $this->assertSame($this->grosir->id, $item['store_id']);
        $this->assertSame(2.0, $item['planned_qty']);
        $this->assertSame(14_000, $plan['saving_vs_reference']);
    }

    public function test_far_store_is_skipped_when_trip_cost_exceeds_saving(): void
    {
        // Barang lain tetap dibeli di Superindo, jadi Superindo tetap dikunjungi
        $gula = Product::where('name', 'Gula pasir 1 kg')->first();
        app(PurchaseRecorder::class)->record($this->superindo->id, '2026-11-01', [['product_id' => $gula->id, 'qty' => 1, 'unit_price' => 18_000]]);
        app(PurchaseRecorder::class)->record($this->superindo->id, '2026-11-21', [['product_id' => $gula->id, 'qty' => 1, 'unit_price' => 18_000]]);

        $this->priceAt($this->superindo, 75_000);
        $this->priceAt($this->grosir, 68_000);   // hemat 14.000/bulan
        $this->grosir->update(['trip_cost' => 20_000]); // ongkos lebih besar dari hemat

        $plan = app(NextMonthPlanner::class)->plan('2026-12');
        $item = $plan['groups']->flatMap->items->firstWhere('product.id', $this->beras->id);

        $this->assertSame($this->superindo->id, $item['store_id']);
        $this->assertFalse($plan['groups']->contains(fn ($g) => $g['store']->id === $this->grosir->id));
    }

    public function test_budget_override_changes_plan_and_cuts_items_when_too_small(): void
    {
        $this->priceAt($this->grosir, 68_000);
        app(BudgetService::class)->forMonth('2026-12');

        // Anggaran 570.000 − biaya tetap 500.000 = 70.000 → cuma muat 1 dari 2 karung
        $plan = app(NextMonthPlanner::class)->plan('2026-12', 570_000);

        $this->assertSame(70_000, $plan['shopping_budget']);
        $item = $plan['groups']->flatMap->items->firstWhere('product.id', $this->beras->id);
        $this->assertSame(1.0, $item['planned_qty']);
        $this->assertTrue($item['partial']);
        $this->assertSame(1.0, $plan['skipped']->first()['missing_qty']);
        // Anggaran tersimpan tidak berubah karena hanya simulasi
        $this->assertSame(5_000_000, app(BudgetService::class)->forMonth('2026-12')->total_amount);
    }

    public function test_need_rounding(): void
    {
        $this->assertSame(2.0, NextMonthPlanner::roundNeed(2.07));
        $this->assertSame(3.0, NextMonthPlanner::roundNeed(2.4));
        $this->assertSame(1.0, NextMonthPlanner::roundNeed(0.5));
        $this->assertSame(0.0, NextMonthPlanner::roundNeed(0.1));
    }

    public function test_outside_deposit_fills_goal_without_using_up_shopping_savings(): void
    {
        $darurat = SavingsGoal::where('name', 'Dana darurat')->sole();
        SavingsAllocation::create([
            'month' => '2026-12', 'savings_goal_id' => $darurat->id, 'amount' => 500_000,
            'source' => SavingsAllocation::SOURCE_SETORAN, 'note' => 'Saldo awal',
        ]);
        SavingsAllocation::create(['month' => '2026-12', 'savings_goal_id' => $darurat->id, 'amount' => 20_000]);

        $this->assertSame(20_000, app(SavingsService::class)->allocatedInMonth('2026-12'));
        $this->assertSame(520_000, (int) SavingsGoal::withSum('allocations', 'amount')->find($darurat->id)->allocations_sum_amount);
    }

    public function test_deleting_a_purchase_also_removes_the_prices_taken_from_its_receipt(): void
    {
        $gula = Product::where('name', 'Gula pasir 1 kg')->sole();
        $recorder = app(PurchaseRecorder::class);
        $keep = $recorder->record($this->superindo->id, '2026-12-01', [['product_id' => $gula->id, 'qty' => 1, 'unit_price' => 17_000]]);
        $wrong = $recorder->record($this->superindo->id, '2026-12-02', [
            ['product_id' => $gula->id, 'qty' => 1, 'unit_price' => 1_700],
            ['product_id' => $gula->id, 'qty' => 1, 'unit_price' => 1_700],
        ]);

        Livewire::test(CatatBelanja::class)->call('deletePurchase', $wrong->id);

        $this->assertModelMissing($wrong);
        $this->assertModelExists($keep);
        $this->assertSame([17_000], StorePrice::where('product_id', $gula->id)->where('source', 'struk')->pluck('price')->all());
    }
}
