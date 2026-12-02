<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingController extends Controller
{
    /**
     * Configuraciones generales del sitio.
     */
    public function index()
    {
        return Inertia::render('Setting/General/Index', [
            'settings' => [
                'online_payments_enabled' => Setting::bool('online_payments_enabled'),
                'payment_gateway_enabled' => Setting::bool('payment_gateway_enabled', true),
            ],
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
}
