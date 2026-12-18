<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $domain = fake()->unique()->domainWord().'-'.fake()->numberBetween(100, 999).'.test';

        return [
            'user_id' => User::factory(),
            'website' => "https://{$domain}",
            'domain' => $domain,
            'emails' => ["editor@{$domain}"],
            'contact_name' => fake()->name(),
            'category' => 'Technology',
            'niche' => 'SEO',
            'da' => fake()->numberBetween(10, 90),
            'dr' => fake()->numberBetween(10, 90),
            'spam_score' => fake()->numberBetween(0, 30),
            'performance' => fake()->numberBetween(30, 100),
            'traffic' => fake()->numberBetween(1000, 500000),
            'price' => fake()->numberBetween(20, 400),
            'link_type' => 'dofollow',
            'status' => 'cold',
        ];
    }
}
