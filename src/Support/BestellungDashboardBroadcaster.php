<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Support;

use Hwkdo\IntranetAppBestellungen\Events\BestellungChanged;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;

class BestellungDashboardBroadcaster
{
    /**
     * @param  list<int|null>  $extraUserIds
     */
    public function broadcast(Bestellung $bestellung, array $extraUserIds = []): void
    {
        $bestellungId = (int) $bestellung->getKey();

        if ($bestellungId <= 0) {
            return;
        }

        $userIds = array_filter([
            (int) $bestellung->user_id,
            $bestellung->freigeber_id !== null ? (int) $bestellung->freigeber_id : null,
            $bestellung->interner_empfaenger_user_id !== null ? (int) $bestellung->interner_empfaenger_user_id : null,
            ...$extraUserIds,
        ], static fn (?int $userId): bool => $userId !== null && $userId > 0);

        foreach (array_unique($userIds) as $userId) {
            BestellungChanged::dispatch($userId, $bestellungId);
        }
    }
}
