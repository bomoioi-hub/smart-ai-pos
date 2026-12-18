<?php

namespace Tests\Feature;

use App\Models\AiJob;
use App\Models\AiRecommendation;
use App\Models\PurchaseRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_offline_ai_service_shows_honest_error_and_no_fake_prediction(): void
    {
        Http::fake(['ai.test/*' => Http::response(null, 500)]);
        $this->actingAs($this->user('manajer'))->get('/ai')->assertOk()->assertSee('Belum ada hasil prediksi')->assertSee('tidak aktif');
        $this->actingAs($this->user('manajer'))->from('/ai')->post('/ai/run/train')->assertSessionHas('error');
        $this->assertSame('failed', AiJob::first()->status);
        $this->assertSame(0, AiRecommendation::count());
    }

    public function test_run_job_sends_token_and_records_job(): void
    {
        Http::fake(['ai.test/jobs' => Http::response(['status' => 'queued'], 200), 'ai.test/health' => Http::response(['status' => 'ok', 'tensorflow' => true, 'xgboost' => true, 'libraries' => []])]);
        $this->actingAs($this->user('manajer'))->postJson('/ai/run/predict')->assertOk();
        Http::assertSent(fn ($r) => $r->url() === 'http://ai.test/jobs' && $r->hasHeader('X-AI-Token', 'test-token') && $r['type'] === 'predict');
        $this->assertSame('queued', AiJob::first()->status);
        // job kedua ditolak selama job pertama berjalan
        $this->actingAs($this->user('manajer'))->postJson('/ai/run/retrain')->assertStatus(422);
    }

    public function test_hosting_mode_never_calls_ai_service_and_shows_imported_results(): void
    {
        config(['smartmart.ai.enabled' => false]);
        Http::fake();
        $this->actingAs($this->user('manajer'))->get('/ai')->assertOk()
            ->assertSee('Mode hosting')->assertDontSee('Train Model')->assertSee('Export Prediction');
        $this->actingAs($this->user('manajer'))->postJson('/ai/run/train')->assertStatus(422);
        $this->actingAs($this->user('manajer'))->get('/ai/product/'.$this->product()->id.'/plot.png')->assertStatus(503);
        $this->assertSame(0, AiJob::count()); // tidak ada job palsu
        Http::assertNothingSent();
    }

    public function test_export_hosting_command_writes_only_ai_tables(): void
    {
        $path = sys_get_temp_dir().'/ai-hasil-test.sql';
        $this->artisan('ai:export-hosting', ['--output' => $path])->assertSuccessful();
        $sql = file_get_contents($path);
        $this->assertStringContainsString('DELETE FROM `ai_forecasts`', $sql);
        $this->assertStringNotContainsString('`products`', $sql);
        $this->assertStringNotContainsString('`users`', $sql);
    }

    public function test_cashier_cannot_run_ai(): void
    {
        $this->actingAs($this->user('kasir1'))->post('/ai/run/train')->assertForbidden();
        $this->actingAs($this->user('pembelian'))->post('/ai/run/train')->assertForbidden(); // pembelian hanya melihat
    }

    public function test_recommendation_becomes_purchase_request_never_automatic_purchase(): void
    {
        $p = $this->product();
        AiRecommendation::create(['product_id' => $p->id, 'model_type' => 'lstm', 'generated_at' => now(), 'lead_time_days' => 3, 'review_period_days' => 7,
            'stock_on_hand' => 100, 'recommended_qty' => 24, 'data_quality' => 'ok', 'avg_daily_demand' => 5]);
        $this->actingAs($this->user('pembelian'))->get('/ai/recommendations')->assertOk()->assertSee($p->name);
        $this->actingAs($this->user('pembelian'))->post('/ai/recommendations/to-request', ['items' => [['product_id' => $p->id, 'qty' => 30, 'ai_qty' => 24, 'selected' => 1]]])->assertRedirect();
        $pr = PurchaseRequest::first();
        $this->assertSame('ai', $pr->source);
        $this->assertSame('draft', $pr->status); // tetap harus diajukan & disetujui
        $this->assertEquals(24, (float) $pr->items()->first()->ai_recommended_qty);
        $this->assertEquals(30, (float) $pr->items()->first()->qty);
        $this->assertSame(0, \App\Models\PurchaseOrder::count());
    }
}
