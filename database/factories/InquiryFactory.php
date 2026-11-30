<?php

namespace Database\Factories;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inquiry>
 */
class InquiryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => InquiryType::Contact,
            'status' => InquiryStatus::New,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'company' => fake()->optional()->company(),
            'subject' => fake()->sentence(4),
            'message' => fake()->paragraph(),
            'consented_at' => now(),
            'created_at' => fake()->dateTimeBetween('-30 days'),
        ];
    }

    /**
     * A quote request with project details.
     */
    public function quote(): static
    {
        return $this->state(fn (): array => [
            'type' => InquiryType::Quote,
            'subject' => null,
            'phone' => fake()->e164PhoneNumber(),
            'country' => fake()->country(),
            'interest' => fake()->randomElement(['product:pos', 'product:erp', 'product:ecommerce', 'service:custom-software']),
            'budget' => fake()->randomElement(['Under $5,000', '$5,000 – $15,000', 'Not sure yet']),
            'timeline' => fake()->randomElement(['1–3 months', '3–6 months', 'Just exploring']),
        ]);
    }

    public function status(InquiryStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
