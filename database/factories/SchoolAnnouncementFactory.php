<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\SchoolAnnouncement;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SchoolAnnouncement>
 */
class SchoolAnnouncementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => fn () => School::query()->create(['code' => fake()->unique()->bothify('AVISO-###'), 'name' => fake()->company()])->id,
            'created_by_name' => 'Direccion',
            'request_id' => (string) Str::uuid(),
            'title' => fake()->sentence(3),
            'message' => fake()->paragraph(),
            'course_ids' => [],
            'course_names' => [],
            'push_status' => 'pending',

        ];
    }
}
