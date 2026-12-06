<?php

namespace App\Enums;

enum UserRole: string
{
    /** Reads contracts, partners and the calendar, and exports CSV. */
    case Viewer = 'viewer';

    /** Also creates and edits contracts and partners. */
    case Editor = 'editor';

    /** Also deletes, and manages categories, users and settings. */
    case Admin = 'admin';

    public function label(): string
    {
        return __('enums.role.'.$this->value);
    }

    public function canEdit(): bool
    {
        return $this !== self::Viewer;
    }

    /**
     * The role that single sign-on gives: the most privileged of the provider's roles, compared case-insensitively.
     * Unknown roles are ignored; null means no role in this application. The cases are declared from the least to
     * the most privileged.
     *
     * @param  list<string>  $roles
     */
    public static function fromProviderRoles(array $roles): ?self
    {
        $rank = array_flip(array_map(fn (self $role) => $role->value, self::cases()));
        $best = null;
        foreach ($roles as $name) {
            $role = self::tryFrom(mb_strtolower(trim($name)));
            if ($role !== null && ($best === null || $rank[$role->value] > $rank[$best->value])) {
                $best = $role;
            }
        }

        return $best;
    }
}
