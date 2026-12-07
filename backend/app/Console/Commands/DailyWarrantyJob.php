<?php

namespace App\Console\Commands;

use App\Services\ExpiryAlertDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class DailyWarrantyJob extends Command
{
    protected $signature = 'warranties:daily {--date= : Fecha a simular (aaaa-mm-dd)}';

    protected $description = 'Vence garantías y envía los avisos de vencimiento configurados por marca';

    public function handle(ExpiryAlertDispatcher $dispatcher): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : null;
        $result = $dispatcher->run($date);
        $this->info("Garantías vencidas: {$result['expired']} · Avisos enviados: {$result['alerts']}");

        return self::SUCCESS;
    }
}
