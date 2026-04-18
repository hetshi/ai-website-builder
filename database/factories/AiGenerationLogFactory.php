<?php

namespace Database\Factories;

use App\Models\AiGenerationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AiGenerationLogFactory extends Factory
{
    protected $model = AiGenerationLog::class;

    public function definition(): array
    {
        return [
            'user_id'              => User::factory(),
            'generated_website_id' => null,
            'prompt'               => 'Business Name: TestCorp\nBusiness Type: SaaS\nDescription: ' . $this->faker->paragraph(),
            'raw_response'         => json_encode(['content' => [['type' => 'text', 'text' => '{"website_title":"Test"}' ]]]),
            'model_used'           => 'claude-sonnet-4-20250514',
            'generation_date'      => today()->toDateString(),
            'status'               => 'success',
            'error_message'        => null,
        ];
    }
}
