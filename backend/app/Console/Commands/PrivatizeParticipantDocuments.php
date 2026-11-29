<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeParticipantDocuments extends Command
{
    protected $signature = 'participants:privatize-documents {--dry-run}';
    protected $description = 'Move legacy administrative files out of public storage, verifying each copy before removal.';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('participant_documents');
        $paths = $public->allFiles('participant-documents');
        $count = 0;
        foreach ($paths as $path) {
            if (! preg_match('#^participant-documents/[0-9]+/[a-zA-Z0-9_.-]+$#D', $path) || str_contains($path, '..')) {
                $this->error('Unexpected path; migration stopped without removing it.');
                return self::FAILURE;
            }
            if ($this->option('dry-run')) { $count++; continue; }
            $bytes = $public->get($path);
            if (! $private->exists($path)) $private->put($path, $bytes);
            if (! hash_equals(hash('sha256', $bytes), hash('sha256', $private->get($path)))) {
                $this->error('Copy verification failed; original retained.');
                return self::FAILURE;
            }
            if (! $public->delete($path)) {
                $this->error('Could not remove verified public copy.');
                return self::FAILURE;
            }
            $count++;
        }
        $this->info(($this->option('dry-run') ? 'Files to privatize: ' : 'Files privatized and verified: ').$count);
        return self::SUCCESS;
    }
}
