<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Models;

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Database\Factories\BestellungHistorieFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot einer Legacy-Bestellung für spätere Auswertungen.
 *
 * Lebt getrennt von den bearbeitbaren Bestellungen. Auswertungen über den
 * Altbestand lesen diese Tabelle. Vorgänge, die nur im neuen System entstanden
 * sind, haben dort kein legacy_id und kommen aus intranet_app_bestellungen.
 */
class BestellungHistorie extends Model
{
    /** @use HasFactory<BestellungHistorieFactory> */
    use HasFactory;

    protected $table = 'intranet_app_bestellungen_historie';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'haushaltsjahr' => 'integer',
            'erfasst_am' => 'datetime',
            'abgeschlossen_am' => 'datetime',
            'gruppen' => 'array',
            'kontierung' => 'array',
            'betrag' => 'decimal:2',
            'positionen_anzahl' => 'integer',
        ];
    }

    protected static function newFactory(): BestellungHistorieFactory
    {
        return BestellungHistorieFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
