<?php

namespace Database\Factories;

use App\Enums\EntranceExamMode;
use App\Enums\EntranceExamStatus;
use App\Models\EntranceExam;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create inside a school's context (inSchool() in tests): entrance exams are tenant data.
 *
 * @extends Factory<EntranceExam>
 */
class EntranceExamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->randomElement(['JSS 1', 'Primary 1', 'SS 1']).' Common Entrance',
            'instructions' => 'Answer every question. You can change an answer until you hand in.',
            'mode' => EntranceExamMode::Online,
            'status' => EntranceExamStatus::Open,
            'duration_minutes' => 45,
            'pass_mark' => 50,
            'shuffle_questions' => false,
            'show_score' => false,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => EntranceExamStatus::Draft]);
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => EntranceExamStatus::Closed]);
    }

    public function onPaper(int $marks = 100): static
    {
        return $this->state(fn () => ['mode' => EntranceExamMode::Paper, 'duration_minutes' => null, 'paper_marks' => $marks]);
    }
}
