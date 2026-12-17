<?php

namespace Tests\Feature;

use App\Models\CareerLog;
use App\Models\OffboardingCase;
use App\Models\PayrollItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OffboardingV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_resign_and_termination_offboarding_flow_with_hr_isolation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. Finance CANNOT access Offboarding (HR & Owner only)
        $this->actingAs($finance)->get(route('app.offboarding.index'))->assertForbidden();

        // 2. Staff submits Resign from /ess/requests
        $this->actingAs($staff)->post(route('ess.requests.resign'), [
            'last_working_day' => now()->addDays(14)->toDateString(),
            'reason' => 'Melanjutkan pendidikan S2.',
        ])->assertRedirect();

        $case = OffboardingCase::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame('Menunggu Manager', $case->status);

        // 3. Manager IT approves Level 1 -> moves to HR
        $this->actingAs($mgrIt)->patch(route('app.offboarding.l1-review', $case), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Proses HR', $case->fresh()->status);
        $this->assertSame('Masa Notice', $staff->fresh()->employment_status);

        // 4. HR toggles checklist, opens Paklaring PDF, and finalizes Offboarding
        $this->actingAs($hr)->patch(route('app.offboarding.checklist', $case), ['index' => 0])->assertRedirect();
        $this->actingAs($hr)->get(route('app.offboarding.paklaring', $case))->assertOk()->assertSee('SURAT KETERANGAN KERJA');

        $this->actingAs($hr)->post(route('app.offboarding.finalize', $case))->assertRedirect();

        $deactivated = $staff->fresh();
        $this->assertFalse($deactivated->is_active);
        $this->assertSame('Resign', $deactivated->employment_status);
        $this->assertDatabaseHas('career_logs', ['user_id' => $staff->id, 'title' => 'Offboarding Selesai — Resign']);

        // 5. Deactivated employee is blocked from login AND excluded from next Payroll Run
        auth()->logout();
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->actingAs($finance)->post(route('app.payroll.generate'), ['period' => now()->addMonth()->format('Y-m')])->assertRedirect();
        $this->assertDatabaseMissing('payroll_items', ['user_id' => $staff->id]);
    }
}
