<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\IntegrationConfig;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase2WebhookRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenantWithIntegration(string $slug, string $rawKey, ?int $customLimit = null): array
    {
        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => ['settings.manage'],
            'is_system' => true,
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'employee_code' => "EMP-{$slug}-01",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        $config = IntegrationConfig::query()->create([
            'tenant_id' => $tenant->id,
            'provider' => 'fingerprint_machine',
            'label' => "Mesin {$slug}",
            'api_key' => 'hmac:'.hash_hmac('sha256', $rawKey, (string) config('app.key')),
            'is_enabled' => true,
            'rate_limit_per_minute' => $customLimit,
        ]);

        return [$tenant, $owner, $config];
    }

    public function test_configurable_bounded_rate_limit_and_independent_tenant_buckets(): void
    {
        // Set platform bounds low enough for fast deterministic testing: min 2, default 60, max 100
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MIN, 2);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MAX, 100);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_DEFAULT, 60);

        $keyA = 'aero_tenant_a_key_00001';
        $keyB = 'aero_tenant_b_key_00002';
        [$tenantA, $ownerA] = $this->seedTenantWithIntegration('rl-a', $keyA, 2);
        [$tenantB] = $this->seedTenantWithIntegration('rl-b', $keyB, 5);

        // Tenant admin cannot set rate limit below platform min or above platform max
        $this->actingAs($ownerA)
            ->post(route('app.integrations.store'), [
                'provider' => 'fingerprint_machine',
                'label' => 'Mesin A',
                'rate_limit_per_minute' => 0,
            ])
            ->assertSessionHasErrors('rate_limit_per_minute');

        $this->actingAs($ownerA)
            ->post(route('app.integrations.store'), [
                'provider' => 'fingerprint_machine',
                'label' => 'Mesin A',
                'rate_limit_per_minute' => 9999,
            ])
            ->assertSessionHasErrors('rate_limit_per_minute');

        // Tenant admin cannot access Superadmin platform bounds endpoint
        $this->actingAs($ownerA)
            ->patch(route('superadmin.settings.rate-bounds'), [
                'webhook_rate_min' => 5,
                'webhook_rate_default' => 60,
                'webhook_rate_max' => 600,
            ])
            ->assertForbidden();

        // Exhaust Tenant A's 2 req/min bucket -> 3rd request returns 429 with Retry-After
        $payloadA = ['employee_code' => 'EMP-rl-a-01', 'attendance_date' => '2026-12-17', 'clock_in' => '08:00'];
        $this->withHeaders(['X-Aero-Integration-Key' => $keyA])->postJson(route('integrations.attendance-push'), $payloadA)->assertOk();
        $this->withHeaders(['X-Aero-Integration-Key' => $keyA])->postJson(route('integrations.attendance-push'), $payloadA)->assertOk();
        $this->withHeaders(['X-Aero-Integration-Key' => $keyA])
            ->postJson(route('integrations.attendance-push'), $payloadA)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // Tenant B's independent bucket is completely unaffected!
        $payloadB = ['employee_code' => 'EMP-rl-b-01', 'attendance_date' => '2026-12-17', 'clock_in' => '08:00'];
        $this->withHeaders(['X-Aero-Integration-Key' => $keyB])
            ->postJson(route('integrations.attendance-push'), $payloadB)
            ->assertOk();

        RateLimiter::clear('attendance-webhook');
    }
}
