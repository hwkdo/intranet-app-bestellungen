<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Database\Factories;

use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BestellungHistorie>
 */
class BestellungHistorieFactory extends Factory
{
    protected $model = BestellungHistorie::class;

    public function definition(): array
    {
        return [
            'legacy_id' => fake()->unique()->numberBetween(1, 9_000_000),
            'nummer' => fake()->numerify('3########'),
            'status' => 'Bestellt',
            'typ' => 'extern',
            'haushaltsjahr' => (int) fake()->year(),
            'erfasst_am' => fake()->dateTimeBetween('-2 years'),
            'abgeschlossen_am' => null,
            'kostenstelle' => fake()->numerify('####'),
            'lieferantennummer' => fake()->numerify('#######'),
            'legacy_user_id' => null,
            'legacy_besteller_id' => null,
            'legacy_freigeber_id' => null,
            'user_id' => null,
            'gruppen' => null,
            'kontierung' => null,
            'betrag' => fake()->randomFloat(2, 10, 5000),
            'positionen_anzahl' => fake()->numberBetween(1, 5),
        ];
    }
}
