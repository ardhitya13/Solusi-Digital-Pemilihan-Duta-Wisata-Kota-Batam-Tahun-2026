<?php

// Read-only guard for the synthetic assessment UI database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$manifest = json_decode(file_get_contents(storage_path('framework/testing/i0-ui-manifest.json')), true, 512, JSON_THROW_ON_ERROR);
$expected = $manifest['database'] ?? '';
$connection = DB::connection();
if (! ($manifest['synthetic_only'] ?? false)
    || ! preg_match('/^assessment_i0_ui_[0-9]{14}_[a-f0-9]{6}$/D', $expected)
    || $connection->getDriverName() !== 'mysql'
    || $connection->getDatabaseName() !== $expected) {
    throw new RuntimeException('Database runtime tidak cocok dengan manifest sintetis. Jangan lanjutkan pengujian.');
}
if (DB::table('users')->where('email', 'not like', '%@example.invalid')->exists()) {
    throw new RuntimeException('Database berisi akun non-sintetis. Jangan lanjutkan pengujian.');
}

echo json_encode([
    'database' => $expected,
    'synthetic_only' => true,
    'fixture_accounts' => DB::table('users')->where('email', 'like', 'i0-%@example.invalid')->count(),
    'assessment_schema_ready' => Schema::hasTable('assessment_stages'),
    'editions' => DB::table('competition_editions')->orderBy('year')->get(['id', 'year', 'status', 'is_active'])
        ->map(fn ($edition) => [
            'id' => $edition->id,
            'year' => $edition->year,
            'status' => $edition->status,
            'is_active' => (bool) $edition->is_active,
            'registration_count' => DB::table('participant_registrations')->where('edition_id', $edition->id)->count(),
            'has_protected_history' => app(\App\Services\Assessment\AssessmentHistory::class)->editionHasHistory($edition->id),
        ])->all(),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
