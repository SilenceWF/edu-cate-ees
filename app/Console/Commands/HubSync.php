<?php

namespace App\Console\Commands;

use App\Services\HubLink;
use Illuminate\Console\Command;

/** Tells the company's Hub who has training left to do (Admin → Settings → Hub). Runs hourly from the scheduler. */
class HubSync extends Command
{
    protected $signature = 'hub:sync {--test : Only check that the Hub answers and accepts the secret}';

    protected $description = 'Send the list of people with training left to do to the company Hub';

    public function handle(HubLink $hub): int
    {
        if (! $hub->enabled() && ! $this->option('test')) {
            $this->info('The Hub connection is switched off (Admin → Settings). Nothing was sent.');

            return self::SUCCESS;
        }
        $result = $this->option('test') ? $hub->test() : $hub->sync();
        if (! $result['ok']) {
            $this->error($result['message']);

            return self::FAILURE;
        }
        $this->info($this->option('test') ? 'The Hub answered.' : 'Sent. '.collect($result['counts'])->map(fn ($n, $k) => "$k: $n")->implode(', '));

        return self::SUCCESS;
    }
}
