<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('trigger', 30)->default('manual'); // manual|document_uploaded|template_generated|form_submitted
            $table->json('trigger_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('definition_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60); // stable id used by transitions
            $table->string('type', 20); // start|review|approval|signature|action|end
            $table->string('name');
            $table->json('config')->nullable(); // assignees, due_in_days, signers …
            $table->json('transitions')->nullable(); // {"approved":"step_key","rejected":"step_key","completed":"step_key"}
            $table->integer('position_x')->default(0);
            $table->integer('position_y')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['workflow_id', 'key']);
        });

        Schema::create('workflow_actions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_step_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // send_email|request_signature|assign_user|assign_team|request_approval|create_task|change_status|move_folder|add_tag|notify_user
            $table->json('config')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('workflow_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('current_step_id')->nullable()->constrained('workflow_steps')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index(); // draft|pending_review|rejected|approved|pending_signature|signed|completed|expired|cancelled
            $table->json('context')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->index('document_id');
        });

        Schema::create('workflow_run_steps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_run_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('workflow_step_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('assignee_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|completed|skipped|cancelled
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['assignee_user_id', 'status']);
            $table->index(['assignee_team_id', 'status']);
        });

        Schema::table('signature_requests', function (Blueprint $table) {
            $table->foreign('workflow_run_id')->references('id')->on('workflow_runs')->nullOnDelete();
        });
        Schema::table('templates', function (Blueprint $table) {
            $table->foreign('workflow_id')->references('id')->on('workflows')->nullOnDelete();
        });

        // ---- AI --------------------------------------------------------------
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->nullable()->constrained()->cascadeOnDelete(); // null = cross-document "Ask documents"
            $table->string('title')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'document_id']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // user|assistant|system
            $table->longText('content');
            $table->json('sources')->nullable(); // [{document_id, page, chunk_id, score}]
            $table->string('provider', 30)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ai_conversation_id', 'created_at']);
        });

        Schema::create('ai_document_chunks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_version_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->unsignedInteger('page_start');
            $table->unsignedInteger('page_end');
            $table->text('content');
            $table->unsignedInteger('token_estimate');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['document_version_id', 'chunk_index']);
            $table->index('document_id');
        });

        Schema::create('ai_embeddings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('chunk_id')->unique()->constrained('ai_document_chunks')->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('model', 80);
            $table->unsignedSmallInteger('dimensions');
            $table->binary('vector'); // packed little-endian float32
            $table->timestamp('created_at')->useCurrent();
            $table->index('document_id');
        });

        // ---- OCR / tools / conversion ---------------------------------------
        Schema::create('ocr_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_version_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('engine', 30);
            $table->string('languages', 60)->default('eng');
            $table->boolean('make_searchable')->default(true);
            $table->string('status', 20)->default('queued')->index(); // queued|running|completed|failed
            $table->unsignedInteger('pages_total')->nullable();
            $table->unsignedInteger('pages_processed')->default(0);
            $table->foreignUlid('result_version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index('document_id');
        });

        // Tracks every asynchronous PDF tool operation and format conversion.
        Schema::create('conversion_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 30); // merge|split|compress|rotate|crop|extract|watermark|protect|redact|convert|flatten|compare
            $table->json('input'); // {document_ids:[], options:{}}
            $table->json('output')->nullable(); // {document_ids:[], version_ids:[]}
            $table->string('status', 20)->default('queued')->index(); // queued|running|completed|failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('chunked_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('folder_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->unsignedBigInteger('total_bytes');
            $table->unsignedInteger('total_chunks');
            $table->unsignedInteger('received_chunks')->default(0);
            $table->string('status', 20)->default('pending'); // pending|completed|failed
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE ai_document_chunks ADD FULLTEXT ai_chunks_content_fulltext (content)');
        }
    }

    public function down(): void
    {
        Schema::table('templates', fn (Blueprint $t) => $t->dropForeign(['workflow_id']));
        Schema::table('signature_requests', fn (Blueprint $t) => $t->dropForeign(['workflow_run_id']));
        foreach ([
            'chunked_uploads', 'conversion_jobs', 'ocr_jobs', 'ai_embeddings', 'ai_document_chunks',
            'ai_messages', 'ai_conversations', 'workflow_run_steps', 'workflow_runs',
            'workflow_actions', 'workflow_steps', 'workflows',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
