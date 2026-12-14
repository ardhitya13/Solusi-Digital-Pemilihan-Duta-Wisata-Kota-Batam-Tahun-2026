<?php

namespace App\Services\Assessment;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AssessmentHistory
{
    public function editionHasHistory(int $editionId): bool
    {
        foreach (['participant_registrations', 'judge_scores', 'judge_notes', 'judge_score_revisions', 'public_vote_candidate_settings'] as $table) {
            if (DB::table($table)->where('edition_id', $editionId)->exists()) {
                return true;
            }
        }
        $vote = DB::table('public_vote_settings')->where('edition_id', $editionId)->first();
        if ($vote) {
            foreach (['judge_encik_winners', 'judge_puan_winners', 'judge_pair_rankings'] as $field) {
                if (json_decode($vote->$field ?? '[]', true)) {
                    return true;
                }
            }
        }
        // A scheduled/locked configuration is also history, even before the first score.
        if (Schema::hasTable('assessment_stages') && DB::table('assessment_stages')->where('edition_id', $editionId)
            ->where(fn ($q) => $q->whereNotNull('locked_at')->orWhere('start_at', '<=', now('UTC')))->exists()) {
            return true;
        }

        return false;
    }

    public function userHasHistoryOrAssignment(int $userId): bool
    {
        foreach (['judge_scores' => 'judge_user_id', 'judge_score_details' => 'judge_user_id', 'judge_notes' => 'author_user_id', 'judge_score_revisions' => 'actor_user_id', 'participant_registrations' => 'user_id'] as $table => $column) {
            if (DB::table($table)->where($column, $userId)->exists()) {
                return true;
            }
        }
        if (Schema::hasTable('judge_assignments') && DB::table('judge_assignments')->where('judge_user_id', $userId)->exists()) {
            return true;
        }
        if (Schema::hasTable('assessment_config_audits') && DB::table('assessment_config_audits')->where('actor_user_id', $userId)->exists()) {
            return true;
        }

        return false;
    }

    public function removeEmptyDraftConfiguration(int $editionId): void
    {
        if (! Schema::hasTable('assessment_stages')) {
            return;
        }
        $ids = DB::table('assessment_stages')->where('edition_id', $editionId)->pluck('id');
        DB::table('assessment_config_audits')->where('edition_id', $editionId)->delete();
        DB::table('judge_assignments')->whereIn('assessment_stage_id', $ids)->delete();
        DB::table('assessment_criteria')->whereIn('assessment_stage_id', $ids)->delete();
        DB::table('assessment_stages')->whereIn('id', $ids)->delete();
    }
}
