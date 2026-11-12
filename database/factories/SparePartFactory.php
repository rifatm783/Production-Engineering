<?php

namespace Database\Factories;

use App\Models\SparePart;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya untuk pengujian otomatis (data uji, kode berawalan UJI-).
 *
 * @extends Factory<SparePart>
 */
class SparePartFactory extends Factory
{
    public function definition(): array
    {
        return [
            'unique_code' => 'UJI-'.fake()->unique()->numerify('####'),
            'part_code' => 'PC-UJI-'.fake()->numerify('###'),
            'part_name' => fake()->randomElement(['Jector Punch', 'Button Die', 'Pilot Punch', 'Gas Spring']),
            'die_number' => '9000'.fake()->numberBetween(1, 9),
            'customer' => 'Customer Uji',
            'unit' => 'pcs',
            'initial_stock' => 0,
            'status' => SparePart::STATUS_ACTIVE,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SparePart $part) {
            $part->current_stock = $part->initial_stock;
        });
    }
}
