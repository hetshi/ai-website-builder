<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\GeneratedWebsite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Create demo user
        $user = User::create([
            'name'     => 'Demo User',
            'email'    => 'demo@example.com',
            'password' => Hash::make('password'),
        ]);

        // Seed a few generated websites for the demo user
        $websites = [
            [
                'business_name'  => 'TechLaunch Studio',
                'business_type'  => 'Software Agency',
                'description'    => 'We build modern web and mobile applications for startups and enterprises.',
                'website_title'  => 'TechLaunch Studio — Modern Software Development',
                'tagline'        => 'From idea to product, faster than ever.',
                'about_section'  => 'TechLaunch Studio is a full-service software development agency specialising in web and mobile applications. Our team of expert engineers and designers bring your vision to life with cutting-edge technology and user-centric design. We have delivered 200+ projects across fintech, healthtech, and e-commerce industries.',
                'services_list'  => [
                    ['name' => 'Web Development',    'description' => 'Custom web apps built with React, Vue, and Laravel.'],
                    ['name' => 'Mobile Apps',        'description' => 'iOS and Android apps built with React Native.'],
                    ['name' => 'UI/UX Design',       'description' => 'Beautiful, user-first interface design.'],
                    ['name' => 'Cloud DevOps',       'description' => 'AWS and GCP infrastructure setup and maintenance.'],
                    ['name' => 'Tech Consulting',    'description' => 'Strategic technology advisory for growing businesses.'],
                ],
            ],
            [
                'business_name'  => 'Green Leaf Café',
                'business_type'  => 'Restaurant',
                'description'    => 'A cozy café serving organic food and artisan coffee in the heart of the city.',
                'website_title'  => 'Green Leaf Café — Organic Dining Experience',
                'tagline'        => 'Fresh, local, and made with love.',
                'about_section'  => 'Green Leaf Café is your neighborhood destination for wholesome organic food and expertly crafted coffee. Founded in 2018, we source all our ingredients from local farms within 50 miles of our kitchen. Whether you\'re grabbing a morning latte or settling in for a long brunch, we promise a warm and welcoming experience every time.',
                'services_list'  => [
                    ['name' => 'Breakfast & Brunch', 'description' => 'Organic eggs, fresh pastries, and house-blend coffee.'],
                    ['name' => 'Lunch Menu',         'description' => 'Seasonal salads, grain bowls, and hot sandwiches.'],
                    ['name' => 'Catering',           'description' => 'Corporate and event catering for up to 200 guests.'],
                    ['name' => 'Private Dining',     'description' => 'Book our private room for intimate gatherings.'],
                    ['name' => 'Online Orders',      'description' => 'Order ahead for pickup via our app.'],
                ],
            ],
        ];

        foreach ($websites as $data) {
            GeneratedWebsite::create(array_merge($data, ['user_id' => $user->id]));
        }

        $this->command->info('✅ Demo user created: demo@example.com / password');
        $this->command->info('✅ 2 demo websites seeded.');
    }
}
