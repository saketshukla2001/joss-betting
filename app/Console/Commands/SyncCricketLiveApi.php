<?php

namespace App\Console\Commands;

use App\Services\Cricket\CricketLiveApiSync;
use Illuminate\Console\Command;

class SyncCricketLiveApi extends Command
{
    protected $signature = 'cricket:live-api-sync {--force : Poll even if the last request was recent}';

    protected $description = 'Poll cricketliveapi.com live matches and store verified scores without settling from absence';

    public function handle(CricketLiveApiSync $sync): int
    {
        $summary = $sync->run((bool) $this->option('force'));
        $this->line(json_encode($summary));

        return self::SUCCESS;
    }
}
