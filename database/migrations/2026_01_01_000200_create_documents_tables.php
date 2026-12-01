<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->foreignUlid('parent_id')->nullable()->constrained('folders')->cascadeOnDelete();
            $table->foreignUlid('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('team_role', 20)->nullable(); // role granted to team members on contents
            $table->string('name');
            $table->string('color', 9)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'parent_id']);
            $table->index('team_id');
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->foreignUlid('folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->ulid('current_version_id')->nullable();
            $table->string('title');
            $table->string('original_filename');
            $table->string('kind', 20); // pdf|docx|xlsx|pptx|image
            $table->string('mime_type', 120);
            $table->string('extension', 10);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('page_count')->nullable();
            $table->string('status', 20)->default('processing')->index(); // processing|ready|failed|quarantined
            $table->string('processing_error', 500)->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->boolean('needs_ocr')->default(false);
            $table->unsignedInteger('editor_revision')->default(0); // optimistic lock for autosave
            $table->timestamp('archived_at')->nullable();
            $table->json('metadata')->nullable(); // user/AI extracted metadata
            $table->timestamps();
            $table->softDeletes();

            $table->index('owner_id');
            $table->index('organization_id');
            $table->index('created_at');
            $table->index('updated_at');
            $table->index(['organization_id', 'folder_id']);
            $table->index(['organization_id', 'checksum_sha256']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('disk', 40);
            $table->string('storage_path'); // never serialized to clients
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->unsignedInteger('page_count')->nullable();
            $table->string('source', 30); // upload|edit|tool|signature|redaction|restore|ocr|conversion|template
            $table->string('change_summary', 500)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'version_number']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('document_versions')->nullOnDelete();
        });

        Schema::create('document_pages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->decimal('width_pt', 10, 3);
            $table->decimal('height_pt', 10, 3);
            $table->unsignedSmallInteger('rotation')->default(0);
            $table->longText('text')->nullable();
            $table->string('text_source', 10)->nullable(); // native|ocr
            $table->string('thumbnail_path')->nullable();
            $table->timestamps();
            $table->unique(['document_version_id', 'page_number']);
            $table->index('document_id');
        });

        Schema::create('document_assets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('owner_id')->constrained('users');
            $table->string('type', 20); // image|signature|logo|raster
            $table->string('disk', 40);
            $table->string('storage_path');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
            $table->index('document_id');
        });

        Schema::create('document_annotations', function (Blueprint $table) {
            $table->uuid('id')->primary(); // generated client-side so autosave is idempotent
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('base_version_id')->constrained('document_versions')->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('type', 30); // text|image|signature|highlight|underline|strike|ink|rect|ellipse|line|arrow|note|field|redaction|whiteout
            $table->json('geometry'); // PDF points, top-left origin of unrotated page
            $table->json('properties');
            $table->integer('z_index')->default(0);
            $table->foreignUlid('asset_id')->nullable()->constrained('document_assets')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['document_id', 'base_version_id', 'page_number'], 'doc_ann_idx');
        });

        Schema::create('document_user_states', function (Blueprint $table) {
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_favorite')->default(false);
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamps();
            $table->primary(['document_id', 'user_id']);
            $table->index(['user_id', 'last_opened_at']);
            $table->index(['user_id', 'is_favorite']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 9)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('document_tags', function (Blueprint $table) {
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['document_id', 'tag_id']);
            $table->index('tag_id');
        });

        Schema::create('document_shares', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('shared_with_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('shared_with_team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->string('invited_email')->nullable(); // pending share for a not-yet-registered user
            $table->string('role', 20); // viewer|reviewer|editor|signer
            $table->boolean('can_download')->default(true);
            $table->foreignUlid('shared_by')->constrained('users');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index('document_id');
            $table->index('shared_with_user_id');
            $table->index('shared_with_team_id');
            $table->index('invited_email');
            $table->unique(['document_id', 'shared_with_user_id']);
            $table->unique(['document_id', 'shared_with_team_id']);
        });

        Schema::create('share_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted'); // so the owner can copy the link again
            $table->string('permission', 20); // view|comment|edit
            $table->boolean('allow_download')->default(false);
            $table->string('password_hash')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedInteger('max_access_count')->nullable();
            $table->unsignedInteger('access_count')->default(0);
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('created_by')->constrained('users');
            $table->timestamps();
            $table->index('document_id');
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('user_id')->constrained();
            $table->unsignedInteger('page_number')->nullable();
            $table->decimal('x', 10, 3)->nullable(); // PDF points
            $table->decimal('y', 10, 3)->nullable();
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignUlid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['document_id', 'created_at']);
        });

        Schema::create('comment_replies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('comment_id')->constrained('document_comments')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['comment_id', 'created_at']);
        });

        Schema::create('comment_mentions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('comment_id')->constrained('document_comments')->cascadeOnDelete();
            $table->foreignUlid('reply_id')->nullable()->constrained('comment_replies')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index('user_id');
        });

        Schema::create('document_activity_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('share_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 60);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('context')->nullable(); // never content, passwords or tokens
            $table->timestamp('created_at')->useCurrent();
            $table->index('document_id');
            $table->index('created_at');
            $table->index(['organization_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['document_id', 'event']);
        });

        Schema::create('document_views', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('share_link_id')->nullable()->constrained()->nullOnDelete();
            $table->char('viewer_key', 64); // user id or hashed anonymous fingerprint → unique viewers
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->index(['document_id', 'started_at']);
            $table->index(['document_id', 'viewer_key']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE documents ADD FULLTEXT documents_title_fulltext (title, original_filename)');
            DB::statement('ALTER TABLE document_pages ADD FULLTEXT document_pages_text_fulltext (text)');
        }
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $t) => $t->dropForeign(['current_version_id']));
        foreach ([
            'document_views', 'document_activity_logs', 'comment_mentions', 'comment_replies',
            'document_comments', 'share_links', 'document_shares', 'document_tags', 'tags',
            'document_user_states', 'document_annotations', 'document_assets', 'document_pages',
            'document_versions', 'documents', 'folders',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
