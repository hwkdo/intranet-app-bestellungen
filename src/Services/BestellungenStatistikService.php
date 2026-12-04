<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Services;

use BackedEnum;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BestellungenStatistikService
{
    private const GELOESCHT = 'geloescht';

    /**
     * @return array{
     *     jahre: list<int>,
     *     historieVorhanden: bool,
     *     kennzahlen: array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float},
     *     reihen: list<array{key: int|string, label: string, anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>,
     *     chart: list<array{label: string, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int}>,
     *     status: list<array{label: string, anzahl: int, summe: float}>
     * }
     */
    public function fuer(?int $jahr): array
    {
        $historie = $this->aggregieren($this->historie($jahr, false), 'haushaltsjahr', 'erfasst_am', 'betrag', $jahr);
        $live = $this->aggregieren($this->live($jahr, false), 'haushaltsjahr', 'created_at', 'gesamtbetrag', $jahr);
        $reihen = $this->reihen($this->addieren($historie, $live), $jahr === null);

        $status = $this->statusListe(
            $this->addieren(
                $this->statusAggregieren($this->historie($jahr, true), 'betrag'),
                $this->statusAggregieren($this->live($jahr, true), 'gesamtbetrag'),
            ),
        );

        return [
            'jahre' => $this->jahre(),
            'historieVorhanden' => BestellungHistorie::query()->exists(),
            'kennzahlen' => $this->kennzahlen($reihen),
            'reihen' => $jahr === null ? array_reverse($reihen) : $reihen,
            'chart' => array_map(
                fn (array $reihe): array => [
                    'label' => $reihe['label'],
                    'intern' => $reihe['intern'],
                    'extern' => $reihe['extern'],
                    'auftragsvergabe' => $reihe['auftragsvergabe'],
                    'nachtraeglich' => $reihe['nachtraeglich'],
                ],
                $reihen,
            ),
            'status' => $status,
        ];
    }

    /**
     * @return list<int>
     */
    private function jahre(): array
    {
        $historie = $this->historie(null, false)->distinct()->pluck('haushaltsjahr');
        $live = $this->live(null, false)->distinct()->pluck('haushaltsjahr');

        return $historie
            ->merge($live)
            ->map(fn (mixed $jahr): int => (int) $jahr)
            ->filter(fn (int $jahr): bool => $jahr > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return Builder<BestellungHistorie>
     */
    private function historie(?int $jahr, bool $mitGeloeschten): Builder
    {
        return BestellungHistorie::query()
            ->when(! $mitGeloeschten, fn (Builder $query) => $query->where('status', '!=', self::GELOESCHT))
            ->whereNotIn('legacy_id', Bestellung::withTrashed()->whereNotNull('legacy_id')->select('legacy_id'))
            ->when($jahr !== null, fn (Builder $query) => $query->where('haushaltsjahr', $jahr));
    }

    /**
     * @return Builder<Bestellung>
     */
    private function live(?int $jahr, bool $mitEntwuerfen): Builder
    {
        return Bestellung::query()
            ->when(! $mitEntwuerfen, fn (Builder $query) => $query->where('status', '!=', BestellungStatus::Entwurf->value))
            ->when($jahr !== null, fn (Builder $query) => $query->where('haushaltsjahr', $jahr));
    }

    /**
     * @param  Builder<BestellungHistorie>|Builder<Bestellung>  $query
     * @return array<int|string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>
     */
    private function aggregieren(Builder $query, string $jahrSpalte, string $datumSpalte, string $betragSpalte, ?int $jahr): array
    {
        $bucket = $jahr === null ? $jahrSpalte : $this->monatsAusdruck($datumSpalte);

        $rows = (clone $query)
            ->selectRaw($bucket.' as bucket')
            ->selectRaw('COUNT(*) as anzahl')
            ->selectRaw("SUM(CASE WHEN typ = 'intern' THEN 1 ELSE 0 END) as intern")
            ->selectRaw("SUM(CASE WHEN typ IN ('extern', 'extern_mit_preise') THEN 1 ELSE 0 END) as extern")
            ->selectRaw("SUM(CASE WHEN typ = 'auftragsvergabe' THEN 1 ELSE 0 END) as auftragsvergabe")
            ->selectRaw("SUM(CASE WHEN typ = 'nachtraeglich' THEN 1 ELSE 0 END) as nachtraeglich")
            ->selectRaw("SUM(CASE WHEN status = 'Abgelehnt' THEN 1 ELSE 0 END) as abgelehnt")
            ->selectRaw("SUM(CASE WHEN status = 'Bestellt' THEN 1 ELSE 0 END) as bestellt")
            ->selectRaw('COALESCE(SUM('.$betragSpalte.'), 0) as summe')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Bestellt' THEN ".$betragSpalte.' ELSE 0 END), 0) as summe_bestellt')
            ->groupByRaw($bucket)
            ->get();

        $aggregat = [];
        foreach ($rows as $row) {
            $key = $row->bucket === null || $row->bucket === '' ? 'ohne' : (int) $row->bucket;
            $aggregat[$key] = $this->leereReihe();
            $aggregat[$key]['anzahl'] = (int) $row->anzahl;
            $aggregat[$key]['intern'] = (int) $row->intern;
            $aggregat[$key]['extern'] = (int) $row->extern;
            $aggregat[$key]['auftragsvergabe'] = (int) $row->auftragsvergabe;
            $aggregat[$key]['nachtraeglich'] = (int) $row->nachtraeglich;
            $aggregat[$key]['abgelehnt'] = (int) $row->abgelehnt;
            $aggregat[$key]['bestellt'] = (int) $row->bestellt;
            $aggregat[$key]['summe'] = round((float) $row->summe, 2);
            $aggregat[$key]['summe_bestellt'] = round((float) $row->summe_bestellt, 2);
        }

        return $aggregat;
    }

    /**
     * @param  Builder<BestellungHistorie>|Builder<Bestellung>  $query
     * @return array<string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>
     */
    private function statusAggregieren(Builder $query, string $betragSpalte): array
    {
        $rows = (clone $query)
            ->select('status')
            ->selectRaw('COUNT(*) as anzahl')
            ->selectRaw('COALESCE(SUM('.$betragSpalte.'), 0) as summe')
            ->groupBy('status')
            ->get();

        $aggregat = [];
        foreach ($rows as $row) {
            $status = $row->status instanceof BackedEnum ? $row->status->value : (string) $row->status;
            $aggregat[$status] = $this->leereReihe();
            $aggregat[$status]['anzahl'] = (int) $row->anzahl;
            $aggregat[$status]['summe'] = round((float) $row->summe, 2);
        }

        return $aggregat;
    }

    /**
     * @param  array<int|string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>  $links
     * @param  array<int|string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>  $rechts
     * @return array<int|string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>
     */
    private function addieren(array $links, array $rechts): array
    {
        foreach ($rechts as $key => $reihe) {
            if (! isset($links[$key])) {
                $links[$key] = $reihe;

                continue;
            }

            foreach (['anzahl', 'intern', 'extern', 'auftragsvergabe', 'nachtraeglich', 'abgelehnt', 'bestellt', 'summe', 'summe_bestellt'] as $feld) {
                $links[$key][$feld] += $reihe[$feld];
            }

            $links[$key]['summe'] = round($links[$key]['summe'], 2);
            $links[$key]['summe_bestellt'] = round($links[$key]['summe_bestellt'], 2);
        }

        return $links;
    }

    /**
     * @param  array<int|string, array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>  $aggregat
     * @return list<array{key: int|string, label: string, anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>
     */
    private function reihen(array $aggregat, bool $nachJahr): array
    {
        if (! $nachJahr) {
            $monate = [];
            for ($monat = 1; $monat <= 12; $monat++) {
                $monate[] = [
                    'key' => $monat,
                    'label' => $this->monatsname($monat),
                    ...($aggregat[$monat] ?? $this->leereReihe()),
                ];
            }

            if (isset($aggregat['ohne']) && $aggregat['ohne']['anzahl'] > 0) {
                $monate[] = ['key' => 'ohne', 'label' => 'Ohne Datum', ...$aggregat['ohne']];
            }

            return $monate;
        }

        ksort($aggregat);
        $reihen = [];
        foreach ($aggregat as $key => $reihe) {
            if ($reihe['anzahl'] === 0) {
                continue;
            }

            $reihen[] = [
                'key' => $key,
                'label' => $key === 'ohne' ? 'Ohne Jahr' : (string) $key,
                ...$reihe,
            ];
        }

        return $reihen;
    }

    /**
     * @param  list<array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}>  $reihen
     * @return array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}
     */
    private function kennzahlen(array $reihen): array
    {
        $summe = $this->leereReihe();
        foreach ($reihen as $reihe) {
            foreach (array_keys($summe) as $feld) {
                $summe[$feld] += $reihe[$feld];
            }
        }

        $summe['summe'] = round($summe['summe'], 2);
        $summe['summe_bestellt'] = round($summe['summe_bestellt'], 2);

        return $summe;
    }

    /**
     * @param  array<string, array{anzahl: int, summe: float}>  $aggregat
     * @return list<array{label: string, anzahl: int, summe: float}>
     */
    private function statusListe(array $aggregat): array
    {
        $reihenfolge = [
            'Bestellt',
            'Abgelehnt',
            'Freigegeben',
            'Zur Freigabe',
            'Zur 2. Freigabe',
            'Entwurf',
            self::GELOESCHT,
        ];

        $liste = [];
        foreach ($reihenfolge as $status) {
            if (! isset($aggregat[$status])) {
                continue;
            }

            $liste[] = [
                'label' => $status === self::GELOESCHT ? 'Gelöscht' : $status,
                'anzahl' => $aggregat[$status]['anzahl'],
                'summe' => $aggregat[$status]['summe'],
            ];
            unset($aggregat[$status]);
        }

        foreach ($aggregat as $status => $reihe) {
            $liste[] = [
                'label' => $status,
                'anzahl' => $reihe['anzahl'],
                'summe' => $reihe['summe'],
            ];
        }

        return $liste;
    }

    /**
     * @return array{anzahl: int, intern: int, extern: int, auftragsvergabe: int, nachtraeglich: int, abgelehnt: int, bestellt: int, summe: float, summe_bestellt: float}
     */
    private function leereReihe(): array
    {
        return [
            'anzahl' => 0,
            'intern' => 0,
            'extern' => 0,
            'auftragsvergabe' => 0,
            'nachtraeglich' => 0,
            'abgelehnt' => 0,
            'bestellt' => 0,
            'summe' => 0.0,
            'summe_bestellt' => 0.0,
        ];
    }

    private function monatsAusdruck(string $spalte): string
    {
        if (! in_array($spalte, ['erfasst_am', 'created_at'], true)) {
            throw new InvalidArgumentException('Unbekannte Datumsspalte.');
        }

        return match (DB::connection()->getDriverName()) {
            'sqlite' => "cast(strftime('%m', {$spalte}) as integer)",
            'pgsql' => "cast(extract(month from {$spalte}) as integer)",
            default => "month({$spalte})",
        };
    }

    private function monatsname(int $monat): string
    {
        return [
            1 => 'Januar',
            2 => 'Februar',
            3 => 'März',
            4 => 'April',
            5 => 'Mai',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'August',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Dezember',
        ][$monat];
    }
}
