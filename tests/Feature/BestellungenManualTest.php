<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBase\Services\ManualCatalog;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Permission::findOrCreate('see-app-bestellungen', 'web');
});

test('bestellungen manual page renders for authorized users', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    $this->actingAs($user)
        ->get(route('apps.bestellungen.manual'))
        ->assertOk()
        ->assertSee('Bedienungsanleitung')
        ->assertSee('So läuft es ab')
        ->assertSee('Als Vorlage wiederholen')
        ->assertSeeLivewire('intranet-app-base::manual-show');
});

test('bestellungen manual page is forbidden without permission', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('apps.bestellungen.manual'))
        ->assertForbidden();
});

test('bestellungen manual asset is served for authorized users', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    $this->actingAs($user)
        ->get(route('intranet.manuals.asset', [
            'manualKey' => 'bestellungen.alte-bestellungen',
            'filename' => '01-liste.jpg',
        ]))
        ->assertOk();
});

test('bestellungen manual asset returns not found for unknown file', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    $this->actingAs($user)
        ->get(route('intranet.manuals.asset', [
            'manualKey' => 'bestellungen.alte-bestellungen',
            'filename' => '../secret.jpg',
        ]))
        ->assertNotFound();
});

test('primary manual resolves by app identifier', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    $primary = app(ManualCatalog::class)->primaryForApp($user, 'bestellungen');

    expect($primary)->not->toBeNull()
        ->and($primary->key)->toBe('bestellungen.alte-bestellungen');
});
