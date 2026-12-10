<?php

namespace App\Console\Commands;

use App\Events\AppDeployed;
use App\Support\AssetVersion;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Console\Command;

class AnnounceDeployment extends Command
{
    /**
     * @var string
     */
    protected $signature = 'app:announce-deployment';

    /**
     * @var string
     */
    protected $description = 'Tell open browsers a new build is live, so each reloads once (run at the end of a deployment)';

    public function handle(): int
    {
        $version = AssetVersion::current();

        if ($version === '') {
            $this->components->error('No asset version: is the Vite manifest built?');

            return self::FAILURE;
        }

        try {
            broadcast(new AppDeployed($version));
        } catch (BroadcastException $exception) {
            // The deployment itself succeeded: browsers still catch up when they reconnect to the WebSocket server.
            $this->components->warn('Deployment not announced: '.$exception->getMessage());

            return self::SUCCESS;
        }

        $this->components->info("Deployment announced (version {$version}).");

        return self::SUCCESS;
    }
}
