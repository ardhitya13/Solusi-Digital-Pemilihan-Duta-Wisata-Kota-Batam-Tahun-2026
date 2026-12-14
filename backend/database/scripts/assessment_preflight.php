<?php

// Read-only I0 evidence. Never emit credentials, record contents, or personal data.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$connection = DB::connection();
$driver = $connection->getDriverName();
$tables = Schema::getTableListing($connection->getDatabaseName(), false);
sort($tables);
$result = [
    'captured_at_wib' => now('Asia/Jakarta')->toIso8601String(),
    'driver' => $driver,
    'database_identity_sha256' => hash('sha256', $driver.'|'.$connection->getConfig('host').'|'.$connection->getDatabaseName()),
    'config_cached' => $app->configurationIsCached(),
    'app_timezone' => config('app.timezone'),
    'cache_store' => config('cache.default'),
    'storage_disk' => config('filesystems.default'),
    'tables' => $tables,
    'schema' => [],
];
foreach (['competition_editions', 'participant_registrations', 'judge_scores', 'judge_score_details', 'judge_score_revisions', 'judge_notes', 'public_vote_settings', 'users', 'landing_page_settings'] as $table) {
    $result['schema'][$table] = [
        'columns' => Schema::getColumnListing($table),
        'indexes' => Schema::getIndexes($table),
        'foreign_keys' => Schema::getForeignKeys($table),
    ];
}
// A single read transaction gives a consistent snapshot on the current InnoDB database.
$result['baseline_2026'] = DB::transaction(function (): array {
    $editionIds = DB::table('competition_editions')->where('year', 2026)->pluck('id');
    $baseline = ['edition_count' => $editionIds->count(), 'tables' => []];
    foreach (['competition_editions', 'participant_registrations', 'judge_scores', 'judge_score_details', 'judge_score_revisions', 'judge_notes', 'public_vote_settings', 'public_vote_candidate_settings'] as $table) {
        $query = DB::table($table);
        if ($table === 'competition_editions') {
            $query->whereIn('id', $editionIds);
        } elseif ($table === 'judge_score_details') {
            $query->whereIn('judge_score_id', DB::table('judge_scores')->select('id')->whereIn('edition_id', $editionIds));
        } else {
            $query->whereIn('edition_id', $editionIds);
        }
        $hash = hash_init('sha256');
        $count = 0;
        foreach ($query->orderBy('id')->cursor() as $row) {
            $values = (array) $row;
            ksort($values);
            hash_update($hash, json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $count++;
        }
        $baseline['tables'][$table] = ['count' => $count, 'sha256' => hash_final($hash)];
    }
    $baseline['null_edition_scores'] = DB::table('judge_scores')->whereNull('edition_id')->count();
    return $baseline;
});
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
