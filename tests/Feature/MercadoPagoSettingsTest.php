<?php

namespace Tests\Feature;

use App\Models\MpTestCard;
use App\Models\Setting;
use App\Models\User;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MercadoPagoSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.mercadopago.developer_password', 'NODO_develop');
    }

    public function test_gateway_credentials_are_stored_encrypted_and_used_by_the_service(): void
    {
        $user = $this->developer();

        $this->actingAs($user)
            ->put(route('settings.gateway.update'), [
                'public_key' => 'TEST-PUBLIC-KEY-123',
                'access_token' => 'TEST-ACCESS-TOKEN-456',
                'sandbox' => true,
            ])
            ->assertRedirect();

        $rawToken = DB::table('settings')->where('key', 'mp_access_token')->value('value');
        $rawKey = DB::table('settings')->where('key', 'mp_public_key')->value('value');

        $this->assertNotSame('TEST-ACCESS-TOKEN-456', $rawToken);
        $this->assertNotSame('TEST-PUBLIC-KEY-123', $rawKey);
        $this->assertTrue(Setting::bool('mp_sandbox'));

        $service = app(MercadoPagoService::class);

        $this->assertTrue($service->isSandbox());
        $this->assertSame('TEST-ACCESS-TOKEN-456', $service->accessToken());
        $this->assertSame('TEST-PUBLIC-KEY-123', $service->publicKey());
        $this->assertNull($service->configurationError());
    }

    public function test_sandbox_rejects_production_credentials_and_vice_versa(): void
    {
        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'nickname' => 'REAL_SELLER',
                'email' => 'vendedor@example.com',
                'tags' => ['user_product_seller'],
            ], 200),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-PRODUCTION');
        Setting::set('mp_sandbox', true);

        $this->assertStringContainsString('Access Token de prueba', app(MercadoPagoService::class)->configurationError());

        Setting::setEncrypted('mp_access_token', 'TEST-ACCESS');
        Setting::set('mp_sandbox', false);

        $this->assertStringContainsString('Access Token de producción', app(MercadoPagoService::class)->configurationError());

        Setting::setEncrypted('mp_access_token', 'APP_USR-PRODUCTION');
        Setting::set('mp_sandbox', false);

        $this->assertNull(app(MercadoPagoService::class)->configurationError());
    }

    public function test_production_mode_rejects_credentials_of_a_test_account(): void
    {
        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'nickname' => 'TESTUSER6347261980786894230',
                'email' => 'test_user_6347261980786894230@testuser.com',
                'tags' => ['test_user', 'user_product_seller'],
            ], 200),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-ACCOUNT-TOKEN');
        Setting::set('mp_sandbox', false);

        $error = app(MercadoPagoService::class)->configurationError();

        $this->assertIsString($error);
        $this->assertStringContainsString('cuenta de prueba', $error);
    }

    public function test_sandbox_accepts_new_app_usr_test_credentials(): void
    {
        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'nickname' => 'TESTUSER6347261980786894230',
                'email' => 'test_user_6347261980786894230@testuser.com',
                'tags' => ['test_user', 'user_product_seller'],
            ], 200),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-ACCOUNT-TOKEN');
        Setting::setEncrypted('mp_public_key', 'APP_USR-TEST-PUBLIC-KEY');
        Setting::set('mp_sandbox', true);

        $service = app(MercadoPagoService::class);

        $this->assertTrue($service->hasTestCredentials());
        $this->assertNull($service->configurationError());
    }

    public function test_sandbox_requires_public_key_for_card_tokenization(): void
    {
        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'nickname' => 'TESTUSER123456789',
                'email' => 'test_user_123456789@testuser.com',
                'tags' => ['test_user'],
            ], 200),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-ACCOUNT-TOKEN');
        Setting::set('mp_sandbox', true);

        $this->assertStringContainsString(
            'Public Key de prueba',
            app(MercadoPagoService::class)->configurationError()
        );
    }

    public function test_same_card_number_can_have_multiple_test_scenarios(): void
    {
        $user = $this->developer();

        $payload = [
            'brand' => 'mastercard',
            'card_type' => 'credit',
            'number' => '5474 9254 3267 0366',
            'expiration_month' => 11,
            'expiration_year' => 30,
            'security_code' => '123',
            'is_active' => true,
        ];

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), [...$payload, 'status' => 'APRO', 'holder_name' => 'APRO'])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), [...$payload, 'status' => 'FUND', 'holder_name' => 'FUND'])
            ->assertRedirect();

        $this->assertSame(2, MpTestCard::query()->count());

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), [...$payload, 'status' => 'FUND', 'holder_name' => 'FUND'])
            ->assertSessionHasErrors('number');

        $this->assertSame(2, MpTestCard::query()->count());
    }

    public function test_credentials_check_uses_test_account_in_sandbox_without_card_token_probe(): void
    {
        $user = $this->developer();

        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'id' => 123456789,
                'nickname' => 'TESTUSER123456789',
                'email' => 'test_user_123456789@testuser.com',
                'site_id' => 'MLM',
                'tags' => ['test_user'],
            ], 200),
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN', 'live_mode' => true], 201),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-ACCOUNT-TOKEN');
        Setting::setEncrypted('mp_public_key', 'APP_USR-TEST-PUBLIC-KEY');
        Setting::set('mp_sandbox', true);

        $this->actingAs($user)
            ->postJson(route('settings.gateway.check'))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'live_mode' => null,
                'sandbox' => true,
            ])
            ->assertJsonPath('account.is_test', true);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/card_tokens'));
    }

    public function test_credentials_check_accepts_test_token_in_sandbox(): void
    {
        $user = $this->developer();

        Cache::flush();
        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'id' => 123,
                'nickname' => 'TESTUSER123',
                'email' => 'test_user_123@testuser.com',
                'site_id' => 'MLM',
                'tags' => ['test_user'],
            ], 200),
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN', 'live_mode' => false], 201),
        ]);

        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-TOKEN');
        Setting::setEncrypted('mp_public_key', 'APP_USR-TEST-PUBLIC-KEY');
        Setting::set('mp_sandbox', true);

        $this->actingAs($user)
            ->postJson(route('settings.gateway.check'))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'live_mode' => null,
            ]);
    }

    public function test_credentials_check_requires_developer_access(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->postJson(route('settings.gateway.check'))
            ->assertForbidden();
    }

    public function test_reveal_endpoint_requires_the_developer_password(): void
    {
        $user = $this->developer();

        Setting::setEncrypted('mp_public_key', 'PK-VALUE');
        Setting::setEncrypted('mp_access_token', 'AT-VALUE');

        $this->actingAs($user)
            ->postJson(route('settings.gateway.reveal'), [
                'password' => 'contrasena-incorrecta',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->actingAs($user)
            ->postJson(route('settings.gateway.reveal'), [
                'password' => 'NODO_develop',
            ])
            ->assertOk()
            ->assertJson([
                'public_key' => 'PK-VALUE',
                'access_token' => 'AT-VALUE',
            ]);
    }

    public function test_test_cards_can_be_created_updated_and_deleted_with_encrypted_data(): void
    {
        $user = $this->developer();

        $payload = [
            'brand' => 'visa',
            'card_type' => 'credit',
            'status' => 'APRO',
            'number' => '4509 9535 6623 3704',
            'holder_name' => 'APRO',
            'expiration_month' => 11,
            'expiration_year' => 30,
            'security_code' => '123',
            'is_active' => true,
            'sort_order' => 3,
        ];

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), $payload)
            ->assertRedirect();

        $card = MpTestCard::query()->firstOrFail();

        $this->assertSame('4509953566233704', $card->number);
        $this->assertSame('123', $card->security_code);
        $this->assertSame(2030, $card->expiration_year);

        $rawNumber = DB::table('mp_test_cards')->where('id', $card->id)->value('number');
        $rawCvv = DB::table('mp_test_cards')->where('id', $card->id)->value('security_code');

        $this->assertNotSame('4509953566233704', $rawNumber);
        $this->assertNotSame('123', $rawCvv);

        $this->actingAs($user)
            ->put(route('settings.test-cards.update', $card), [
                ...$payload,
                'status' => 'OTHE',
                'holder_name' => 'TITULAR EDITADO',
            ])
            ->assertRedirect();

        $card->refresh();

        $this->assertSame('OTHE', $card->status);
        $this->assertSame('TITULAR EDITADO', $card->holder_name);

        $this->actingAs($user)
            ->delete(route('settings.test-cards.destroy', $card))
            ->assertRedirect();

        $this->assertDatabaseMissing('mp_test_cards', ['id' => $card->id]);
    }

    public function test_duplicate_test_cards_are_rejected(): void
    {
        $user = $this->developer();

        $payload = [
            'brand' => 'mastercard',
            'card_type' => 'credit',
            'status' => 'APRO',
            'number' => '5474925432670366',
            'holder_name' => 'APRO',
            'expiration_month' => 11,
            'expiration_year' => 30,
            'security_code' => '123',
            'is_active' => true,
            'sort_order' => 1,
        ];

        $this->actingAs($user)->post(route('settings.test-cards.store'), $payload)->assertRedirect();

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), $payload)
            ->assertSessionHasErrors('number');

        $this->assertSame(1, MpTestCard::query()->count());
    }

    public function test_checkout_only_exposes_test_cards_when_sandbox_and_toggle_are_enabled(): void
    {
        Setting::set('online_payments_enabled', true);
        Setting::set('mp_sandbox', true);
        Setting::set('mp_test_cards_enabled', false);

        MpTestCard::create($this->cardAttributes());

        $this->get(route('checkout.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Index')
                ->where('sandbox', true)
                ->where('testCardsEnabled', false)
                ->where('testCards', [])
            );

        Setting::set('mp_test_cards_enabled', true);

        $this->get(route('checkout.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Index')
                ->where('testCardsEnabled', true)
                ->has('testCards', 1)
                ->where('testCards.0.number', '5474925432670366')
                ->where('testCards.0.security_code', '123')
            );

        Setting::set('mp_sandbox', false);

        $this->get(route('checkout.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sandbox', false)
                ->where('testCardsEnabled', false)
                ->where('testCards', [])
            );
    }

    public function test_user_without_permission_cannot_manage_gateway_settings(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        MpTestCard::create($this->cardAttributes());

        $this->actingAs($user)
            ->get(route('settings.general.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Setting/General/Index')
                ->where('testCards', [])
            );

        $this->actingAs($user)
            ->put(route('settings.gateway.update'), [
                'access_token' => 'token',
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('settings.test-cards.store'), [
                'brand' => 'visa',
                'card_type' => 'credit',
                'status' => 'APRO',
                'number' => '4509953566233704',
                'holder_name' => 'APRO',
                'expiration_month' => 11,
                'expiration_year' => 30,
                'security_code' => '123',
            ])
            ->assertForbidden();
    }

    public function test_developer_can_see_full_test_cards_in_settings(): void
    {
        $user = $this->developer();

        MpTestCard::create($this->cardAttributes());

        $this->actingAs($user)
            ->get(route('settings.general.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Setting/General/Index')
                ->has('testCards', 1)
                ->where('testCards.0.number', '5474925432670366')
                ->where('testCards.0.security_code', '123')
            );
    }

    private function developer(): User
    {
        Permission::query()->firstOrCreate(
            ['name' => 'roles.index', 'guard_name' => 'web'],
            ['description' => 'Acceso a la configuración de roles', 'module' => 'Configuración']
        );

        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('roles.index');

        return $user;
    }

    private function cardAttributes(): array
    {
        return [
            'brand' => 'mastercard',
            'card_type' => 'credit',
            'status' => 'APRO',
            'number' => '5474925432670366',
            'fingerprint' => MpTestCard::fingerprintFor('5474925432670366', 'APRO'),
            'holder_name' => 'APRO',
            'expiration_month' => 11,
            'expiration_year' => 2030,
            'security_code' => '123',
            'is_active' => true,
            'sort_order' => 1,
        ];
    }
}
