<?php

namespace Database\Factories;

use App\Models\House;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<House>
 */
class HouseFactory extends Factory
{
    protected $model = House::class;

    public function definition(): array
    {
        return [
            'name' => 'Hostel '.fake()->city(),
            'street' => fake()->streetAddress(),
            'zip' => fake()->postcode(),
            'city' => fake()->city(),
            'country' => 'DE',
            'tax_number' => fake()->numerify('##/###/#####'),
            'vat_id' => 'DE'.fake()->numerify('#########'),
            'currency' => 'EUR',
            'timezone' => 'Europe/Berlin',
            'is_active' => true,
        ];
    }
}
