<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailySummary extends Model
{
    protected $fillable = [
        'date',
        'revenue',
        'orders_count',
        'items_sold',
        'void_count',
        'category_data',
        'sealed',
    ];

    protected function casts(): array
    {
        return [
            'revenue' => 'integer',
            'orders_count' => 'integer',
            'items_sold' => 'integer',
            'void_count' => 'integer',
            'category_data' => 'array',
            'sealed' => 'boolean',
        ];
    }
}