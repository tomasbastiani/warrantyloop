<?php

namespace App\Jobs;

use App\Services\RecallService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends one batch of recall notices (mail + inbox). */
class SendRecallNotices implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @param  int[]  $noticeIds */
    public function __construct(public int $recallId, public array $noticeIds)
    {
    }

    public function handle(RecallService $recalls): void
    {
        $recalls->sendBatch($this->recallId, $this->noticeIds);
    }
}
