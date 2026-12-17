<?php

namespace Database\Factories;

use App\Models\Domain;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->domainWord().'-'.fake()->numberBetween(10, 99).'.test';

        return [
            'name' => $name,
            'mail_host' => "mail.{$name}",
            'is_active' => true,
            'dkim_selector' => 'mail',
            // Not a real key: tests that need a real one call DkimKeyGenerator.
            'dkim_public_key' => base64_encode(random_bytes(32)),
            'dkim_private_key' => 'test-private-key',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
