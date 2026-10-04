<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saved personal signatures/initials (draw | type | upload).
        Schema::create('signatures', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('signature'); // signature|initials
            $table->string('method', 20); // draw|type|upload
            $table->string('disk', 40);
            $table->string('storage_path');
            $table->string('typed_text')->nullable();
            $table->string('font', 60)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('signature_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('source_version_id')->constrained('document_versions');
            $table->foreignUlid('completed_version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->foreignUlid('sender_id')->constrained('users');
            $table->ulid('workflow_run_id')->nullable()->index();
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('signing_order', 12)->default('sequential'); // sequential|parallel
            $table->string('status', 20)->default('draft')->index(); // draft|sent|in_progress|completed|declined|expired|cancelled
            $table->unsignedSmallInteger('reminder_interval_days')->nullable();
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->index(['sender_id', 'status']);
            $table->index('document_id');
        });

        Schema::create('signature_request_signers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->unsignedSmallInteger('order')->default(1);
            $table->string('status', 20)->default('pending'); // pending|notified|viewed|signed|declined
            $table->char('access_token_hash', 64)->unique();
            $table->boolean('require_email_verification')->default(true);
            $table->string('verification_code_hash')->nullable();
            $table->timestamp('verification_code_expires_at')->nullable();
            $table->unsignedTinyInteger('verification_attempts')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['signature_request_id', 'order']);
            $table->index('email');
        });

        Schema::create('signature_fields', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('signer_id')->constrained('signature_request_signers')->cascadeOnDelete();
            $table->string('type', 20); // signature|initials|date|text|checkbox|name|email
            $table->unsignedInteger('page_number');
            $table->decimal('x', 10, 3);
            $table->decimal('y', 10, 3);
            $table->decimal('width', 10, 3);
            $table->decimal('height', 10, 3);
            $table->boolean('required')->default(true);
            $table->string('label')->nullable();
            $table->text('value')->nullable();
            $table->foreignUlid('asset_id')->nullable()->constrained('document_assets')->nullOnDelete();
            $table->timestamp('filled_at')->nullable();
            $table->timestamps();
            $table->index('signer_id');
        });

        Schema::create('signature_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('signer_id')->nullable()->constrained('signature_request_signers')->nullOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40); // sent|opened|viewed|verified|field_filled|signed|declined|completed|reminded|expired|cancelled
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('metadata')->nullable();
            $table->char('previous_hash', 64)->nullable();
            $table->char('hash', 64); // SHA-256 chain → tamper-evident audit trail
            $table->timestamp('created_at', 6);
            $table->index(['signature_request_id', 'created_at']);
        });

        Schema::create('forms', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->foreignUlid('document_id')->nullable()->constrained()->nullOnDelete(); // PDF background, optional
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft|published|closed
            $table->char('public_token_hash', 64)->nullable()->unique();
            $table->text('public_token_encrypted')->nullable();
            $table->boolean('is_template')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'status']);
        });

        Schema::create('form_fields', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('form_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // text|textarea|email|phone|number|date|checkbox|radio|dropdown|signature|initials|file
            $table->string('name', 80);
            $table->string('label');
            $table->string('placeholder')->nullable();
            $table->text('default_value')->nullable();
            $table->boolean('required')->default(false);
            $table->json('validation')->nullable(); // {min,max,pattern,...}
            $table->json('options')->nullable(); // radio/dropdown choices
            $table->json('conditional')->nullable(); // {field, operator, value}
            $table->json('style')->nullable();
            $table->unsignedInteger('page_number')->nullable();
            $table->decimal('x', 10, 3)->nullable();
            $table->decimal('y', 10, 3)->nullable();
            $table->decimal('width', 10, 3)->nullable();
            $table->decimal('height', 10, 3)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['form_id', 'name']);
        });

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('form_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data');
            $table->foreignUlid('generated_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['form_id', 'created_at']);
        });

        Schema::create('templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->foreignUlid('document_id')->constrained(); // source document; its current version is the template body
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 30)->default('general'); // business|hr|legal|finance|sales|healthcare|education|general
            $table->json('fields')->nullable(); // form/signature field placements (PDF points)
            $table->ulid('workflow_id')->nullable();
            $table->string('visibility', 20)->default('private'); // private|team|organization
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'category']);
        });

        Schema::create('template_variables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('template_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60); // customer_name → {{customer_name}}
            $table->string('label');
            $table->string('type', 20)->default('text'); // text|number|date|currency|email
            $table->string('default_value')->nullable();
            $table->boolean('required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['template_id', 'key']);
        });
    }

    public function down(): void
    {
        foreach ([
            'template_variables', 'templates', 'form_submissions', 'form_fields', 'forms',
            'signature_events', 'signature_fields', 'signature_request_signers', 'signature_requests', 'signatures',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
