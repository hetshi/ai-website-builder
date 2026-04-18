<?php

namespace Database\Factories;

use App\Models\GeneratedWebsite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class GeneratedWebsiteFactory extends Factory
{
    protected $model = GeneratedWebsite::class;

    public function definition(): array
    {
        $businessNames = ['TechCorp', 'Green Leaf Café', 'LegalEagle LLP', 'FitLife Studio', 'CloudSync'];
        $businessTypes = ['Software Agency', 'Restaurant', 'Law Firm', 'Fitness Studio', 'SaaS'];

        $name = $this->faker->randomElement($businessNames);
        $type = $this->faker->randomElement($businessTypes);

        return [
            'user_id'        => User::factory(),
            'business_name'  => $name,
            'business_type'  => $type,
            'description'    => $this->faker->paragraph(3),
            'website_title'  => "{$name} — Leading {$type} Services",
            'tagline'        => $this->faker->catchPhrase(),
            'about_section'  => $this->faker->paragraphs(2, true),
            'services_list'  => [
                ['name' => 'Consultation',    'description' => $this->faker->sentence()],
                ['name' => 'Implementation',  'description' => $this->faker->sentence()],
                ['name' => 'Support',         'description' => $this->faker->sentence()],
                ['name' => 'Strategy',        'description' => $this->faker->sentence()],
                ['name' => 'Maintenance',     'description' => $this->faker->sentence()],
            ],
            'status' => 'active',
        ];
    }
}
