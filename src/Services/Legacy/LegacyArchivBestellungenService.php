<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Services\Legacy;

use App\Models\User;
use App\Services\IntranetLegacyService;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Illuminate\Support\Facades\Cache;
use Throwable;

class LegacyArchivBestellungenService
{
    public function __construct(
        private readonly IntranetLegacyService $legacy,
        private readonly LegacyOffeneBestellungenImportService $import,
    ) {}

    public function legacyId(User $user): ?int
    {
        $id = (int) ($user->legacy_id ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * @return array{
     *     ohneKonto: bool,
     *     fehler: ?string,
     *     data: list<array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     per_page: int
     * }
     */
    public function liste(User $user, string $search, string $status, int $page): array
    {
        $leer = $this->leereListe();
        $legacyId = $this->legacyId($user);
        if ($legacyId === null) {
            return [...$leer, 'ohneKonto' => true];
        }

        $search = trim($search);
        $page = max(1, $page);

        try {
            if ($search === '') {
                $seite = $this->legacy->getAbgeschlosseneBestellungen($legacyId, '', $status, $page);

                return $this->anreichern($seite['data'], $seite['total'], $seite['page'], $seite['per_page']);
            }

            $treffer = $this->passendeZeilen($legacyId, $search, $status);
        } catch (Throwable) {
            return [
                ...$leer,
                'fehler' => 'Die alten Bestellungen sind gerade nicht erreichbar. Bitte versuchen Sie es später erneut.',
            ];
        }

        $perPage = 20;
        $slice = array_slice($treffer, ($page - 1) * $perPage, $perPage);

        return $this->anreichern($slice, count($treffer), $page, $perPage);
    }

    /**
     * @return array{status: string, message: string, nummer: ?string}
     */
    public function importieren(User $user, int $legacyBestellungId): array
    {
        $legacyId = $this->legacyId($user);
        if ($legacyId === null) {
            return ['status' => 'ohneKonto', 'message' => '', 'nummer' => null];
        }

        try {
            $payload = $this->legacy->getAbgeschlosseneBestellung($legacyId, $legacyBestellungId);
        } catch (Throwable) {
            return ['status' => 'fehler', 'message' => 'Die Bestellung konnte nicht geladen werden.', 'nummer' => null];
        }

        if ($payload === null) {
            return ['status' => 'fehlt', 'message' => 'Die Bestellung wurde nicht gefunden.', 'nummer' => null];
        }

        if ((int) ($payload['user_id'] ?? 0) !== $legacyId) {
            return ['status' => 'fremd', 'message' => 'Diese Bestellung gehört nicht zu Ihrem bisherigen Konto.', 'nummer' => null];
        }

        $result = $this->import->importArchiv([$payload], function (string $kind, int $id): ?string {
            try {
                return $this->legacy->downloadBestellungenExportFile($kind, $id);
            } catch (Throwable) {
                return null;
            }
        });

        if ($result['imported'] !== []) {
            $nummer = $result['imported'][0];

            return ['status' => 'imported', 'message' => 'Bestellung '.$nummer.' wurde übernommen.', 'nummer' => $nummer];
        }

        $reason = $result['skipped'][0]['reason'] ?? 'Die Bestellung wurde nicht übernommen.';

        return [
            'status' => 'skipped',
            'message' => $reason,
            'nummer' => $result['skipped'][0]['nummer'] ?? null,
        ];
    }

    /**
     * Die Legacy-API vergleicht Lieferantennamen in Oracle case-sensitiv.
     * Die Listenzeilen enthalten den Namen bereits, deshalb filtert die Suche hier.
     *
     * @return list<array<string, mixed>>
     */
    private function passendeZeilen(int $legacyId, string $search, string $status): array
    {
        $treffer = [];
        foreach ($this->alleZeilen($legacyId, $status) as $row) {
            if ($this->zeilePasst($row, $search)) {
                $treffer[] = $row;
            }
        }

        return $treffer;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function alleZeilen(int $legacyId, string $status): array
    {
        $laden = function () use ($legacyId, $status): array {
            $perPage = 50;
            $page = 1;
            $alle = [];
            $total = 0;

            do {
                $seite = $this->legacy->getAbgeschlosseneBestellungen($legacyId, '', $status, $page, $perPage);
                $total = (int) $seite['total'];
                foreach ($seite['data'] as $row) {
                    if (is_array($row)) {
                        $alle[] = $row;
                    }
                }
                $page++;
            } while (count($alle) < $total && $seite['data'] !== [] && $page <= 40);

            return $alle;
        };

        if (app()->runningUnitTests()) {
            return $laden();
        }

        return Cache::remember(
            'bestellungen.alte.'.$legacyId.'.'.md5($status),
            60,
            $laden,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function zeilePasst(array $row, string $search): bool
    {
        $needle = mb_strtolower(preg_replace('/\s+/u', ' ', trim($search)) ?? '', 'UTF-8');
        if ($needle === '') {
            return true;
        }

        $haystack = mb_strtolower(preg_replace('/\s+/u', ' ', implode(' ', [
            (string) ($row['nummer'] ?? ''),
            (string) ($row['lieferantenname'] ?? ''),
            (string) ($row['lieferantennummer'] ?? ''),
            (string) ($row['positionen'] ?? ''),
        ])) ?? '', 'UTF-8');

        return str_contains($haystack, $needle);
    }

    /**
     * @param  list<mixed>  $rows
     * @return array{ohneKonto: bool, fehler: ?string, data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    private function anreichern(array $rows, int $total, int $page, int $perPage): array
    {
        $ids = collect($rows)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        $vorhanden = $ids === []
            ? collect()
            : Bestellung::withTrashed()->whereIn('legacy_id', $ids)->get(['id', 'legacy_id', 'deleted_at'])->keyBy(fn (Bestellung $bestellung): int => (int) $bestellung->legacy_id);

        $data = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lokal = $vorhanden->get((int) ($row['id'] ?? 0));
            $row['bereits'] = $lokal !== null;
            $row['lokal_id'] = $lokal !== null && $lokal->deleted_at === null ? (int) $lokal->id : null;
            $data[] = $row;
        }

        return [
            'ohneKonto' => false,
            'fehler' => null,
            'data' => $data,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * @return array{ohneKonto: bool, fehler: ?string, data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    private function leereListe(): array
    {
        return [
            'ohneKonto' => false,
            'fehler' => null,
            'data' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 20,
        ];
    }
}
