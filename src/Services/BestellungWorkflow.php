<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Services;

use App\Models\User;
use Hwkdo\D3RestLaravel\Client as D3Client;
use Hwkdo\IntranetAppBestellungen\Enums\AktionTyp;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Exceptions\WorkflowException;
use Hwkdo\IntranetAppBestellungen\Models\Aktion;
use Hwkdo\IntranetAppBestellungen\Models\Auftragszeile;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Hwkdo\IntranetAppBestellungen\Notifications\BestellungAbgelehntNotification;
use Hwkdo\IntranetAppBestellungen\Notifications\BestellungBestelltNotification;
use Hwkdo\IntranetAppBestellungen\Notifications\BestellungFreigegebenNotification;
use Hwkdo\IntranetAppBestellungen\Notifications\BestellungZurBestellungNotification;
use Hwkdo\IntranetAppBestellungen\Notifications\BestellungZurFreigabeNotification;
use Hwkdo\IntranetAppBestellungen\Services\D3\AngebotD3Service;
use Hwkdo\IntranetAppBestellungen\Services\D3\BestellscheinD3Service;
use Hwkdo\IntranetAppBestellungen\Services\D3\KassenbonRechnungD3Service;
use Hwkdo\IntranetAppBestellungen\Services\Pdf\AuftragsschreibenDaten;
use Hwkdo\IntranetAppBestellungen\Support\BestellungDashboardBroadcaster;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BestellungWorkflow
{
    public function __construct(
        private readonly WertgrenzenService $wertgrenzen,
        private readonly AngebotsregelService $angebotsregeln,
        private readonly BestellscheinD3Service $bestellscheinD3Service,
        private readonly AngebotD3Service $angebotD3Service,
        private readonly KassenbonRechnungD3Service $kassenbonRechnungD3Service,
        private readonly AuftragsschreibenDaten $auftragsschreibenDaten,
    ) {}

    public function einreichen(Bestellung $bestellung, User $user, ?int $freigeberId = null): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::Entwurf]);
        $this->ensureAuftragszeilenVollstaendig($bestellung);

        // Prüfen ob der User in dieser Betragsklasse bestellen darf
        if (! $this->wertgrenzen->darfBestellen($user, (float) $bestellung->gesamtbetrag)) {
            throw new WorkflowException(
                'Sie sind nicht berechtigt, in dieser Betragsklasse zu bestellen.',
            );
        }

        if (! $this->angebotsregeln->istFreigabeReady($bestellung)) {
            throw new WorkflowException('Es fehlen erforderliche Vergleichsangebote oder eine Begründung.');
        }

        if ($freigeberId !== null) {
            $bestellung->freigeber_id = $freigeberId;
            $bestellung->save();
        }

        $pool = $this->wertgrenzen->freigeber1FuerBestellung($bestellung);
        if ($pool->isNotEmpty()) {
            $zulaessigeIds = $this->zulaessigeEinreichFreigeberIds($bestellung, $pool);

            if (! $bestellung->freigeber_id) {
                if (count($zulaessigeIds) === 1) {
                    $bestellung->freigeber_id = $zulaessigeIds[0];
                    $bestellung->save();
                } else {
                    throw new WorkflowException(
                        'Es konnte kein eindeutiger Freigeber ermittel werden. Bitte Freigeber auswählen',
                    );
                }
            }

            $freigeberIstImPool = in_array((int) $bestellung->freigeber_id, $zulaessigeIds, true);

            if (! $freigeberIstImPool) {
                throw new WorkflowException(
                    'Der ausgewählte Freigeber ist für diese Bestellung nicht zulässig.',
                );
            }
        } elseif (! $bestellung->freigeber_id && $pool->isEmpty()) {
            if ($this->wertgrenzen->istFreigeber1NichtNoetig($bestellung)) {
                return $this->publishDashboard($this->transition(
                    $bestellung,
                    $user,
                    BestellungStatus::Freigegeben,
                    AktionTyp::Freigegeben,
                    'Kein Freigeber nötig (laut Regelwerk). Bestellung automatisch freigegeben.',
                ), $user);
            }

            throw new WorkflowException(
                'Die Bestellung kann nicht eingereicht werden: Für den Betrag ist kein Freigeber in den Wertgrenzen konfiguriert.',
            );
        }

        $result = $this->transition($bestellung, $user, BestellungStatus::ZurFreigabe, AktionTyp::ZurFreigabeEingereicht);
        $this->notifyFreigeberZurFreigabe($result);

        return $this->publishDashboard($result, $user);
    }

    public function weiterleiten(Bestellung $bestellung, User $user, int $neuerFreigeberId, ?string $nachricht = null): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::ZurFreigabe, BestellungStatus::ZurZweitenFreigabe]);
        $previousFreigeberId = $bestellung->freigeber_id !== null ? (int) $bestellung->freigeber_id : null;

        $result = DB::transaction(function () use ($bestellung, $user, $neuerFreigeberId, $nachricht): Bestellung {
            $bestellung->freigeber_id = $neuerFreigeberId;
            $bestellung->save();

            $this->logAktion($bestellung, $user, AktionTyp::Weitergeleitet, $nachricht, [
                'neuer_freigeber_id' => $neuerFreigeberId,
            ]);

            return $bestellung->refresh();
        });

        $this->notifyFreigeberZurFreigabe($result);

        return $this->publishDashboard($result, $user, $previousFreigeberId);
    }

    public function freigeben(Bestellung $bestellung, User $user, ?string $nachricht = null): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::ZurFreigabe, BestellungStatus::ZurZweitenFreigabe]);

        $result = DB::transaction(function () use ($bestellung, $user, $nachricht): Bestellung {
            if (
                $bestellung->status === BestellungStatus::ZurFreigabe
                && $this->wertgrenzen->zweiteFreigabeNoetig((float) $bestellung->gesamtbetrag)
            ) {
                $this->transition($bestellung, $user, BestellungStatus::ZurZweitenFreigabe, AktionTyp::ErstFreigegeben, $nachricht);

                // Freigeber 2 automatisch zuweisen
                $freigeber2 = $this->wertgrenzen->freigeber2FuerBestellung($bestellung)->first();
                if ($freigeber2) {
                    $bestellung->freigeber_id = $freigeber2->getKey();
                    $bestellung->save();
                } else {
                    $bestellung->freigeber_id = null;
                    $bestellung->save();
                }

                return $bestellung->refresh();
            }

            return $this->transition($bestellung, $user, BestellungStatus::Freigegeben, AktionTyp::Freigegeben, $nachricht);
        });

        if ($result->status === BestellungStatus::ZurZweitenFreigabe) {
            $this->notifyFreigeberZurFreigabe($result);
        }

        return $this->publishDashboard($result, $user);
    }

    public function ablehnen(Bestellung $bestellung, User $user, string $nachricht): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::ZurFreigabe, BestellungStatus::ZurZweitenFreigabe]);

        $result = $this->transition($bestellung, $user, BestellungStatus::Abgelehnt, AktionTyp::Abgelehnt, $nachricht);
        $this->notifyAnfordererAbgelehnt($result, $nachricht, $user);

        return $this->publishDashboard($result, $user);
    }

    public function vomInternenBestellerAblehnen(Bestellung $bestellung, User $user, string $nachricht): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::Freigegeben]);

        if (! $bestellung->istIntern() || (int) $bestellung->interner_empfaenger_user_id !== (int) $user->getKey()) {
            throw new WorkflowException('Sie sind nicht berechtigt, diese interne Bestellung abzulehnen.');
        }

        $grund = trim($nachricht);

        if (mb_strlen($grund) < 3) {
            throw new WorkflowException('Bitte geben Sie eine Begründung mit mindestens 3 Zeichen an.');
        }

        $result = $this->transition($bestellung, $user, BestellungStatus::Abgelehnt, AktionTyp::Abgelehnt, $grund);
        $this->notifyAnfordererAbgelehnt($result, $grund, $user);

        return $this->publishDashboard($result, $user);
    }

    public function bestellen(Bestellung $bestellung, User $user, ?string $nachricht = null): Bestellung
    {
        $this->ensureStatus($bestellung, [BestellungStatus::Freigegeben]);
        $this->ensureDarfBestellenAbschliessen($bestellung, $user);

        if (! $this->angebotsregeln->istFreigabeReady($bestellung)) {
            throw new WorkflowException(
                'Die Angebotsvoraussetzungen sind nicht erfüllt (Vergleichsangebote oder Ausnahme-Begründung).',
            );
        }

        $this->ensureAuftragszeilenVollstaendig($bestellung);

        if ($bestellung->istAuftragsvergabe() && ! $bestellung->istUnterschrieben()) {
            $bestellung->loadMissing('unterzeichner');
            $name = $bestellung->unterzeichner?->name;
            $wer = filled($name) ? $name : 'den Unterzeichner';

            throw new WorkflowException('Der Auftragsschein muss vor dem Bestellen unterschrieben werden (digital durch '.$wer.' oder als Scan).');
        }

        if ($bestellung->nutztAuftragsvorlage() && $this->auftragsschreibenDaten->vorlageFuer($bestellung) === null) {
            throw new WorkflowException('Für den Auftragsschein ist keine Vorlage gewählt.');
        }

        if (! filled($bestellung->auftragsschreiben_inhalt)) {
            $this->auftragsschreibenDaten->brieftextEinfrieren($bestellung);
        }

        if (! IntranetAppBestellungenSettings::resolvedAppSettings()->autoPushBeiBestellt) {
            $result = DB::transaction(function () use ($bestellung, $user, $nachricht): Bestellung {
                $bestellung->besteller_id = $user->getKey();
                $bestellung->bestellt_at = now();
                $bestellung->save();

                $this->transition($bestellung, $user, BestellungStatus::Bestellt, AktionTyp::Bestellt, $nachricht);

                return $bestellung->refresh();
            });

            return $this->publishDashboard($result, $user);
        }

        try {
            $this->angebotD3Service->pushPendingForBestellung($bestellung);

            $d3Id = $this->bestellscheinD3Service->push($bestellung, $user);
            if (! $d3Id) {
                throw new WorkflowException('Die D3-Übertragung des Bestellscheins ist fehlgeschlagen. Die Bestellung bleibt im Status "Freigegeben".');
            }
        } catch (WorkflowException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new WorkflowException('Die D3-Übertragung ist fehlgeschlagen. Die Bestellung bleibt im Status "Freigegeben": '.$e->getMessage());
        }

        $result = DB::transaction(function () use ($bestellung, $user, $nachricht): Bestellung {
            $bestellung->besteller_id = $user->getKey();
            $bestellung->bestellt_at = now();
            $bestellung->save();

            $this->transition($bestellung, $user, BestellungStatus::Bestellt, AktionTyp::Bestellt, $nachricht);

            return $bestellung->refresh();
        });

        return $this->publishDashboard($result, $user);
    }

    /**
     * Schließt eine nachträgliche Bestellung ohne Freigabe ab und überträgt BESTS und ZAHLB.
     * Bereits übertragene Dokumente werden bei einem erneuten Versuch ausgelassen.
     */
    public function nachtraeglichAbschliessen(Bestellung $bestellung, User $user): Bestellung
    {
        if (! $bestellung->istNachtraeglich()) {
            throw new WorkflowException('Nur nachträgliche Bestellungen können so abgeschlossen werden.');
        }

        $this->ensureStatus($bestellung, [BestellungStatus::Entwurf]);

        $bestellung->loadMissing('kassenbon');
        $kassenbon = $bestellung->kassenbon;
        if ($kassenbon === null) {
            throw new WorkflowException('Zur nachträglichen Bestellung fehlt der Kassenbon.');
        }

        try {
            if (! filled($bestellung->d3id)) {
                $d3Id = $this->bestellscheinD3Service->push($bestellung, $user);
                if (! $d3Id) {
                    throw new WorkflowException('Die D3-Übertragung des Bestellscheins ist fehlgeschlagen. Die Bestellung bleibt im Entwurf.');
                }
            }

            $rechnungId = $this->kassenbonRechnungD3Service->push($kassenbon->fresh() ?? $kassenbon, $user);
            if (! $rechnungId) {
                throw new WorkflowException('Die D3-Übertragung der Rechnung ist fehlgeschlagen. Die Bestellung bleibt im Entwurf.');
            }
        } catch (WorkflowException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new WorkflowException('Die D3-Übertragung ist fehlgeschlagen. Die Bestellung bleibt im Entwurf: '.$e->getMessage());
        }

        $bestellung->besteller_id = $user->getKey();
        $bestellung->bestellt_at = now();
        $bestellung->save();

        return $this->publishDashboard($this->transition(
            $bestellung,
            $user,
            BestellungStatus::Bestellt,
            AktionTyp::Bestellt,
            'Nachträgliche Bestellung abgeschlossen.',
        ), $user);
    }

    public function logAktion(
        Bestellung $bestellung,
        ?User $user,
        AktionTyp $typ,
        ?string $nachricht = null,
        ?array $payload = null,
    ): Aktion {
        return Aktion::create([
            'bestellung_id' => $bestellung->getKey(),
            'user_id' => $user?->getKey(),
            'typ' => $typ->value,
            'von_status' => $bestellung->getOriginal('status') ?: $bestellung->status?->value,
            'nach_status' => $bestellung->status?->value,
            'nachricht' => $nachricht,
            'payload' => $payload,
        ]);
    }

    private function ensureAuftragszeilenVollstaendig(Bestellung $bestellung): void
    {
        if (! $bestellung->istAuftragsvergabe()) {
            return;
        }

        $bestellung->loadMissing('auftragszeilen.angebot');

        if ($bestellung->auftragszeilen->isEmpty()) {
            throw new WorkflowException('Für die Auftragsvergabe ist mindestens eine Auftragszeile erforderlich.');
        }

        if (! filled($bestellung->lieferantenname)) {
            throw new WorkflowException('Der Auftragnehmer fehlt. Übernehmen Sie zuerst ein Angebot.');
        }

        $unvollstaendig = $bestellung->auftragszeilen->contains(
            fn (Auftragszeile $zeile): bool => $zeile->angebotsdatum === null
                || ! filled($zeile->angebotsnummer)
                || $zeile->betrag_netto === null,
        );

        if ($unvollstaendig) {
            throw new WorkflowException('Jede Auftragszeile braucht Angebotsdatum, Angebotsnummer und Nettobetrag.');
        }

        if ($bestellung->nutztAuftragsvorlage()) {
            $fehlend = $this->auftragsschreibenDaten->fehlendeAngaben($bestellung);

            if ($fehlend !== []) {
                throw new WorkflowException('Für das Auftragsschreiben fehlen: '.implode(', ', $fehlend).'.');
            }
        }

        $ohnePdf = $bestellung->auftragszeilen->contains(
            fn (Auftragszeile $zeile): bool => $zeile->angebot?->absolutePdfPath() === null,
        );

        if ($ohnePdf) {
            throw new WorkflowException('Jede Auftragszeile braucht das hinterlegte Angebot als PDF.');
        }
    }

    /**
     * @param  array<int, BestellungStatus>  $erlaubte
     */
    private function ensureStatus(Bestellung $bestellung, array $erlaubte): void
    {
        if (! in_array($bestellung->status, $erlaubte, true)) {
            throw new WorkflowException(sprintf(
                'Aktion im Status "%s" nicht erlaubt.',
                $bestellung->status?->value ?? 'unbekannt',
            ));
        }
    }

    private function publishDashboard(Bestellung $bestellung, User $actor, ?int $previousFreigeberId = null): Bestellung
    {
        app(BestellungDashboardBroadcaster::class)->broadcast($bestellung, [
            (int) $actor->getKey(),
            $previousFreigeberId,
        ]);

        return $bestellung;
    }

    private function transition(
        Bestellung $bestellung,
        User $user,
        BestellungStatus $neuerStatus,
        AktionTyp $aktion,
        ?string $nachricht = null,
    ): Bestellung {
        $result = DB::transaction(function () use ($bestellung, $user, $neuerStatus, $aktion, $nachricht): Bestellung {
            $vorherStatus = $bestellung->status?->value;

            if ($neuerStatus === BestellungStatus::Freigegeben) {
                $bestellung->unterzeichner_id = $user->getKey();
            }

            $bestellung->status = $neuerStatus;
            $bestellung->save();

            Aktion::create([
                'bestellung_id' => $bestellung->getKey(),
                'user_id' => $user->getKey(),
                'typ' => $aktion->value,
                'von_status' => $vorherStatus,
                'nach_status' => $neuerStatus->value,
                'nachricht' => $nachricht,
            ]);

            $fresh = $bestellung->refresh();

            if ($neuerStatus === BestellungStatus::Freigegeben && $fresh->istAuftragsvergabe()) {
                app(AuftragsscheinUnterschriftService::class)->beiFreigabe($fresh, $user);
                $fresh = $fresh->refresh();
            }

            return $fresh;
        });

        if ($neuerStatus === BestellungStatus::Freigegeben) {
            $this->notifyAnfordererFreigegeben($result);
            $this->notifyInternerEmpfaengerZurBestellung($result);
        }

        if ($neuerStatus === BestellungStatus::Bestellt) {
            $this->notifyAnfordererBestellt($result);
        }

        return $result;
    }

    private function notifyAnfordererFreigegeben(Bestellung $bestellung): void
    {
        $bestellung->loadMissing('user');

        if ($bestellung->user === null) {
            return;
        }

        $bestellung->user->notify(new BestellungFreigegebenNotification($bestellung->fresh()));
    }

    private function notifyAnfordererAbgelehnt(Bestellung $bestellung, string $grund, ?User $abgelehntVon = null): void
    {
        $bestellung->loadMissing('user');

        if ($bestellung->user === null) {
            return;
        }

        $name = trim((string) ($abgelehntVon?->name ?? ''));

        $bestellung->user->notify(new BestellungAbgelehntNotification(
            $bestellung->fresh(),
            $grund,
            $name !== '' ? $name : null,
        ));
    }

    private function notifyFreigeberZurFreigabe(Bestellung $bestellung): void
    {
        $bestellung->loadMissing('freigeber');

        if ($bestellung->freigeber === null) {
            return;
        }

        $bestellung->freigeber->notify(new BestellungZurFreigabeNotification($bestellung->fresh()));
    }

    private function notifyInternerEmpfaengerZurBestellung(Bestellung $bestellung): void
    {
        if (! $bestellung->istIntern()) {
            return;
        }

        $bestellung->loadMissing('internerEmpfaenger');

        if ($bestellung->internerEmpfaenger === null) {
            return;
        }

        $bestellung->internerEmpfaenger->notify(new BestellungZurBestellungNotification($bestellung->fresh()));
    }

    private function notifyAnfordererBestellt(Bestellung $bestellung): void
    {
        if (! $bestellung->istIntern()) {
            return;
        }

        $bestellung->loadMissing('user');

        if ($bestellung->user === null) {
            return;
        }

        if ($bestellung->besteller_id !== null && (int) $bestellung->user->getKey() === (int) $bestellung->besteller_id) {
            return;
        }

        $bestellung->user->notify(new BestellungBestelltNotification($bestellung->fresh()));
    }

    /**
     * @param  Collection<int, User>  $pool
     * @return array<int, int>
     */
    private function zulaessigeEinreichFreigeberIds(Bestellung $bestellung, Collection $pool): array
    {
        $besteller = $bestellung->user;
        $fallbackVorgesetzte = $besteller
            ? $besteller->getVorgesetzte()
                ->reject(fn (User $u): bool => $u->getKey() === $besteller->getKey())
                ->unique('id')
            : collect();

        $ids = collect();

        foreach ($pool as $kandidat) {
            $vertretung = $this->d3VertretungWennAbwesend($kandidat);

            if ($vertretung['is_absent'] === false) {
                $ids->push((int) $kandidat->getKey());

                continue;
            }

            if ($vertretung['deputy'] instanceof User) {
                $ids->push((int) $vertretung['deputy']->getKey());

                continue;
            }

            $ids = $ids->merge(
                $fallbackVorgesetzte->map(fn (User $u): int => (int) $u->getKey())
            );
        }

        // Defensive Fallback: serverseitig niemals enger validieren als der fachliche Kontext.
        // So vermeiden wir Fehlablehnungen bei kurzzeitigen D3-Schwankungen.
        $ids = $ids->merge(
            $pool->map(fn (User $u): int => (int) $u->getKey())
        );

        $ids = $ids->merge(
            $fallbackVorgesetzte->map(fn (User $u): int => (int) $u->getKey())
        );

        return $ids->unique()->values()->all();
    }

    /**
     * @return array{is_absent: bool, deputy: ?User}
     */
    private function d3VertretungWennAbwesend(User $kandidat): array
    {
        try {
            $client = app(D3Client::class);
            $d3UserId = $client->getUserIdByUsername($kandidat->username);

            if (! $d3UserId) {
                return ['is_absent' => false, 'deputy' => null];
            }

            $absence = $client->getUserAbsence($d3UserId);

            return [
                'is_absent' => (bool) $absence->abwesend,
                'deputy' => $absence->vertreter instanceof User ? $absence->vertreter : null,
            ];
        } catch (\Throwable) {
            return ['is_absent' => false, 'deputy' => null];
        }
    }

    private function ensureDarfBestellenAbschliessen(Bestellung $bestellung, User $user): void
    {
        if ($bestellung->benoetigtFinalenLieferantenVorD3()) {
            throw new WorkflowException(
                'Bitte wählen Sie den tatsächlichen Lieferanten, bevor der Bestellschein nach D3 übertragen wird.',
            );
        }

        if ($bestellung->istIntern() && $bestellung->interner_empfaenger_user_id === null) {
            throw new WorkflowException('Für interne Bestellungen ist kein interner Empfänger hinterlegt.');
        }

        if (! $bestellung->darfVonUserBestelltAbschliessen($user)) {
            throw new WorkflowException('Sie sind nicht berechtigt, diese Bestellung als bestellt zu markieren.');
        }
    }
}
