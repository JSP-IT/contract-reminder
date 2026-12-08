<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 * @property string|null $description
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['name', 'color', 'description'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** Colours available for categories. Each has matching classes in resources/css/app.css. */
    public const COLORS = ['slate', 'blue', 'teal', 'green', 'amber', 'orange', 'rose', 'violet'];

    protected function casts(): array
    {
        return ['demo' => 'boolean'];
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }
}
