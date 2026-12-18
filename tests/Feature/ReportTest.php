<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Services\FinanceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->setting(['tax_enabled' => '1', 'tax_rate' => '11', 'tax_inclusive' => '1']);
        $p = $this->product(['selling_price' => 11100], [[50, now()->addDays(10)->toDateString(), 5000]]);
        $this->openShift($this->user());
        $this->actingAs($this->user())->postJson('/pos/checkout', $this->cart([[$p, 10]], [['cash', 111000]]))->assertOk();
    }

    public function test_every_report_type_renders_and_exports(): void
    {
        $m = $this->user('manajer');
        foreach (ReportController::TYPES as $group => $types) {
            foreach (array_keys($types) as $type) {
                $q = "/reports/{$group}?type={$type}&from=".now()->subDays(7)->toDateString().'&to='.now()->toDateString();
                $this->actingAs($m)->get($q)->assertOk();
                $this->actingAs($m)->get($q.'&export=xlsx')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                $this->actingAs($m)->get($q.'&export=print')->assertOk();
            }
        }
        $this->actingAs($m)->get('/reports/promotions')->assertOk();
        $pdf = $this->actingAs($m)->get('/reports/sales?type=daily&export=pdf');
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_finance_numbers_are_consistent(): void
    {
        $s = app(FinanceCalculator::class)->summary(now()->toDateString(), now()->toDateString());
        $this->assertEquals(111000, $s['total_collected']);
        $this->assertEquals(11000, $s['tax']);            // 111.000 × 11/111
        $this->assertEquals(100000, $s['net_sales']);
        $this->assertEquals(50000, $s['cogs']);
        $this->assertEquals(50000, $s['gross_profit']);
        $this->assertEquals(50.0, $s['gross_margin']);
    }

    public function test_reports_respect_permissions_and_filters(): void
    {
        $this->actingAs($this->user('kasir1'))->get('/reports/sales')->assertForbidden();
        $this->actingAs($this->user('manajer'))->get('/reports/sales?type=daily&category=999999')->assertOk()->assertSee('Tidak ada data');
        $this->actingAs($this->user('manajer'))->get('/reports/inventory?type=expired&days=30')->assertOk()->assertSee('Produk Uji');
    }
}
