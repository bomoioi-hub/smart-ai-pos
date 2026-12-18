<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel inti: pengaturan identitas, RBAC (role, permission), pengguna,
 * sesi, cache/job bawaan Laravel, audit log, dan percobaan login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
            $t->text('value')->nullable();
            $t->string('group', 50)->default('general');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('slug', 100)->unique();
            $t->string('description')->nullable();
            $t->boolean('is_system')->default(false); // role bawaan tidak bisa dihapus
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();      // contoh: products.manage
            $t->string('name', 150);
            $t->string('group', 60);               // pengelompokan di layar hak akses
            $t->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->primary(['role_id', 'permission_id']);
        });

        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 100);
            $t->enum('type', ['store', 'warehouse'])->default('store');
            $t->boolean('is_sales_location')->default(false); // lokasi yang dipotong saat penjualan kasir
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('username', 50)->unique();
            $t->string('email', 150)->nullable()->unique();
            $t->string('phone', 30)->nullable();
            $t->string('password');
            $t->string('pin', 255)->nullable(); // PIN otorisasi supervisor (di-hash)
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60)->index();     // login, logout, create, update, delete, void, approve ...
            $t->string('module', 60)->index();     // auth, product, stock, sale, purchase, role ...
            $t->string('description', 500);
            $t->string('subject_type', 120)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('backups', function (Blueprint $t) {
            $t->id();
            $t->string('filename');
            $t->string('path', 500);
            $t->unsignedBigInteger('size')->default(0);
            $t->enum('type', ['manual', 'scheduled', 'pre-restore'])->default('manual');
            $t->enum('status', ['success', 'failed'])->default('success');
            $t->text('message')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['backups', 'audit_logs', 'failed_jobs', 'jobs', 'cache_locks', 'cache', 'password_reset_tokens',
            'sessions', 'users', 'locations', 'permission_role', 'permissions', 'roles', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
