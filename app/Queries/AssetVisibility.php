<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;

class AssetVisibility
{
    public const DELETED_STATUS = 'Dipadam';

    /** Kecualikan aset dipadam dan kekalkan rekod lama yang statusnya kosong. */
    public static function withoutDeleted(Builder $query, string $column = 'asset_status'): Builder
    {
        return $query->where(function (Builder $status) use ($column): void {
            $status->whereNull($column)->orWhere($column, '!=', self::DELETED_STATUS);
        });
    }
}
