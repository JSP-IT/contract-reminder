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
}
