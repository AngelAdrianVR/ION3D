<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Obtenemos el usuario actual (si existe)
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                // Si hay usuario, obtenemos sus roles (array de nombres)
                'roles' => $user ? $user->getRoleNames() : [],
                // Si hay usuario, obtenemos TODOS sus permisos (directos + heredados de roles)
                'permissions' => $user ? $user->getAllPermissions()->pluck('name') : [],
            ],
            // Habilita los botones de compra en línea y el carrito en todo el sitio
            'onlinePaymentsEnabled' => \App\Models\Setting::bool('online_payments_enabled'),
        ];
    }
}