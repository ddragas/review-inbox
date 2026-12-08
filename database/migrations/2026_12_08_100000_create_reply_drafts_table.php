<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reply_drafts', function (Blueprint $table): void {
            $table->id();
            // One draft per review: the database, not the code, stops a second reply.
            $table->unsignedBigInteger('review_id')->unique();
            $table->unsignedBigInteger('location_id')->index();
            $table->string('site_name');
            $table->text('body');
            $table->string('status', 32)->default('draft')->index();
            $table->unsignedBigInteger('ai_draft_id')->nullable();
            $table->text('ai_body')->nullable();
            $table->string('problem_code', 64)->nullable();
            $table->text('problem_message')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('remote_reply_id')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->unsignedSmallInteger('status_checks')->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reply_drafts');
    }
};
