<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_editions', function (Blueprint $table): void {
            $table->string('assessment_formula', 20)->default('legacy');
            $table->unsignedInteger('assessment_version')->default(0);
            $table->timestamp('assessment_locked_at')->nullable();
            $table->timestamp('assessment_weights_saved_at')->nullable();
        });
        Schema::create('assessment_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edition_id')->constrained('competition_editions')->restrictOnDelete();
            $table->string('stage', 30);
            $table->string('assessment_mode', 20)->nullable();
            $table->decimal('stage_weight', 5, 2)->nullable();
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('criteria_saved_at')->nullable();
            $table->unsignedInteger('config_version')->default(0);
            $table->timestamps();
            $table->unique(['edition_id', 'stage']);
        });
        Schema::create('assessment_criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_stage_id')->constrained('assessment_stages')->restrictOnDelete();
            $table->string('criterion_key', 120);
            $table->string('criterion_name', 255);
            $table->decimal('criterion_weight', 5, 2);
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->unique(['assessment_stage_id', 'criterion_key'], 'assessment_criteria_stage_key_unique');
        });
        Schema::create('judge_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_stage_id')->constrained('assessment_stages')->restrictOnDelete();
            $table->foreignId('judge_user_id')->constrained('users')->restrictOnDelete();
            $table->string('permission', 20); // official or notes; login role remains judge.
            $table->string('judge_type_snapshot', 30);
            $table->timestamps();
            $table->unique(['assessment_stage_id', 'judge_user_id'], 'judge_assignments_stage_judge_unique');
        });
        Schema::create('assessment_config_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edition_id')->constrained('competition_editions')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('stage', 30)->nullable();
            $table->json('before');
            $table->json('after');
            $table->timestamps();
        });
        Schema::table('judge_scores', function (Blueprint $table): void {
            $table->string('formula_version', 20)->default('legacy');
            $table->foreignId('participant_registration_id')->nullable()->constrained('participant_registrations')->restrictOnDelete();
            $table->foreignId('assessment_stage_id')->nullable()->constrained('assessment_stages')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('config_version')->nullable();
            // The existing edition/participant/judge/stage/type unique index is retained.
        });
        Schema::table('judge_score_details', function (Blueprint $table): void {
            $table->foreignId('criterion_id')->nullable()->constrained('assessment_criteria')->restrictOnDelete();
            $table->string('criterion_name_snapshot', 255)->nullable();
        });
        Schema::table('judge_score_revisions', function (Blueprint $table): void {
            $table->json('old_details')->nullable();
            $table->json('new_score')->nullable();
            $table->decimal('new_total_score', 8, 2)->nullable();
            $table->string('formula_version', 20)->nullable();
        });
    }

    // Disposable validation only. Operational rollback is code rollback, retaining data.
    public function down(): void
    {
        Schema::table('judge_score_revisions', fn (Blueprint $table) => $table->dropColumn(['old_details', 'new_score', 'new_total_score', 'formula_version']));
        Schema::table('judge_score_details', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('criterion_id');
            $table->dropColumn('criterion_name_snapshot');
        });
        Schema::table('judge_scores', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('participant_registration_id');
            $table->dropConstrainedForeignId('assessment_stage_id');
            $table->dropConstrainedForeignId('submitted_by_user_id');
            $table->dropColumn(['formula_version', 'config_version']);
        });
        Schema::dropIfExists('assessment_config_audits');
        Schema::dropIfExists('judge_assignments');
        Schema::dropIfExists('assessment_criteria');
        Schema::dropIfExists('assessment_stages');
        Schema::table('competition_editions', fn (Blueprint $table) => $table->dropColumn(['assessment_formula', 'assessment_version', 'assessment_locked_at', 'assessment_weights_saved_at']));
    }
};
