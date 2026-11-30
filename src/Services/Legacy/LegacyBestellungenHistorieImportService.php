<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Services\Legacy;

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Illuminate\Support\Carbon;

class LegacyBestellungenHistorieImportService
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{written: int}
     */
    public function import(array $rows): array
    {
        if ($rows === []) {
            return ['written' => 0];
        }

        $users = $this->usersByLegacyId($rows);
        $now = now();
        $payload = [];

        foreach ($rows as $row) {
            if (! isset($row['id'])) {
                continue;
            }

            $legacyUserId = $this->intOrNull($row['legacy_user_id'] ?? null);
            $payload[] = [
                'legacy_id' => (int) $row['id'],
                'nummer' => filled($row['nummer'] ?? null) ? (string) $row['nummer'] : null,
                'status' => (string) ($row['status'] ?? ''),
                'typ' => filled($row['typ'] ?? null) ? (string) $row['typ'] : null,
                'haushaltsjahr' => (int) ($row['haushaltsjahr'] ?? 0),
                'erfasst_am' => $this->timestamp($row['erfasst_am'] ?? null),
                'abgeschlossen_am' => $this->timestamp($row['abgeschlossen_am'] ?? null),
                'kostenstelle' => filled($row['kostenstelle'] ?? null) ? (string) $row['kostenstelle'] : null,
                'lieferantennummer' => filled($row['lieferantennummer'] ?? null) ? (string) $row['lieferantennummer'] : null,
                'legacy_user_id' => $legacyUserId,
                'legacy_besteller_id' => $this->intOrNull($row['legacy_besteller_id'] ?? null),
                'legacy_freigeber_id' => $this->intOrNull($row['legacy_freigeber_id'] ?? null),
                'user_id' => $legacyUserId !== null ? ($users[$legacyUserId] ?? null) : null,
                'gruppen' => $this->json($row['gruppen'] ?? null),
                'kontierung' => $this->json($row['kontierung'] ?? null),
                'betrag' => round((float) ($row['betrag'] ?? 0), 2),
                'positionen_anzahl' => (int) ($row['positionen_anzahl'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($payload === []) {
            return ['written' => 0];
        }

        BestellungHistorie::query()->upsert(
            $payload,
            ['legacy_id'],
            [
                'nummer',
                'status',
                'typ',
                'haushaltsjahr',
                'erfasst_am',
                'abgeschlossen_am',
                'kostenstelle',
                'lieferantennummer',
                'legacy_user_id',
                'legacy_besteller_id',
                'legacy_freigeber_id',
                'user_id',
                'gruppen',
                'kontierung',
                'betrag',
                'positionen_anzahl',
                'updated_at',
            ],
        );

        return ['written' => count($payload)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, int>
     */
    private function usersByLegacyId(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = $this->intOrNull($row['legacy_user_id'] ?? null);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn('legacy_id', array_values(array_unique($ids)))
            ->pluck('id', 'legacy_id')
            ->mapWithKeys(fn (mixed $id, mixed $legacyId): array => [(int) $legacyId => (int) $id])
            ->all();
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        return (int) $value;
    }

    private function timestamp(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value)->toDateTimeString();
    }

    private function json(mixed $value): ?string
    {
        if (! is_array($value)) {
            return null;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE) ?: null;
    }
}
