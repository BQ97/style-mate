<?php

namespace App\Console\Commands;

use App\Support\AiModelCallRecorder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:prune-attachment-files')]
#[Description('Prune orphaned AI diagnostic attachment files')]
class PruneAiAttachmentFiles extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $deleted = AiModelCallRecorder::pruneOrphanedAttachmentFiles();
        $this->info("Deleted {$deleted} orphaned AI diagnostic attachment file(s).");

        return self::SUCCESS;
    }
}
