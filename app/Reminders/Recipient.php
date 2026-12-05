<?php

namespace App\Reminders;

use App\Models\User;

final readonly class Recipient
{
    public function __construct(
        public string $email,
        public string $locale,
        public ?User $user = null,
    ) {}
}
