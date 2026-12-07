<?php

namespace App\Models;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $password Null for users created by single sign-on: they cannot sign in with a password.
 * @property string|null $oidc_subject The single sign-on subject of a linked user.
 * @property UserRole $role
 * @property string|null $locale
 * @property bool $is_active
 * @property bool $email_reminders
 * @property int $failed_logins
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $last_login_at
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['name', 'email', 'password', 'role', 'locale', 'is_active', 'email_reminders'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const MIN_PASSWORD_LENGTH = 10;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'email_reminders' => 'boolean',
            'demo' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canEdit(): bool
    {
        return $this->role->canEdit();
    }

    /** Whether the user can sign in with a password. Users created by single sign-on cannot. */
    public function hasPassword(): bool
    {
        return $this->password !== null && $this->password !== '';
    }

    /** Whether the user is linked to a single sign-on account. */
    public function usesSingleSignOn(): bool
    {
        return $this->oidc_subject !== null;
    }

    /** @return HasMany<Contract, $this> */
    public function ownedContracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'owner_id');
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.supported_locales'), true) ? $this->locale : config('app.locale');
    }
}
