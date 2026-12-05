<?php

namespace Database\Factories;

use App\Enums\ContractStatus;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Models\Contract;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => ucfirst(fake()->words(3, true)),
            'status' => ContractStatus::Active,
            'renewal_type' => RenewalType::Fixed,
            'start_date' => today()->subYear(),
            'end_date' => today()->addMonths(6),
        ];
    }

    /** Renews automatically every $months months with a notice period. */
    public function automatic(string $endDate, int $months = 12, int $notice = 3, NoticeUnit $unit = NoticeUnit::Months): static
    {
        return $this->state([
            'renewal_type' => RenewalType::Automatic,
            'end_date' => $endDate,
            'renewal_period_months' => $months,
            'notice_period' => $notice,
            'notice_unit' => $unit,
        ]);
    }

    public function fixedUntil(string $endDate): static
    {
        return $this->state(['renewal_type' => RenewalType::Fixed, 'end_date' => $endDate]);
    }

    public function confidential(): static
    {
        return $this->state(['is_confidential' => true]);
    }
}
