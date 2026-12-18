<?php

namespace App\Console\Commands;

use App\Models\StoreProfile;
use App\Services\SyncService;
use Illuminate\Console\Command;

class SyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mapos:sync {--push-only : Only push pending local sales} {--pull-only : Only pull products catalog} {--full : Also push operational shifts, purchases, returns, payrolls, and master data}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize MaPOS local data with central server';

    /**
     * Execute the console command.
     */
    public function handle(SyncService $syncService): int
    {
        $config = StoreProfile::resolveSyncConfig();

        $this->info('Connecting to MaPOS Sync Server...');
        $this->line('   Server URL: '.$config['server_url']);
        $this->line('   Branch ID:  '.$config['branch_id']);

        $ping = $syncService->ping(3);
        if (! $ping['success']) {
            $this->error($ping['message']);

            return self::FAILURE;
        }

        $this->info('Server Online! Time: '.$ping['server_time']);

        if ($this->option('pull-only')) {
            $pull = $syncService->pullCatalog();
            $this->line($pull['message']);

            return $pull['success'] ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('push-only')) {
            $batch = $syncService->pushAllOperational();
            if (! $batch['success']) {
                $this->error($batch['message']);

                return self::FAILURE;
            }

            $sales = $syncService->pushSales(200);
            $this->line($sales['message']);

            return $sales['success'] ? self::SUCCESS : self::FAILURE;
        }

        $result = $syncService->syncAll();
        $this->line($result['message']);

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
