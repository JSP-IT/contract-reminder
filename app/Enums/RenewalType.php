<?php

namespace App\Enums;

/** How a contract continues when its term ends. */
enum RenewalType: string
{
    /** Ends on the end date. */
    case Fixed = 'fixed';

    /** Renews automatically for the renewal period unless notice is given before the notice deadline. */
    case Automatic = 'automatic';

    /** Ends on the end date unless both parties agree to renew; a decision is needed before the notice deadline. */
    case Manual = 'manual';

    /** Valid until further notice; ends after the notice period once notice is given. */
    case Indefinite = 'indefinite';

    public function label(): string
    {
        return __('enums.renewal_type.'.$this->value);
    }

    public function requiresEndDate(): bool
    {
        return $this !== self::Indefinite;
    }

    public function allowsNotice(): bool
    {
        return $this !== self::Fixed;
    }
}
