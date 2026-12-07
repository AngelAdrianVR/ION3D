<?php

namespace App\Http\Controllers;

use App\Models\MpTestCard;
use App\Models\Setting;
use App\Services\MercadoPagoService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SettingController extends Controller
{
    /**
     * Configuraciones generales del sitio.
     */
    public function index(Request $request, MercadoPagoService $mercadoPago)
    {
        $canViewDeveloperData = $request->user()?->can('roles.index') ?? false;

        return Inertia::render('Setting/General/Index', [
            'settings' => [
                'online_payments_enabled' => Setting::bool('online_payments_enabled'),
                'payment_gateway_enabled' => Setting::bool('payment_gateway_enabled', true),
            ],
            'gateway' => $this->gatewayPayload($mercadoPago),
            'testCards' => $canViewDeveloperData
                ? MpTestCard::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (MpTestCard $card) => $card->toAdminPayload())
                    ->values()
                : [],
        ]);
    }

    /**
     * Actualiza las configuraciones generales.
     */
    public function update(Request $request)
    {
        $data = $request->validate([
            'online_payments_enabled' => 'sometimes|boolean',
            'payment_gateway_enabled' => 'sometimes|boolean',
        ]);

        foreach (['online_payments_enabled', 'payment_gateway_enabled'] as $key) {
            if (array_key_exists($key, $data)) {
                Setting::set($key, (bool) $data[$key]);
            }
        }

        return back()->with('success', 'Configuración general guardada correctamente.');
    }

    /**
     * Guarda las credenciales de la pasarela (cifradas) y sus opciones.
     */
    public function updateGateway(Request $request)
    {
        $this->ensureDeveloperAccess($request);

        $data = $request->validate([
            'public_key' => 'nullable|string|max:255',
            'access_token' => 'nullable|string|max:255',
            'sandbox' => 'sometimes|boolean',
            'test_cards_enabled' => 'sometimes|boolean',
        ]);

        if (filled($data['public_key'] ?? null)) {
            Setting::setEncrypted('mp_public_key', trim($data['public_key']));
        }

        if (filled($data['access_token'] ?? null)) {
            Setting::setEncrypted('mp_access_token', trim($data['access_token']));
        }

        if (array_key_exists('sandbox', $data)) {
            Setting::set('mp_sandbox', (bool) $data['sandbox']);
        }

        if (array_key_exists('test_cards_enabled', $data)) {
            Setting::set('mp_test_cards_enabled', (bool) $data['test_cards_enabled']);
        }

        return back()->with('success', 'Pasarela de pago actualizada correctamente.');
    }

    /**
     * Revela las credenciales tras validar la contraseña definida en
     * DEVELOPER_SETTINGS_PASSWORD.
     */
    public function revealGateway(Request $request, MercadoPagoService $mercadoPago)
    {
        $this->ensureDeveloperAccess($request);

        $data = $request->validate([
            'password' => 'required|string',
        ]);

        $expected = (string) config('services.mercadopago.developer_password');

        if (! hash_equals($expected, (string) $data['password'])) {
            throw ValidationException::withMessages([
                'password' => 'La contraseña no es correcta.',
            ]);
        }

        return response()->json([
            'public_key' => $mercadoPago->publicKey(),
            'access_token' => $mercadoPago->accessToken(),
        ]);
    }

    /**
     * Diagnostica las credenciales guardadas (valida el token e indica si es
     * de prueba o de producción). Se usa desde el panel de desarrollador.
     */
    public function checkGateway(Request $request, MercadoPagoService $mercadoPago)
    {
        $this->ensureDeveloperAccess($request);

        return response()->json($mercadoPago->inspectCredentials());
    }

    private function gatewayPayload(MercadoPagoService $mercadoPago): array
    {
        $publicKey = (string) $mercadoPago->publicKey();
        $accessToken = (string) $mercadoPago->accessToken();

        return [
            'configured' => $mercadoPago->isConfigured(),
            'sandbox' => $mercadoPago->isSandbox(),
            'warning' => $mercadoPago->configurationError(),
            'has_public_key' => filled($publicKey),
            'has_access_token' => filled($accessToken),
            'public_key_masked' => filled($publicKey) ? Setting::maskSecret($publicKey) : null,
            'access_token_masked' => filled($accessToken) ? Setting::maskSecret($accessToken) : null,
            'test_cards_enabled' => Setting::bool('mp_test_cards_enabled'),
            'brands' => MpTestCard::BRANDS,
            'card_types' => MpTestCard::CARD_TYPES,
            'statuses' => MpTestCard::STATUSES,
        ];
    }

    private function ensureDeveloperAccess(Request $request): void
    {
        abort_unless($request->user()?->can('roles.index'), 403);
    }
}
