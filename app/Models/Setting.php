<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Key-value setting sederhana (mis. gaji bulanan). Nilai disimpan TERENKRIPSI di database
 * lewat cast 'encrypted'.
 */
class Setting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'encrypted'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
    }
}
