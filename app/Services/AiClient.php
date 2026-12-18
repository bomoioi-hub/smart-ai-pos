<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\AiJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Klien REST ke Python AI Service (FastAPI) yang berjalan lokal. */
class AiClient
{
    protected function http(int $timeout = 10)
    {
        return Http::baseUrl(rtrim((string) config('smartmart.ai.url'), '/'))
            ->withHeaders(['X-AI-Token' => (string) config('smartmart.ai.token')])
            ->acceptJson()->timeout($timeout)->connectTimeout(3);
    }

    /** @return array{online: bool, data?: array, error?: string} */
    public function health(): array
    {
        try {
            $r = $this->http(5)->get('/health');

            return $r->successful() ? ['online' => true, 'data' => $r->json()] : ['online' => false, 'error' => 'HTTP '.$r->status()];
        } catch (\Throwable $e) {
            return ['online' => false, 'error' => 'Layanan AI tidak aktif di '.config('smartmart.ai.url').'. Jalankan ai-service/run-ai.bat.'];
        }
    }

    public function start(string $type, ?int $userId, ?array $productIds = null): AiJob
    {
        if (AiJob::whereIn('status', ['queued', 'running'])->where('created_at', '>=', now()->subHours(3))->exists()) {
            throw new BusinessException('Masih ada proses AI yang berjalan. Tunggu hingga selesai.');
        }
        $job = AiJob::create(['job_uuid' => (string) Str::uuid(), 'type' => $type, 'status' => 'queued', 'user_id' => $userId,
            'params' => ['product_ids' => $productIds]]);
        try {
            $r = $this->http(15)->post('/jobs', ['type' => $type, 'job_uuid' => $job->job_uuid, 'product_ids' => $productIds, 'user_id' => $userId]);
            if (! $r->successful()) {
                throw new \RuntimeException($r->json('detail') ?? 'HTTP '.$r->status());
            }
        } catch (\Throwable $e) {
            $job->update(['status' => 'failed', 'message' => 'Tidak dapat menghubungi layanan AI: '.$e->getMessage(), 'finished_at' => now()]);
            throw new BusinessException('Layanan AI tidak dapat dihubungi. Pastikan ai-service/run-ai.bat sedang berjalan. ('.$e->getMessage().')');
        }

        return $job;
    }

    public function plot(int $productId, int $days = 90): ?string
    {
        try {
            $r = $this->http(30)->get("/plots/product/{$productId}.png", ['days' => $days]);

            return $r->successful() ? $r->body() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
