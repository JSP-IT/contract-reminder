<?php

namespace App\Models;

use App\Support\Search;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A contract partner: the other party of a contract, such as a supplier, landlord or customer.
 *
 * @property int $id
 * @property string $name
 * @property string|null $business_id
 * @property string|null $contact_person
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $website
 * @property string|null $notes
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['name', 'business_id', 'contact_person', 'email', 'phone', 'address', 'website', 'notes'])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['demo' => 'boolean'];
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /** @param Builder<Partner> $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (trim((string) $term) === '') {
            return;
        }

        $query->where(fn (Builder $q) => Search::orWhereContains($q, ['name', 'contact_person', 'business_id', 'email'], (string) $term));
    }
}
