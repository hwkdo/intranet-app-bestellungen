<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Commands;

use App\Services\IntranetLegacyService;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyOffeneBestellungenImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportLegacyOffeneBestellungenCommand extends Command
{
    protected $signature = 'bestellungen:import-legacy-offen
                            {--dry-run : Nur anzeigen, nichts schreiben}
                            {--jahr=2026 : Haushaltsjahr}
                            {--exclude=334526001 : Kommagetrennte BEN-Nummern, die ausgelassen werden}
                            {--status=* : Status, mehrfach möglich. Standard: Zur Freigabe und Freigegeben}';

    protected $description = 'Importiert offene Legacy-Bestellungen inklusive Positionen, PDFs, Angebote, Notizen und Aktionen.';

    public function handle(
        IntranetLegacyService $legacy,
        LegacyOffeneBestellungenImportService $import,
    ): int {
        if (! config('legacy.base_api_url') || ! config('legacy.base_api_token')) {
            $this->error('Legacy-API ist nicht konfiguriert.');

            return self::FAILURE;
        }

        $jahr = (int) $this->option('jahr');
        $statuses = $this->statuses();
        $exclude = $this->exclude();
        $dryRun = (bool) $this->option('dry-run');

        $this->line('Legacy-API: '.config('legacy.base_api_url'));
        $this->line('Filter: Haushaltsjahr '.$jahr.', Status '.implode(', ', $statuses).($exclude === [] ? '' : ', ohne '.implode(', ', $exclude)));

        try {
            $orders = $legacy->getOffeneBestellungenExport($jahr, $statuses, $exclude);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            $this->line('Der Export liegt im Legacy-Intranet unter /api/base/bestellungen-export und muss dort deployed sein.');

            return self::FAILURE;
        }

        $orders = array_values(array_filter(
            $orders,
            fn (array $order): bool => ! in_array(trim((string) ($order['nummer'] ?? '')), $exclude, true),
        ));

        $this->info(count($orders).' Bestellungen geliefert.');

        if ($dryRun) {
            $this->warn('Probelauf, es wird nichts geschrieben.');
        }

        $result = $import->import(
            $orders,
            $dryRun,
            $dryRun ? null : function (string $kind, int $id) use ($legacy): ?string {
                return $legacy->downloadBestellungenExportFile($kind, $id);
            },
        );

        $this->table(
            ['Übernommen', 'Übersprungen', 'Hinweise'],
            [[(string) count($result['imported']), (string) count($result['skipped']), (string) count($result['warnings'])]],
        );

        foreach ($result['skipped'] as $row) {
            $this->warn($row['nummer'].': '.$row['reason']);
        }
        foreach ($result['warnings'] as $warning) {
            $this->line($warning);
        }

        if (! $dryRun && $result['imported'] !== []) {
            $this->line('Suchindex danach aktualisieren: php artisan scout:import "Hwkdo\\IntranetAppBestellungen\\Models\\Bestellung"');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function statuses(): array
    {
        $given = array_values(array_filter((array) $this->option('status')));

        return $given === [] ? ['Zur Freigabe', 'Freigegeben'] : $given;
    }

    /**
     * @return list<string>
     */
    private function exclude(): array
    {
        return array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) $this->option('exclude')),
        )));
    }
}
