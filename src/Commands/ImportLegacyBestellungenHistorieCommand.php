<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Commands;

use App\Services\IntranetLegacyService;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyBestellungenHistorieImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportLegacyBestellungenHistorieCommand extends Command
{
    protected $signature = 'bestellungen:import-legacy-historie
                            {--dry-run : Nur zählen, nichts schreiben}';

    protected $description = 'Importiert die Legacy-Bestellhistorie als Auswertungsdaten (Jahr, Monat, Art, Status, Summe).';

    public function handle(
        IntranetLegacyService $legacy,
        LegacyBestellungenHistorieImportService $import,
    ): int {
        if (! config('legacy.base_api_url') || ! config('legacy.base_api_token')) {
            $this->error('Legacy-API ist nicht konfiguriert.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->warn('Probelauf, es wird nichts geschrieben.');
        }

        $afterId = 0;
        $seen = 0;

        do {
            try {
                $page = $legacy->getBestellungenHistoriePage($afterId);
            } catch (Throwable $e) {
                $this->error($e->getMessage());
                $this->line('Der Export liegt im Legacy-Intranet unter /api/base/bestellungen-export/historie und muss dort deployed sein.');

                return self::FAILURE;
            }

            $rows = $page['data'];
            if ($rows === []) {
                break;
            }

            $seen += count($rows);
            if (! $dryRun) {
                $import->import($rows);
            }

            $afterId = (int) ($page['next_after_id'] ?? 0);
            $this->line($seen.' Zeilen gelesen, letzte Legacy-ID '.$afterId);
        } while ($afterId > 0);

        $this->info($seen.' Bestellungen aus der Historie '.($dryRun ? 'gesehen' : 'geschrieben').'.');

        return self::SUCCESS;
    }
}
