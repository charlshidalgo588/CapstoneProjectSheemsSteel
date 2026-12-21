<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerSetting extends Model
{
    protected $table = 'customer_settings';

    protected $fillable = [
        'repeat_min_purchases',
    ];

    public static function repeatMinPurchases(): int
    {
        return (int) (
            static::query()->where('id', 1)->value('repeat_min_purchases') ?? 10
        );
    }
}
