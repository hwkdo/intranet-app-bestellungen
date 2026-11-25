<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Events\BestellungChanged;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Support\BestellungDashboardBroadcaster;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

test('eine bestellungsänderung geht an anforderer und freigeber', function (): void {
    Event::fake([BestellungChanged::class]);

    $anforderer = User::factory()->create();
    $freigeber = User::factory()->create();
    $bestellung = Bestellung::factory()->create([
        'user_id' => $anforderer->id,
        'freigeber_id' => $freigeber->id,
    ]);

    app(BestellungDashboardBroadcaster::class)->broadcast($bestellung, [(int) $anforderer->id]);

    Event::assertDispatched(BestellungChanged::class, fn (BestellungChanged $event): bool => $event->userId === $anforderer->id && $event->bestellungId === $bestellung->id);
    Event::assertDispatched(BestellungChanged::class, fn (BestellungChanged $event): bool => $event->userId === $freigeber->id);
});

test('bestellung changed sendet auf den privaten user-kanal', function (): void {
    $event = new BestellungChanged(4, 9);

    expect($event->broadcastOn())->toEqual([new PrivateChannel('App.Models.User.4')])
        ->and($event->broadcastAs())->toBe('bestellung.changed')
        ->and($event->broadcastWith())->toBe(['bestellung_id' => 9]);
});

test('das widget offene bestellungen hört auf bestellungsänderungen', function (): void {
    $user = bestellungenOffeneWidgetUser();

    $listeners = Livewire::actingAs($user)
        ->test('intranet-app-bestellungen::apps.bestellungen.widgets.offene-bestellungen')
        ->instance()
        ->getListeners();

    expect($listeners)->toHaveKey('echo-private:App.Models.User.'.$user->id.',.bestellung.changed');
});
