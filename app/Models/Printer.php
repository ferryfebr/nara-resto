<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'location',
        'ip',
        'port',
        'paper_width_mm',
        'chars_per_line',
        'is_active',
        'is_backup',
        'last_seen_at',
        'last_status',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'paper_width_mm' => 'integer',
            'chars_per_line' => 'integer',
            'is_active' => 'boolean',
            'is_backup' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public static function backup(): ?self
    {
        return static::where('is_backup', true)->where('is_active', true)->first();
    }

    public static function cashier(): ?self
    {
        return static::where('is_backup', false)
            ->where('is_active', true)
            ->where('name', 'like', '%kasir%')
            ->first();
    }
}
