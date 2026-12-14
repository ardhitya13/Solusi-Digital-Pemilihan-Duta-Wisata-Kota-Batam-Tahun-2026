<?php

// Read-only comparison of pre-migration columns after an additive migration.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});
$baselinePath = $argv[1] ?? null;
if (! $baselinePath || ! is_file($baselinePath)) {
    throw new RuntimeException('Provide the pre-migration baseline JSON path.');
}
$baseline = json_decode(ltrim(file_get_contents($baselinePath), "\xEF\xBB\xBF"), true, 512, JSON_THROW_ON_ERROR);
$editionIds = DB::table('competition_editions')->where('year', 2026)->pluck('id');
$results = [];
foreach (['competition_editions', 'judge_scores', 'judge_score_details'] as $table) {
    $columns = $baseline['schema'][$table]['columns'] ?? null;
    if (! is_array($columns) || ! $columns) throw new RuntimeException('Missing old columns for '.$table);
    $query = DB::table($table)->select($columns);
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
    $expected = $baseline['baseline_2026']['tables'][$table];
    $actualHash = hash_final($hash);
    $results[$table] = ['count' => $count, 'matches_old_columns' => $count === $expected['count'] && $actualHash === $expected['sha256']];
}
$results['legacy_defaults'] = [
    'edition_formula_nonlegacy' => DB::table('competition_editions')->whereIn('id', $editionIds)->where('assessment_formula', '!=', 'legacy')->count(),
    'score_formula_nonlegacy' => DB::table('judge_scores')->whereIn('edition_id', $editionIds)->where('formula_version', '!=', 'legacy')->count(),
    'legacy_detail_with_new_criterion' => DB::table('judge_score_details')->whereIn('judge_score_id', DB::table('judge_scores')->select('id')->whereIn('edition_id', $editionIds))->whereNotNull('criterion_id')->count(),
    'assessment_stage_rows' => DB::table('assessment_stages')->whereIn('edition_id', $editionIds)->count(),
];
$results['pass'] = collect($results)->except(['legacy_defaults'])->every(fn ($item) => $item['matches_old_columns'])
    && ! array_sum($results['legacy_defaults']);
echo json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
if (! $results['pass']) exit(1);
