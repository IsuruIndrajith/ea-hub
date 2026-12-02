<?php

namespace Database\Factories;

use App\Models\Bundle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Bundle> */
class BundleFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return ['type' => 'bundle', 'name' => $name, 'slug' => Str::slug($name), 'status' => 'draft'];
    }
}
