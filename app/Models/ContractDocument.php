<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reference to a contract document stored elsewhere (a document system, a file share or a web address). The
 * application never stores or fetches the document itself.
 *
 * @property int $id
 * @property int $contract_id
 * @property string $label
 * @property string $location
 */
#[Fillable(['label', 'location'])]
class ContractDocument extends Model
{
    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** Only http and https addresses are shown as links; anything else is shown as text. */
    public function isLink(): bool
    {
        $scheme = strtolower((string) parse_url($this->location, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($this->location, FILTER_VALIDATE_URL) !== false;
    }
}
