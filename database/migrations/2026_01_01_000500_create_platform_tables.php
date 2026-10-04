<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- Notifications ---------------------------------------------------
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->ulidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60);
            $table->boolean('email')->default(true);
            $table->boolean('in_app')->default(true);
            $table->timestamps();
            $table->primary(['user_id', 'event']);
        });

        // ---- Email -----------------------------------------------------------
        Schema::create('email_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_email');
            $table->string('subject');
            $table->string('mailable', 120);
            $table->string('status', 20)->default('queued')->index(); // queued|sent|failed
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('inbound_emails', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('message_id')->unique();
            $table->string('from_email');
            $table->string('subject')->nullable();
            $table->unsignedInteger('attachments_count')->default(0);
            $table->json('created_document_ids')->nullable();
            $table->string('status', 20)->default('received'); // received|processed|rejected|failed
            $table->string('error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        // ---- Public API ------------------------------------------------------
        // Sanctum's token model is pointed at this table (see AppServiceProvider),
        // so API keys get hashing, abilities (=scopes) and last_used_at for free.
        Schema::create('api_keys', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('tokenable');
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->string('prefix', 12)->nullable();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
            $table->index(['api_key_id', 'created_at']);
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('url', 2048);
            $table->text('secret'); // encrypted cast
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60);
            $table->json('payload');
            $table->string('status', 20)->default('pending')->index(); // pending|succeeded|failed
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('response_excerpt', 1000)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['webhook_id', 'created_at']);
        });

        // ---- Integrations ----------------------------------------------------
        Schema::create('integrations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40); // google_drive|dropbox|onedrive|box|slack|teams|zapier
            $table->string('status', 20)->default('pending'); // pending|active|error|disabled
            $table->json('settings')->nullable();
            $table->foreignUlid('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'provider']);
        });

        Schema::create('oauth_connections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider', 40); // google|microsoft|dropbox|box
            $table->string('purpose', 20); // login|storage|productivity
            $table->string('provider_account_id');
            $table->string('provider_email')->nullable();
            $table->text('access_token')->nullable(); // encrypted cast
            $table->text('refresh_token')->nullable(); // encrypted cast
            $table->json('scopes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_account_id', 'purpose']);
            $table->index('user_id');
        });

        // ---- Billing ---------------------------------------------------------
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('plan_id')->constrained();
            $table->string('provider', 30)->default('manual');
            $table->string('provider_subscription_id')->nullable()->unique();
            $table->string('status', 20); // trialing|active|past_due|grace|canceled|expired
            $table->string('billing_cycle', 10)->default('monthly');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_invoice_id')->nullable()->unique();
            $table->string('number', 40);
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status', 20); // draft|open|paid|void|uncollectible
            $table->timestamp('issued_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'issued_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_payment_id')->nullable()->unique();
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status', 20); // succeeded|failed|refunded|pending
            $table->string('failure_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('usage_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 40); // documents|ai_requests|ocr_pages|signature_requests|api_requests|emails
            $table->char('period', 7); // YYYY-MM
            $table->unsignedBigInteger('quantity')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'metric', 'period']);
        });

        // ---- System ----------------------------------------------------------
        Schema::create('system_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('feature_flags', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->boolean('enabled')->default(false);
            $table->string('description')->nullable();
            $table->json('rules')->nullable(); // {"plans":["pro"],"organizations":[…]}
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 80);
            $table->nullableUlidMorphs('subject');
            $table->json('context')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('includes'); // documents|metadata|activity|templates
            $table->string('status', 20)->default('queued');
            $table->string('disk', 40)->nullable();
            $table->string('storage_path')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'data_exports', 'audit_logs', 'feature_flags', 'system_settings', 'usage_records',
            'payments', 'invoices', 'subscriptions', 'oauth_connections', 'integrations',
            'webhook_deliveries', 'webhooks', 'api_request_logs', 'api_keys', 'inbound_emails',
            'email_logs', 'notification_preferences', 'notifications',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
