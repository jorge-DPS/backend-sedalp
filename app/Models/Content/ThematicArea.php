<?php

namespace App\Models\Content;

use Database\Factories\Content\ThematicAreaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ThematicArea extends Model
{
    /** @use HasFactory<ThematicAreaFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'sort_order',
        'published_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<ThematicArea> $query */
    public function scopePubliclyAvailable(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }
}
