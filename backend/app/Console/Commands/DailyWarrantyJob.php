<?php

namespace App\Console\Commands;

use App\Services\ExpiryAlertDispatcher;
use App\Services\PointsLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class DailyWarrantyJob extends Command
{
    protected $signature = 'warranties:daily {--date= : Fecha a simular (aaaa-mm-dd)}';

    protected $description = 'Vence garantías y puntos, y envía los avisos de vencimiento configurados por marca';

    public function handle(ExpiryAlertDispatcher $dispatcher, PointsLedger $points): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : null;
        $result = $dispatcher->run($date);
        $expiredPoints = $points->expireAll($date ? $date->copy()->endOfDay() : null);
        $this->info("Garantías vencidas: {$result['expired']} · Avisos enviados: {$result['alerts']} · Puntos vencidos: {$expiredPoints}");

        return self::SUCCESS;
    }
}
