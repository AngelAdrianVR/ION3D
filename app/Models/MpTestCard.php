<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MpTestCard extends Model
{
    public const BRANDS = [
        'mastercard' => 'Mastercard',
        'visa' => 'Visa',
        'amex' => 'American Express',
    ];

    public const CARD_TYPES = [
        'credit' => 'Crédito',
        'debit' => 'Débito',
    ];

    public const STATUSES = [
        'APRO' => 'Pago aprobado',
        'OTHE' => 'Rechazado por error general',
        'CONT' => 'Pendiente de pago',
        'CALL' => 'Rechazado con validación para autorizar',
        'FUND' => 'Rechazado por importe insuficiente',
        'SECU' => 'Rechazado por código de seguridad inválido',
        'EXPI' => 'Rechazado por un problema de fecha de vencimiento',
        'FORM' => 'Rechazado por un error de formulario',
        'CARD' => 'Rechazado por falta de número de tarjeta',
        'INST' => 'Rechazado por cuotas inválidas',
        'DUPL' => 'Rechazado por pago duplicado',
        'LOCK' => 'Rechazado por tarjeta deshabilitada',
        'CTNA' => 'Rechazado por tipo de tarjeta no permitida',
        'ATTE' => 'Rechazado por intentos excedidos del PIN',
        'BLAC' => 'Rechazado por estar en lista negra',
        'UNSU' => 'No soportado',
        'TEST' => 'Usado para aplicar regla de montos',
    ];

    protected $fillable = [
        'brand',
        'card_type',
        'status',
        'number',
        'fingerprint',
        'holder_name',
        'expiration_month',
        'expiration_year',
        'security_code',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'number' => 'encrypted',
        'security_code' => 'encrypted',
        'expiration_month' => 'integer',
        'expiration_year' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $hidden = [
        'number',
        'security_code',
        'fingerprint',
    ];

    /**
     * Mercado Pago decide el resultado del pago por el nombre del titular, no
     * por el número. Por eso la huella incluye ambos datos y así un mismo
     * número oficial puede registrarse con varios escenarios (APRO, FUND...).
     */
    public static function fingerprintFor(string $number, ?string $holderName = null): string
    {
        $digits = preg_replace('/\D+/', '', $number);
        $holder = strtoupper(trim((string) $holderName));

        return hash('sha256', $digits.($holder !== '' ? '|'.$holder : ''));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function brandLabel(): string
    {
        return self::BRANDS[$this->brand] ?? ucfirst((string) $this->brand);
    }

    public function typeLabel(): string
    {
        return self::CARD_TYPES[$this->card_type] ?? ucfirst((string) $this->card_type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function formattedNumber(): string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->number);

        return trim(chunk_split($digits, 4, ' '));
    }

    public function maskedNumber(): string
    {
        $lastFour = substr(preg_replace('/\D+/', '', (string) $this->number), -4);

        return '•••• •••• •••• '.$lastFour;
    }

    public function expiration(): string
    {
        return sprintf('%02d/%02d', $this->expiration_month, $this->expiration_year % 100);
    }

    /**
     * Payload para el panel de desarrollador (incluye datos completos para editar).
     */
    public function toAdminPayload(): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'brand_label' => $this->brandLabel(),
            'card_type' => $this->card_type,
            'card_type_label' => $this->typeLabel(),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'number' => (string) $this->number,
            'number_formatted' => $this->formattedNumber(),
            'number_masked' => $this->maskedNumber(),
            'holder_name' => $this->holder_name,
            'expiration_month' => $this->expiration_month,
            'expiration_year' => $this->expiration_year,
            'expiration' => $this->expiration(),
            'security_code' => (string) $this->security_code,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
        ];
    }

    /**
     * Payload público del checkout: solo se envía cuando el administrador
     * habilita las tarjetas de prueba.
     */
    public function toCheckoutPayload(): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'brand_label' => $this->brandLabel(),
            'card_type' => $this->card_type,
            'card_type_label' => $this->typeLabel(),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'number' => (string) $this->number,
            'number_formatted' => $this->formattedNumber(),
            'holder_name' => $this->holder_name,
            'expiration' => $this->expiration(),
            'security_code' => (string) $this->security_code,
        ];
    }
}
