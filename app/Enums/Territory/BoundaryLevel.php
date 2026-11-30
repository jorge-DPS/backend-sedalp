<?php

namespace App\Enums\Territory;

use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use Illuminate\Database\Eloquent\Model;

enum BoundaryLevel: string
{
    case REGION = 'region';
    case PROVINCE = 'province';
    case MUNICIPALITY = 'municipality';

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::REGION => Region::class,
            self::PROVINCE => Province::class,
            self::MUNICIPALITY => Municipality::class,
        };
    }

    public function foreignKey(): string
    {
        return $this->value.'_id';
    }

    public function permission(): string
    {
        return match ($this) {
            self::REGION => 'regions.update',
            self::PROVINCE => 'provinces.update',
            self::MUNICIPALITY => 'municipalities.update',
        };
    }

    public function defaultColor(int $id): string
    {
        $palette = [
            '#43976A', '#9467BD', '#D17836', '#3078B4', '#C34D67', '#508D36',
            '#725681', '#BC963A', '#369A9B', '#9D593B', '#4C70A4', '#B3669A',
        ];
        $offset = match ($this) {
            self::REGION => 0,
            self::PROVINCE => 4,
            self::MUNICIPALITY => 8,
        };

        return $palette[($id + $offset) % count($palette)];
    }
}
