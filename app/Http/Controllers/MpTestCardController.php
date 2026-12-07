<?php

namespace App\Http\Controllers;

use App\Models\MpTestCard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MpTestCardController extends Controller
{
    public function store(Request $request)
    {
        $this->ensureDeveloperAccess($request);

        $data = $this->validated($request);
        $fingerprint = MpTestCard::fingerprintFor($data['number'], $data['holder_name']);

        if (MpTestCard::query()->where('fingerprint', $fingerprint)->exists()) {
            throw ValidationException::withMessages([
                'number' => 'Ya existe una tarjeta de prueba con este número y titular.',
            ]);
        }

        $data['fingerprint'] = $fingerprint;

        MpTestCard::create($data);

        return back()->with('success', 'Tarjeta de prueba agregada correctamente.');
    }

    public function update(Request $request, MpTestCard $testCard)
    {
        $this->ensureDeveloperAccess($request);

        $data = $this->validated($request);
        $fingerprint = MpTestCard::fingerprintFor($data['number'], $data['holder_name']);

        $duplicate = MpTestCard::query()
            ->where('fingerprint', $fingerprint)
            ->whereKeyNot($testCard->getKey())
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'number' => 'Otra tarjeta de prueba ya usa este número con el mismo titular.',
            ]);
        }

        $data['fingerprint'] = $fingerprint;

        $testCard->update($data);

        return back()->with('success', 'Tarjeta de prueba actualizada correctamente.');
    }

    public function destroy(Request $request, MpTestCard $testCard)
    {
        $this->ensureDeveloperAccess($request);

        $testCard->delete();

        return back()->with('success', 'Tarjeta de prueba eliminada correctamente.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'brand' => ['required', Rule::in(array_keys(MpTestCard::BRANDS))],
            'card_type' => ['required', Rule::in(array_keys(MpTestCard::CARD_TYPES))],
            'status' => ['required', Rule::in(array_keys(MpTestCard::STATUSES))],
            'number' => ['required', 'string', 'max:30', 'regex:/^[0-9\s\-]+$/'],
            'holder_name' => ['required', 'string', 'max:80'],
            'expiration_month' => ['required', 'integer', 'between:1,12'],
            'expiration_year' => ['required', 'integer', 'between:0,2100'],
            'security_code' => ['required', 'string', 'regex:/^[0-9]{3,4}$/'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,9999'],
        ]);

        $number = preg_replace('/\D+/', '', $data['number']);

        if (strlen($number) < 13 || strlen($number) > 19) {
            throw ValidationException::withMessages([
                'number' => 'El número de tarjeta debe tener entre 13 y 19 dígitos.',
            ]);
        }

        $year = (int) $data['expiration_year'];

        return [
            'brand' => $data['brand'],
            'card_type' => $data['card_type'],
            'status' => $data['status'],
            'number' => $number,
            'holder_name' => trim($data['holder_name']),
            'expiration_month' => (int) $data['expiration_month'],
            'expiration_year' => $year < 100 ? 2000 + $year : $year,
            'security_code' => $data['security_code'],
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    private function ensureDeveloperAccess(Request $request): void
    {
        abort_unless($request->user()?->can('roles.index'), 403);
    }
}
