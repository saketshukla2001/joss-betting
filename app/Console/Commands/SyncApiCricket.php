<?php

namespace App\Console\Commands;

use App\Services\Cricket\ApiCricketSync;
use Illuminate\Console\Command;

class SyncApiCricket extends Command
{
    protected $signature = 'cricket:api-sync {--force : Poll even if the last request was recent}';

    protected $description = 'Poll API-Cricket livescores and store ball commentary without settling from commentary text';

    public function handle(ApiCricketSync $sync): int
    {
        $summary = $sync->run((bool) $this->option('force'));
        $this->line(json_encode($summary));

        return self::SUCCESS;
    }
}
