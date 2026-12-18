<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_login_page_shows_store_branding(): void
    {
        $this->setting(['store_name' => 'Toko Berkah Jaya', 'app_name' => 'KASIR BERKAH']);
        $this->get('/login')->assertOk()->assertSee('Toko Berkah Jaya')->assertSee('KASIR BERKAH');
    }

    public function test_user_can_login_and_is_audited(): void
    {
        $this->post('/login', ['username' => 'manajer', 'password' => 'password123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user('manajer'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $this->user('manajer')->id]);
    }

    public function test_password_is_hashed(): void
    {
        $this->assertNotSame('password123', $this->user('admin')->getAuthPassword());
        $this->assertTrue(password_verify('password123', $this->user('admin')->getAuthPassword()));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'salah'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login_failed']);
    }

    public function test_login_attempts_are_limited(): void
    {
        $this->setting(['max_login_attempts' => '3']);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['username' => 'admin', 'password' => 'salah']);
        }
        $this->post('/login', ['username' => 'admin', 'password' => 'password123'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak', session('errors')->first('username'));
    }

    public function test_inactive_user_cannot_login_and_is_kicked_out(): void
    {
        $u = $this->user('kasir2');
        $u->update(['is_active' => false]);
        $this->post('/login', ['username' => 'kasir2', 'password' => 'password123'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $u->update(['is_active' => true]);
        $this->actingAs($u)->get('/dashboard')->assertOk();
        $u->update(['is_active' => false]);
        $this->actingAs($u->fresh())->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_logout_is_audited_and_requires_csrf_route(): void
    {
        $u = $this->user('kasir1');
        $this->actingAs($u)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'logout')->where('user_id', $u->id)->exists());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/pos')->assertRedirect(route('login'));
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
