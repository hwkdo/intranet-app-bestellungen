<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Services\Legacy;

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Enums\AktionTyp;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungTyp;
use Hwkdo\IntranetAppBestellungen\Models\Aktion;
use Hwkdo\IntranetAppBestellungen\Models\Angebot;
use Hwkdo\IntranetAppBestellungen\Models\Art;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\Notiz;
use Hwkdo\IntranetAppBestellungen\Models\Position;
use Hwkdo\IntranetAppBestellungen\Services\AngebotsregelService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LegacyOffeneBestellungenImportService
{
    /** @var array<int, int> */
    private array $usersByLegacyId = [];

    /** @var array<string, int> */
    private array $artIdsByLabel = [];

    private bool $archiv = false;

    public function __construct(private readonly AngebotsregelService $angebotsregeln) {}

    /**
     * @param  list<array<string, mixed>>  $orders
     * @param  null|callable(string, int): ?string  $files  kind positionen|angebote, legacy id, PDF-Bytes
     * @return array{
     *     imported: list<string>,
     *     skipped: list<array{nummer: string, reason: string}>,
     *     warnings: list<string>
     * }
     */
    public function import(array $orders, bool $dryRun = false, ?callable $files = null): array
    {
        $this->usersByLegacyId = $this->loadUsers($orders);
        $this->artIdsByLabel = Art::query()
            ->pluck('id', 'bezeichnung')
            ->mapWithKeys(fn (mixed $id, string $label): array => [mb_strtolower(trim($label)) => (int) $id])
            ->all();

        $imported = [];
        $skipped = [];
        $warnings = [];

        foreach ($orders as $order) {
            $nummer = trim((string) ($order['nummer'] ?? ''));
            $result = $this->importOne($order, $dryRun, $files);
            if ($result['status'] === 'imported') {
                $imported[] = $nummer;
                if ($this->archiv) {
                    $indexWarnung = $this->suchindexWarnung($nummer);
                    if ($indexWarnung !== null) {
                        $result['warnings'][] = $indexWarnung;
                    }
                }
            } else {
                $skipped[] = ['nummer' => $nummer, 'reason' => $result['reason']];
            }
            foreach ($result['warnings'] as $warning) {
                $warnings[] = $nummer.': '.$warning;
            }
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'warnings' => $warnings,
        ];
    }

    /**
     * Übernimmt abgeschlossene Legacy-Bestellungen, ohne den V3-Lieferantenzähler zu erhöhen.
     *
     * @param  list<array<string, mixed>>  $orders
     * @param  null|callable(string, int): ?string  $files
     * @return array{
     *     imported: list<string>,
     *     skipped: list<array{nummer: string, reason: string}>,
     *     warnings: list<string>
     * }
     */
    public function importArchiv(array $orders, ?callable $files = null): array
    {
        $this->archiv = true;

        try {
            return $this->import($orders, false, $files);
        } finally {
            $this->archiv = false;
        }
    }

    /**
     * @param  array<string, mixed>  $order
     * @param  null|callable(string, int): ?string  $files
     * @return array{status: string, reason: string, warnings: list<string>}
     */
    private function importOne(array $order, bool $dryRun, ?callable $files): array
    {
        $nummer = trim((string) ($order['nummer'] ?? ''));
        $warnings = [];

        if ($nummer === '') {
            return ['status' => 'skipped', 'reason' => 'Nummer fehlt', 'warnings' => []];
        }

        if (filled($order['_error'] ?? null)) {
            return ['status' => 'skipped', 'reason' => 'Legacy-Export: '.$order['_error'], 'warnings' => []];
        }

        $status = BestellungStatus::tryFrom((string) ($order['status'] ?? ''));
        $typ = BestellungTyp::tryFrom((string) ($order['typ'] ?? ''));
        if ($this->archiv) {
            if ($status === null || ! in_array($status, [BestellungStatus::Bestellt, BestellungStatus::Abgelehnt], true)) {
                return ['status' => 'skipped', 'reason' => 'Status wird nicht übernommen', 'warnings' => []];
            }
            $typ ??= BestellungTyp::Extern;
            if (! in_array($typ, [BestellungTyp::Intern, BestellungTyp::Extern], true)) {
                return ['status' => 'skipped', 'reason' => 'Typ wird nicht übernommen', 'warnings' => []];
            }
        } else {
            if ($status === null || ! in_array($status, [BestellungStatus::ZurFreigabe, BestellungStatus::Freigegeben, BestellungStatus::ZurZweitenFreigabe], true)) {
                return ['status' => 'skipped', 'reason' => 'Status wird nicht übernommen', 'warnings' => []];
            }
            if ($typ === null || ! in_array($typ, [BestellungTyp::Intern, BestellungTyp::Extern], true)) {
                return ['status' => 'skipped', 'reason' => 'Typ wird nicht übernommen', 'warnings' => []];
            }
        }

        if (Bestellung::withTrashed()->where('nummer', $nummer)->exists()) {
            return ['status' => 'skipped', 'reason' => 'Nummer existiert bereits', 'warnings' => []];
        }

        $legacyId = $this->legacyId($order['id'] ?? null);
        if ($legacyId !== null && Bestellung::withTrashed()->where('legacy_id', $legacyId)->exists()) {
            return ['status' => 'skipped', 'reason' => 'Legacy-ID existiert bereits', 'warnings' => []];
        }

        $userId = $this->localUserId($order['user_id'] ?? null);
        if ($userId === null) {
            return ['status' => 'skipped', 'reason' => 'Anforderer fehlt im neuen System (legacy_id '.$this->legacyId($order['user_id'] ?? null).')', 'warnings' => []];
        }

        $freigeberId = $this->localUserId($order['freigeber_id'] ?? null);
        if ($status->isFreigabePending() && ($order['freigeber_id'] ?? null) && $freigeberId === null) {
            $warnings[] = 'Freigeber legacy_id '.$this->legacyId($order['freigeber_id']).' ist nicht zugeordnet';
        }

        $bestellerId = $this->localUserId($order['besteller_id'] ?? null);
        $internerEmpfaengerId = null;
        if ($typ === BestellungTyp::Intern) {
            $internerEmpfaengerId = $bestellerId;
            if ($internerEmpfaengerId === null) {
                return ['status' => 'skipped', 'reason' => 'Interner Besteller fehlt im neuen System (legacy_id '.$this->legacyId($order['besteller_id'] ?? null).')', 'warnings' => $warnings];
            }
        }

        if ($dryRun) {
            return ['status' => 'imported', 'reason' => '', 'warnings' => $warnings];
        }

        Bestellung::withoutSyncingToSearch(function () use ($order, $nummer, $status, $typ, $userId, $freigeberId, $internerEmpfaengerId, $files, &$warnings): void {
            Position::withoutEvents(function () use ($order, $nummer, $status, $typ, $userId, $freigeberId, $internerEmpfaengerId, $files, &$warnings): void {
                Aktion::withoutEvents(function () use ($order, $nummer, $status, $typ, $userId, $freigeberId, $internerEmpfaengerId, $files, &$warnings): void {
                    DB::transaction(function () use ($order, $nummer, $status, $typ, $userId, $freigeberId, $internerEmpfaengerId, $files, &$warnings): void {
                        $this->persist($order, $nummer, $status, $typ, $userId, $freigeberId, $internerEmpfaengerId, $files, $warnings);
                    });
                });
            });
        });

        return ['status' => 'imported', 'reason' => '', 'warnings' => $warnings];
    }

    /**
     * @param  array<string, mixed>  $order
     * @param  null|callable(string, int): ?string  $files
     * @param  list<string>  $warnings
     */
    private function persist(
        array $order,
        string $nummer,
        BestellungStatus $status,
        BestellungTyp $typ,
        int $userId,
        ?int $freigeberId,
        ?int $internerEmpfaengerId,
        ?callable $files,
        array &$warnings,
    ): void {
        $lieferant = is_array($order['lieferant'] ?? null) ? $order['lieferant'] : [];
        $anschrift = array_filter([
            'strasse' => $lieferant['strasse'] ?? null,
            'hausnummer' => $lieferant['hausnummer'] ?? null,
            'plz' => $lieferant['plz'] ?? null,
            'ort' => $lieferant['ort'] ?? null,
        ], fn (mixed $value): bool => filled($value));

        $bestellung = Bestellung::create([
            'legacy_id' => (int) $order['id'],
            'nummer' => $nummer,
            'status' => $status,
            'freigabe_stufe_aktuell' => $status === BestellungStatus::ZurZweitenFreigabe ? 2 : 1,
            'typ' => $typ,
            'haushaltsjahr' => (int) ($order['haushaltsjahr'] ?? now()->year),
            'kostenstelle' => (string) ($order['kostenstelle'] ?? ''),
            'lieferantennummer' => filled($order['lieferanten_id'] ?? null) ? (string) $order['lieferanten_id'] : null,
            'lieferantenname' => filled($lieferant['name'] ?? null) ? (string) $lieferant['name'] : null,
            'lieferanschrift' => $anschrift === [] ? null : $anschrift,
            'begruendung' => filled($order['begruendung'] ?? null) ? (string) $order['begruendung'] : null,
            'kontierung' => is_array($order['kontierung'] ?? null) ? $order['kontierung'] : null,
            'gruppen' => is_array($order['gruppen'] ?? null) ? $order['gruppen'] : null,
            'd3id' => filled($order['d3id'] ?? null) ? (string) $order['d3id'] : null,
            'd3_pushed_at' => filled($order['d3id'] ?? null) ? ($order['updated_at'] ?? now()) : null,
            'bestellt_at' => $status === BestellungStatus::Bestellt ? ($this->aktionZeitpunkt($order, 'bestellt') ?? ($order['updated_at'] ?? null)) : null,
            'user_id' => $userId,
            'freigeber_id' => $status->isFreigabePending() ? $freigeberId : null,
            'interner_empfaenger_user_id' => $internerEmpfaengerId,
            'lieferanschrift_user_id' => $this->localUserId($order['lieferanschrift_user_id'] ?? null),
            'gesamtbetrag' => 0,
            'created_at' => $order['created_at'] ?? now(),
            'updated_at' => $order['updated_at'] ?? now(),
        ]);

        foreach ((array) ($order['positionen'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $this->persistPosition($bestellung, $row, $files, $warnings);
        }

        $bestellung->refreshGesamtbetrag();

        if (! in_array($status, [BestellungStatus::Bestellt, BestellungStatus::Abgelehnt], true)) {
            $this->ensureBestellbar($bestellung, $userId, $warnings);
        }

        foreach ((array) ($order['angebote'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $this->persistAngebot($bestellung, $row, $userId, $files, $warnings);
        }

        $this->ensureBestellbar($bestellung, $userId, $warnings);

        foreach ((array) ($order['notizen'] ?? []) as $row) {
            if (! is_array($row) || ! filled($row['text'] ?? null)) {
                continue;
            }
            $noteUserId = $this->localUserId($row['user_id'] ?? null) ?? $userId;
            Notiz::create([
                'bestellung_id' => $bestellung->getKey(),
                'user_id' => $noteUserId,
                'text' => (string) $row['text'],
                'an_d3_gesendet' => filled($bestellung->d3id),
                'created_at' => $row['created_at'] ?? now(),
                'updated_at' => $row['updated_at'] ?? now(),
            ]);
        }

        $this->persistAktionen($bestellung, $order, $userId);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  null|callable(string, int): ?string  $files
     * @param  list<string>  $warnings
     */
    private function persistPosition(Bestellung $bestellung, array $row, ?callable $files, array &$warnings): void
    {
        $bezeichnung = trim((string) ($row['bezeichnung'] ?? ''));
        if ($bezeichnung === '') {
            $bezeichnung = filled($row['file'] ?? null) ? (string) $row['file'] : 'Position';
        }

        $position = Position::create([
            'bestellung_id' => $bestellung->getKey(),
            'art_id' => $this->artId(is_array($row['art'] ?? null) ? $row['art'] : null),
            'nr' => (int) ($row['nr'] ?? 1),
            'menge' => $row['menge'] ?? 1,
            'einheit' => filled($row['einheit'] ?? null) ? (string) $row['einheit'] : null,
            'art_nr' => filled($row['art_nr'] ?? null) ? (string) $row['art_nr'] : null,
            'oberbegriff' => filled($row['oberbegriff'] ?? null) ? (string) $row['oberbegriff'] : null,
            'bezeichnung' => $bezeichnung,
            'preis' => $row['preis'] ?? 0,
            'anlagen' => is_array($row['anlagen'] ?? null) ? $row['anlagen'] : null,
            'created_at' => $row['created_at'] ?? now(),
            'updated_at' => $row['updated_at'] ?? now(),
        ]);

        if (! ($row['has_file'] ?? false) || $files === null || ! isset($row['id'])) {
            return;
        }

        $bytes = $files('positionen', (int) $row['id']);
        if (! is_string($bytes) || $bytes === '') {
            $warnings[] = 'Positionsdatei '.$row['id'].' fehlt';

            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'benpos');
        if ($tmp === false) {
            $warnings[] = 'Positionsdatei '.$row['id'].' konnte nicht zwischengespeichert werden';

            return;
        }

        file_put_contents($tmp, $bytes);

        try {
            $name = basename((string) ($row['file'] ?? 'position.pdf'));
            $media = $position->addMedia($tmp)
                ->usingFileName($name)
                ->toMediaCollection('position_pdf');
            $position->forceFill(['file' => $media->getPathRelativeToRoot()])->save();
        } catch (\Throwable $e) {
            $warnings[] = 'Positionsdatei '.$row['id'].' wurde nicht übernommen: '.$e->getMessage();
            @unlink($tmp);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  null|callable(string, int): ?string  $files
     * @param  list<string>  $warnings
     */
    private function persistAngebot(Bestellung $bestellung, array $row, int $userId, ?callable $files, array &$warnings): void
    {
        $bytes = null;
        if (($row['has_file'] ?? false) && $files !== null && isset($row['id'])) {
            $bytes = $files('angebote', (int) $row['id']);
            if (! is_string($bytes) || $bytes === '') {
                $warnings[] = 'Angebotsdatei '.$row['id'].' fehlt';
                $bytes = null;
            }
        }

        if ($bytes === null && ! filled($row['d3id'] ?? null)) {
            return;
        }

        $relative = null;
        if (is_string($bytes) && $bytes !== '') {
            $name = 'legacy-angebot-'.(int) $row['id'].'.pdf';
            $relative = 'bestellungen/angebote/'.$bestellung->getKey().'/'.$name;
            Storage::disk('local')->put($relative, $bytes);
        }

        Angebot::create([
            'bestellung_id' => $bestellung->getKey(),
            'user_id' => $userId,
            'typ' => 'angebot',
            'nummer' => filled($row['nummer'] ?? null) ? (string) $row['nummer'] : null,
            'pdf_path' => $relative,
            'd3id' => filled($row['d3id'] ?? null) ? (string) $row['d3id'] : null,
            'd3_pushed_at' => filled($row['d3id'] ?? null) ? ($row['updated_at'] ?? now()) : null,
            'extraction_status' => 'done',
            'extraction_source' => 'legacy',
            'extracted_at' => now(),
            'created_at' => $row['created_at'] ?? now(),
            'updated_at' => $row['updated_at'] ?? now(),
        ]);
    }

    /**
     * @param  list<string>  $warnings
     */
    private function ensureBestellbar(Bestellung $bestellung, int $userId, array &$warnings): void
    {
        $bestellung->unsetRelation('angebote');
        if ($this->angebotsregeln->istFreigabeReady($bestellung)) {
            return;
        }

        $auswertung = $this->angebotsregeln->auswertung($bestellung);
        if (! $auswertung->ausnahmeErlaubt) {
            $warnings[] = 'Vergleichsangebote reichen für die Angebotsregel nicht';

            return;
        }

        Angebot::create([
            'bestellung_id' => $bestellung->getKey(),
            'user_id' => $userId,
            'typ' => 'begruendung',
            'begruendung' => 'Im bisherigen Intranet bereits freigegeben. Die Vergleichsangebote liegen im DMS; lokal waren weniger Angebote hinterlegt, als die Regel im neuen Intranet verlangt.',
            'extraction_status' => 'done',
            'extraction_source' => 'legacy',
            'extracted_at' => now(),
        ]);
        $warnings[] = 'Ausnahmebegründung ergänzt, damit die Bestellung abgeschickt werden kann';
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function persistAktionen(Bestellung $bestellung, array $order, int $fallbackUserId): void
    {
        $seenFreigabe = false;
        foreach ((array) ($order['aktionen'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $typ = $this->aktionTyp((string) ($row['aktion'] ?? ''));
            if ($typ === null) {
                continue;
            }
            if ($typ === AktionTyp::Freigegeben) {
                $seenFreigabe = true;
            }
            Aktion::create([
                'bestellung_id' => $bestellung->getKey(),
                'user_id' => $this->localUserId($row['user_id'] ?? null),
                'typ' => $typ,
                'nachricht' => null,
                'payload' => ['legacy' => true],
                'created_at' => $this->aktionTime($row) ?? $bestellung->created_at,
                'updated_at' => $this->aktionTime($row) ?? $bestellung->created_at,
            ]);
        }

        if (! $seenFreigabe && $bestellung->status === BestellungStatus::Freigegeben) {
            Aktion::create([
                'bestellung_id' => $bestellung->getKey(),
                'user_id' => $this->localUserId($order['freigabe1_done_id'] ?? null) ?? $fallbackUserId,
                'typ' => AktionTyp::Freigegeben,
                'payload' => ['legacy' => true, 'abgeleitet' => true],
                'created_at' => $bestellung->created_at,
                'updated_at' => $bestellung->created_at,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $orders
     * @return array<int, int>
     */
    private function loadUsers(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach (['user_id', 'freigeber_id', 'besteller_id', 'lieferanschrift_user_id', 'freigabe1_done_id', 'freigabe2_done_id'] as $key) {
                $id = $this->legacyId($order[$key] ?? null);
                if ($id !== null) {
                    $ids[] = $id;
                }
            }
            foreach ((array) ($order['notizen'] ?? []) as $row) {
                if (is_array($row)) {
                    $id = $this->legacyId($row['user_id'] ?? null);
                    if ($id !== null) {
                        $ids[] = $id;
                    }
                }
            }
            foreach ((array) ($order['aktionen'] ?? []) as $row) {
                if (is_array($row)) {
                    $id = $this->legacyId($row['user_id'] ?? null);
                    if ($id !== null) {
                        $ids[] = $id;
                    }
                }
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

    private function localUserId(mixed $legacyId): ?int
    {
        $id = $this->legacyId($legacyId);

        return $id === null ? null : ($this->usersByLegacyId[$id] ?? null);
    }

    private function legacyId(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>|null  $art
     */
    private function artId(?array $art): ?int
    {
        if ($art === null) {
            return null;
        }

        foreach (['id_intern', 'beschreibung'] as $key) {
            $label = mb_strtolower(trim((string) ($art[$key] ?? '')));
            if ($label !== '' && isset($this->artIdsByLabel[$label])) {
                return $this->artIdsByLabel[$label];
            }
        }

        return null;
    }

    private function aktionTyp(string $legacy): ?AktionTyp
    {
        return match ($legacy) {
            'erstellt' => AktionTyp::Erstellt,
            'freigegeben' => AktionTyp::Freigegeben,
            'weitergeleitet' => AktionTyp::Weitergeleitet,
            'abgelehnt' => AktionTyp::Abgelehnt,
            'bestellt' => AktionTyp::Bestellt,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function suchindexWarnung(string $nummer): ?string
    {
        $bestellung = Bestellung::query()->where('nummer', $nummer)->first();
        if ($bestellung === null) {
            return null;
        }

        try {
            $bestellung->searchable();
        } catch (\Throwable $e) {
            return 'Suchindex: '.$e->getMessage();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function aktionZeitpunkt(array $order, string $aktion): ?string
    {
        foreach (array_reverse((array) ($order['aktionen'] ?? [])) as $row) {
            if (! is_array($row) || ($row['aktion'] ?? null) !== $aktion) {
                continue;
            }

            return $this->aktionTime($row);
        }

        return null;
    }

    private function aktionTime(array $row): ?string
    {
        $time = $row['time'] ?? null;
        if (is_array($time) && isset($time['date']) && is_string($time['date'])) {
            return $time['date'];
        }
        if (is_string($time) && $time !== '') {
            return $time;
        }

        return null;
    }
}
