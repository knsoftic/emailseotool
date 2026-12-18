<?php

namespace Database\Factories;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailTemplate>
 */
class EmailTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Guest post pitch '.fake()->unique()->numberBetween(1, 9999),
            'subject' => 'Guest post for {{domain}}',
            'body' => '<p>Hi {{name}},</p><p>I would like to write a guest post for {{website}}.</p>',
        ];
    }
}
