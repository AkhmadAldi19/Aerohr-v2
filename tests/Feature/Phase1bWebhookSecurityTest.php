<?php

namespace Tests\Feature;

use App\Models\IntegrationConfig;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1bWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_new_integration_key_is_stored_as_hmac_and_authenticates_webhook(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        // Rotate key via store() -> stored as hmac: digest, NOT plaintext
        $resp = $this->actingAs($owner)
            ->post(route('app.integrations.store'), [
                'provider' => 'fingerprint_machine',
                'label' => 'Mesin Absensi Utama',
                'is_enabled' => 1,
                'rotate_key' => 1,
            ])
            ->assertRedirect();

        $plainKey = session('new_integration_api_key');
        $this->assertNotEmpty($plainKey);

        $cfg = IntegrationConfig::query()
            ->where('tenant_id', $owner->tenant_id)
            ->where('provider', 'fingerprint_machine')
            ->firstOrFail();

        $this->assertStringStartsWith('hmac:', (string) $cfg->api_key);
        $this->assertNotSame($plainKey, $cfg->api_key);

        // Push using new plain key succeeds -> 200
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
            'attendance_date' => '2026-12-21',
            'clock_in' => '07:55',
        ], ['X-Aero-Integration-Key' => $plainKey])
            ->assertOk()
            ->assertJson(['ok' => true]);

        // Suspended tenant MUST be rejected 403 even with valid key
        $owner->tenant->update(['is_active' => false]);
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
            'attendance_date' => '2026-12-22',
            'clock_in' => '07:55',
        ], ['X-Aero-Integration-Key' => $plainKey])
            ->assertForbidden();
    }

    public function test_webhook_rejects_disabled_integration_and_invalid_payload(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $cfg = IntegrationConfig::query()
            ->where('tenant_id', $owner->tenant_id)
            ->where('provider', 'fingerprint_machine')
            ->firstOrFail();

        // Invalid payload -> 422
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
        ], ['X-Aero-Integration-Key' => $cfg->api_key])
            ->assertUnprocessable();

        // Disabled integration -> 401
        $cfg->update(['is_enabled' => false]);
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
            'attendance_date' => '2026-12-22',
            'clock_in' => '08:00',
        ], ['X-Aero-Integration-Key' => $cfg->api_key])
            ->assertUnauthorized();
    }
}
