<?php

namespace Database\Factories;

use App\Models\AttendanceInsight;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceInsight>
 */
class AttendanceInsightFactory extends Factory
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
                'school_id' => School::query()->create(['code' => fake()->unique()->bothify('INS-###'), 'name' => fake()->company()])->id,
                'matricula' => fake()->unique()->numerify('INS-#####'),
                'nombre' => fake()->firstName(),
                'apellido' => fake()->lastName(),
                'curso' => '1ro A',
                'is_active' => true,
            ])->id,
            'school_id' => fn (array $attributes) => Student::query()->findOrFail($attributes['student_id'])->school_id,
            'as_of' => today(),
            'metrics' => [],
            'flags' => [],
        ];
    }
}
