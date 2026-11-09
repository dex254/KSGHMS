<?php

namespace App\Console\Commands;

use App\Services\Records\RecordWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ksg:lock-records')]
#[Description('Lock submitted operational records whose reporting deadline has passed')]
class LockRecords extends Command
{
    public function handle(RecordWorkflow $workflow): int
    {
        $this->info($workflow->lockOverdue().' record(s) locked.');

        return self::SUCCESS;
    }
}
