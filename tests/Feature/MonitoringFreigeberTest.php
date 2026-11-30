<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Admin\Monitoring;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Livewire\Livewire;

it('zeigt im Monitoring den aktuellen Freigeber nur bei offener Freigabe', function (): void {
    $freigeber = User::factory()->create(['name' => 'Greta Freigeber']);
    $erledigt = User::factory()->create(['name' => 'Otto Alt']);

    Bestellung::factory()->create([
        'status' => BestellungStatus::ZurFreigabe,
        'freigeber_id' => $freigeber->id,
    ]);
    Bestellung::factory()->create([
        'status' => BestellungStatus::ZurZweitenFreigabe,
        'freigeber_id' => $freigeber->id,
    ]);
    Bestellung::factory()->create([
        'status' => BestellungStatus::Freigegeben,
        'freigeber_id' => $erledigt->id,
    ]);

    Livewire::test(Monitoring::class)
        ->assertSee('Greta Freigeber')
        ->assertDontSee('Otto Alt');
});
