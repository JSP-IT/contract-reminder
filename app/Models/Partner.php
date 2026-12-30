<?php

namespace App\Models;

use App\Support\Search;
use App\Support\SuiteApps;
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
 * @property string|null $source_app The suite app that has the same customer, such as customer-management: the partner was copied from it, came with its contract draft or was linked to it.
 * @property string|null $source_id The id of the record there, such as customer:12; null for partners copied before it was kept.
 * @property string|null $source_title The name of the record there.
 * @property string|null $source_url The address of the record there; null when only a contract draft told the record.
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

    /** The record in the other app, such as "Quotation Calculator: Northwind Oy", or null. */
    public function sourceText(): ?string
    {
        if ($this->source_app === null) {
            return null;
        }
        $app = SuiteApps::name($this->source_app);

        return $this->source_title === null || $this->source_title === '' ? $app : $app.': '.$this->source_title;
    }

    /** The business ID for comparing: without spaces and case. */
    public static function businessIdKey(?string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', (string) $value));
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
