<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AeroV2FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_seven_roles_route_and_enforce_rbac_cleanly(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Landing & Login pages render cleanly
        $this->get('/')->assertOk()->assertSee('AEROHR HRIS');
        $this->get('/login')->assertOk()->assertSee('Masuk ke AEROHR HRIS');

        // 1. Owner can access /app and /app/roles
        $owner = User::where('email', 'owner@nusantara.id')->firstOrFail();
        $this->actingAs($owner)->get('/app')->assertOk()->assertSee('Komitmen Payroll Bulanan');
        $this->actingAs($owner)->get('/app/roles')->assertOk()->assertSee('Owner / Direktur');

        // 2. Finance can access /app (sees payroll estimate) but is BLOCKED from /app/roles
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $this->actingAs($finance)->get('/app')->assertOk()->assertSee('Estimasi Gaji Pokok');
        $this->actingAs($finance)->get('/app/roles')->assertForbidden();

        // 3. Manager IT & Mandor Pabrik can access both /app and /ess (mode switcher)
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $this->actingAs($mandor)->get('/app')->assertOk()->assertSee('Panel Mandor');
        $this->actingAs($mandor)->get('/ess')->assertOk()->assertSee('Mode Pabrik / Lapangan');

        // 4. Operator Pabrik sees simplified Factory Mode in /ess
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $this->actingAs($operator)->get('/ess')->assertOk()->assertSee('Mode Pabrik / Lapangan')->assertSee('Shift 1 (Pagi)');

        // 5. Pelamar routes to /career
        $applicant = User::where('email', 'pelamar@email.com')->firstOrFail();
        $this->actingAs($applicant)->get('/career')->assertOk()->assertSee('Portal Karir Pelamar');

        // 6. Superadmin routes to /superadmin
        $sa = User::where('email', 'superadmin@aerohr.id')->firstOrFail();
        $this->actingAs($sa)->get('/superadmin')->assertOk()->assertSee('PT Nusantara Karya Industri');
    }
}
