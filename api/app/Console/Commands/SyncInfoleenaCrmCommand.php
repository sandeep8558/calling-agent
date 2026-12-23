<?php

namespace App\Console\Commands;

use App\Services\InfoleenaCrmService;
use Illuminate\Console\Command;

class SyncInfoleenaCrmCommand extends Command
{
    protected $signature = 'crm:sync {--prune-unsynced : Remove local CRM client rows that have no external_crm_id}';

    protected $description = 'Pull and sync all clients from https://crm.infoleena.com into CallingAgent crm_clients';

    public function handle(InfoleenaCrmService $crm): int
    {
        $stats = $crm->syncClients(removeLocalUnsynced: (bool) $this->option('prune-unsynced'));

        $this->info(sprintf(
            'Synced %d clients from %s (%d created, %d updated, %d total local CRM clients).',
            $stats['total_remote'],
            $crm->baseUrl(),
            $stats['created'],
            $stats['updated'],
            $stats['total_local']
        ));

        return self::SUCCESS;
    }
}
