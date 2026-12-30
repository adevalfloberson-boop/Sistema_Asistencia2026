<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\GuardianExcuse;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuardianExcuse>
 */
class GuardianExcuseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => fn () => Student::query()->create([
                'school_id' => School::query()->create(['code' => fake()->unique()->bothify('EXC-###'), 'name' => fake()->company()])->id,
                'matricula' => fake()->unique()->numerify('EXC-#####'),
                'nombre' => fake()->firstName(),
                'apellido' => fake()->lastName(),
                'curso' => '1ro A',
                'id_lector' => fake()->unique()->numerify('#####'),
            ])->id,
            'school_id' => fn (array $attributes) => Student::query()->findOrFail($attributes['student_id'])->school_id,
            'guardian_id' => Guardian::factory(),
            'type' => 'ordinary',
            'starts_on' => today(),
            'message' => fake()->sentence(),
            'voice_path' => 'guardian-excuses/test.webm',
            'voice_mime' => 'audio/webm',
            'status' => 'pending',
        ];
    }
}
