<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class Setting extends Model
{
    protected $guarded = ['id'];

    /**
     * Obtiene el valor de una configuración.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = Cache::rememberForever("setting.{$key}", function () use ($key) {
            return static::query()->where('key', $key)->value('value');
        });

        return $value ?? $default;
    }

    /**
     * Guarda (o actualiza) una configuración.
     */
    public static function set(string $key, mixed $value): void
    {
        $value = is_bool($value) ? ($value ? '1' : '0') : $value;

        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forever("setting.{$key}", $value);
    }

    /**
     * Elimina una configuración y su caché.
     */
    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
        Cache::forget("setting.{$key}");
    }

    /**
     * Guarda un valor cifrado con la APP_KEY de la aplicación.
     */
    public static function setEncrypted(string $key, ?string $value): void
    {
        if ($value === null || $value === '') {
            static::forget($key);

            return;
        }

        static::set($key, Crypt::encryptString($value));
    }

    /**
     * Obtiene y descifra un valor. Devuelve el valor por defecto si el
     * contenido está vacío o no se puede descifrar con la APP_KEY actual.
     */
    public static function getEncrypted(string $key, ?string $default = null): ?string
    {
        $value = static::get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Enmascara un secreto dejando visibles solo algunos caracteres.
     */
    public static function maskSecret(?string $value, int $visibleStart = 8, int $visibleEnd = 4): string
    {
        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        $length = strlen($value);

        if ($length <= $visibleStart + $visibleEnd) {
            return str_repeat('•', max(4, $length));
        }

        return substr($value, 0, $visibleStart)
            .str_repeat('•', 8)
            .substr($value, -$visibleEnd);
    }

    /**
     * Obtiene una configuración como booleano.
     */
    public static function bool(string $key, bool $default = false): bool
    {
        $value = static::get($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
