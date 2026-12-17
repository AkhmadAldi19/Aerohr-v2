<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1bSuspendedTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_suspended_tenant_is_blocked_on_global_auth_routes_but_can_still_logout(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        // Active tenant retains normal access
        $this->actingAs($owner)->post(route('notifications.read-all'))->assertRedirect();
        $this->actingAs($owner)->get(route('calendar.index'))->assertOk();
        $this->actingAs($owner)->get(route('profile.show'))->assertOk();
        $this->actingAs($owner)->getJson(route('search.quick', ['q' => 'Nusantara']))->assertOk();

        // Suspend tenant mid-session
        $owner->tenant->update(['is_active' => false]);
        $owner->refresh();

        $this->actingAs($owner)->post(route('notifications.read-all'))->assertForbidden();
        $this->actingAs($owner)->get(route('calendar.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('profile.show'))->assertForbidden();
        $this->actingAs($owner)->getJson(route('search.quick', ['q' => 'Nusantara']))->assertForbidden();

        // Logout MUST remain available
        $this->actingAs($owner)->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_superadmin_and_applicant_global_routes_remain_functional(): void
    {
        $superadmin = User::query()->where('email', 'superadmin@aerohr.id')->firstOrFail();
        $applicant = User::query()->where('email', 'pelamar@email.com')->firstOrFail();

        $this->actingAs($superadmin)->get(route('profile.show'))->assertOk();
        $this->actingAs($superadmin)->get(route('calendar.index'))->assertOk();
        $this->actingAs($applicant)->get(route('profile.show'))->assertOk();
        $this->actingAs($applicant)->get(route('calendar.index'))->assertOk();
    }
}
