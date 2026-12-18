<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel AI. Ditulis oleh Python AI Service (FastAPI) dan dibaca Laravel.
 * Setiap hasil menyimpan versi model, rentang data, hash data, dan seed
 * agar prediksi dapat direproduksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('job_uuid', 40)->unique();
            $t->enum('type', ['train', 'retrain', 'predict', 'compare']);
            $t->enum('status', ['queued', 'running', 'success', 'failed'])->default('queued')->index();
            $t->json('params')->nullable();
            $t->unsignedInteger('total_products')->default(0);
            $t->unsignedInteger('processed_products')->default(0);
            $t->text('message')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_model_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_job_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            // moving_average, exp_smoothing, random_forest, xgboost, lstm
            $t->string('model_type', 30);
            $t->string('model_version', 40);
            $t->date('train_start');
            $t->date('train_end');
            $t->date('test_start')->nullable();
            $t->date('test_end')->nullable();
            $t->unsignedInteger('n_observations');
            $t->decimal('mae', 14, 4)->nullable();
            $t->decimal('rmse', 14, 4)->nullable();
            $t->decimal('mape', 10, 4)->nullable();   // dihitung hanya pada hari dengan aktual > 0
            $t->decimal('smape', 10, 4)->nullable();  // pelengkap MAPE untuk nilai nol
            $t->boolean('is_selected')->default(false)->index(); // model terbaik untuk produk ini
            $t->string('status', 20)->default('ok');  // ok / skipped / failed
            $t->string('status_message')->nullable();
            $t->json('params')->nullable();
            $t->string('data_hash', 64)->nullable();
            $t->unsignedInteger('random_seed')->nullable();
            $t->string('artifact_path')->nullable();  // file model tersimpan
            $t->json('test_actual')->nullable();      // aktual vs prediksi periode uji (grafik)
            $t->json('test_predicted')->nullable();
            $t->timestamps();
            $t->index(['product_id', 'created_at']);
        });

        Schema::create('ai_forecasts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_job_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ai_model_run_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('model_type', 30);
            $t->date('forecast_date');
            $t->decimal('predicted_qty', 14, 3);
            $t->decimal('lower_qty', 14, 3)->nullable();
            $t->decimal('upper_qty', 14, 3)->nullable();
            $t->timestamp('generated_at');
            $t->index(['product_id', 'generated_at']);
            $t->index(['product_id', 'forecast_date']);
        });

        Schema::create('ai_recommendations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_job_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('model_type', 30);
            $t->timestamp('generated_at')->index();
            $t->decimal('forecast_7d', 14, 3)->default(0);
            $t->decimal('forecast_14d', 14, 3)->default(0);
            $t->decimal('forecast_30d', 14, 3)->default(0);
            $t->decimal('avg_daily_demand', 14, 4)->default(0);
            $t->decimal('demand_std', 14, 4)->default(0);
            $t->unsignedSmallInteger('lead_time_days');
            $t->unsignedSmallInteger('review_period_days');
            $t->decimal('safety_stock', 14, 3)->default(0);
            $t->decimal('reorder_point', 14, 3)->default(0);
            $t->decimal('stock_on_hand', 14, 3)->default(0);
            $t->decimal('on_order_qty', 14, 3)->default(0);   // PO disetujui belum diterima
            $t->decimal('recommended_qty', 14, 3)->default(0);
            $t->decimal('days_of_cover', 10, 2)->nullable();
            $t->string('movement_class', 20)->nullable();    // fast / medium / slow / dead
            $t->string('trend', 20)->nullable();             // up / flat / down
            $t->decimal('trend_pct', 10, 2)->nullable();
            $t->boolean('stockout_risk')->default(false);
            $t->boolean('overstock')->default(false);
            $t->string('data_quality', 20)->default('ok');   // ok / limited / insufficient
            $t->text('explanation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_recommendations');
        Schema::dropIfExists('ai_forecasts');
        Schema::dropIfExists('ai_model_runs');
        Schema::dropIfExists('ai_jobs');
    }
};
