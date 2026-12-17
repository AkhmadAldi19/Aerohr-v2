<?php

namespace Tests\Feature;

use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrOperationsV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_multi_level_approvals_attendance_and_factory_exclusion_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();

        // 1. Factory operator does NOT see Proyek; Office staff DOES
        $this->actingAs($operator)->get('/ess')->assertOk()->assertDontSee('>Proyek<', false);
        $this->actingAs($staff)->get('/ess')->assertOk()->assertSee('>Proyek<', false);

        // 2. Multi-level Leave Approval: Manager L1 -> HR Final -> quota deducted
        $leave = LeaveRequest::where('user_id', $staff->id)->firstOrFail();
        $initialQuota = $staff->annual_leave_quota;

        $this->actingAs($mgrIt)->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Menunggu HR', $leave->fresh()->status);

        $this->actingAs($hr)->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Disetujui', $leave->fresh()->status);
        $this->assertSame($initialQuota - $leave->days_count, $staff->fresh()->annual_leave_quota);

        // 3. Multi-level Overtime Approval: Mandor L1 -> HR Final
        $overtime = OvertimeRequest::where('user_id', $operator->id)->firstOrFail();
        $this->actingAs($mandor)->patch(route('app.approvals.overtimes.review', $overtime), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Menunggu HR', $overtime->fresh()->status);
        $this->actingAs($hr)->patch(route('app.approvals.overtimes.review', $overtime), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Disetujui', $overtime->fresh()->status);

        // 4. Multi-level Claim Approval: Manager L1 -> Finance Final
        $claim = ClaimRequest::where('user_id', $staff->id)->firstOrFail();
        $this->actingAs($mgrIt)->patch(route('app.approvals.claims.review', $claim), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Menunggu Finance', $claim->fresh()->status);
        $this->actingAs($finance)->patch(route('app.approvals.claims.review', $claim), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Disetujui', $claim->fresh()->status);

        // 5. HR records a Career Log & views Attendance Monitor
        $this->actingAs($hr)->post(route('app.employees.career-logs.store', $staff), [
            'category' => 'Penghargaan',
            'title' => 'Best Designer Q4',
            'effective_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($hr)->get(route('app.attendance.index'))->assertOk()->assertSee('Shift 1 (Pagi)');
    }
}
