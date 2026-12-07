<?php

namespace Database\Seeders;

use App\Models\MpTestCard;
use Illuminate\Database\Seeder;

class MpTestCardSeeder extends Seeder
{
    /**
     * Tarjetas de prueba oficiales de Mercado Pago (México).
     *
     * Mercado Pago define el resultado del pago por el nombre del titular, no
     * por el número: con un mismo número se pueden probar todos los escenarios
     * (APRO, FUND, EXPI, SECU...). Por eso se registra cada número oficial con
     * el titular APRO y además las variantes de error más comunes.
     */
    public function run(): void
    {
        $official = [
            'mastercard-credit' => ['brand' => 'mastercard', 'card_type' => 'credit', 'number' => '5474925432670366', 'security_code' => '123'],
            'visa-credit' => ['brand' => 'visa', 'card_type' => 'credit', 'number' => '4075595716483764', 'security_code' => '123'],
            'amex-credit' => ['brand' => 'amex', 'card_type' => 'credit', 'number' => '371180303257522', 'security_code' => '1234'],
            'mastercard-debit' => ['brand' => 'mastercard', 'card_type' => 'debit', 'number' => '5579053461482647', 'security_code' => '123'],
            'visa-debit' => ['brand' => 'visa', 'card_type' => 'debit', 'number' => '4189141221267633', 'security_code' => '123'],
        ];

        $cards = [];
        $sortOrder = 1;

        foreach ($official as $card) {
            $cards[] = [
                ...$card,
                'status' => 'APRO',
                'holder_name' => 'APRO',
                'expiration_month' => 11,
                'expiration_year' => 2030,
                'sort_order' => $sortOrder++,
            ];
        }

        $scenarios = [
            ['card' => 'mastercard-credit', 'status' => 'FUND'],
            ['card' => 'mastercard-credit', 'status' => 'SECU'],
            ['card' => 'mastercard-credit', 'status' => 'OTHE'],
            ['card' => 'mastercard-credit', 'status' => 'CONT'],
            ['card' => 'mastercard-credit', 'status' => 'CALL'],
            ['card' => 'mastercard-credit', 'status' => 'LOCK'],
            ['card' => 'mastercard-credit', 'status' => 'EXPI'],
            ['card' => 'visa-credit', 'status' => 'FORM'],
            ['card' => 'visa-credit', 'status' => 'INST'],
            // Fecha realmente vencida para probar el rechazo de Mercado Pago.
            ['card' => 'visa-credit', 'status' => 'EXPI', 'expiration_month' => 1, 'expiration_year' => 2021],
        ];

        foreach ($scenarios as $scenario) {
            $card = $official[$scenario['card']];

            $cards[] = [
                'brand' => $card['brand'],
                'card_type' => $card['card_type'],
                'number' => $card['number'],
                'security_code' => $card['security_code'],
                'status' => $scenario['status'],
                'holder_name' => $scenario['holder_name'] ?? $scenario['status'],
                'expiration_month' => $scenario['expiration_month'] ?? 11,
                'expiration_year' => $scenario['expiration_year'] ?? 2030,
                'sort_order' => $sortOrder++,
            ];
        }

        // Se busca por número + titular (descifrando en PHP) para no duplicar
        // tarjetas que ya existan con la huella antigua (solo número).
        $existing = MpTestCard::query()
            ->get()
            ->keyBy(fn (MpTestCard $card) => MpTestCard::fingerprintFor((string) $card->number, (string) $card->holder_name));

        foreach ($cards as $card) {
            $fingerprint = MpTestCard::fingerprintFor($card['number'], $card['holder_name']);

            $testCard = $existing->get($fingerprint) ?? new MpTestCard();

            $testCard->fill([
                'brand' => $card['brand'],
                'card_type' => $card['card_type'],
                'status' => $card['status'],
                'number' => $card['number'],
                'fingerprint' => $fingerprint,
                'holder_name' => $card['holder_name'],
                'expiration_month' => $card['expiration_month'],
                'expiration_year' => $card['expiration_year'],
                'security_code' => $card['security_code'],
                'is_active' => true,
                'sort_order' => $card['sort_order'],
            ])->save();
        }
    }
}
