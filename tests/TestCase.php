<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Pages render without built assets, so the tests do not depend on "npm run build".
        $this->withoutVite();
    }

    protected function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create($attributes);
    }

    protected function editor(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    protected function viewer(array $attributes = []): User
    {
        return User::factory()->viewer()->create($attributes);
    }
}
