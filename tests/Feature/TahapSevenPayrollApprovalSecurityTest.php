<?php

namespace Tests\Feature;

use App\Models\ApprovalAuthority;
use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollConfig;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapSevenPayrollApprovalSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_thirteen_step_payroll_flow_with_configurable_formula_lock_reopen_and_failed_transfer(): void
    {
        $finance = User::query()->where('email', 'finance@nusantara.id')->firstOrFail();
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();

        $period = now()->format('Y-m');

        // 0. Configure custom company payroll formula (no hardcoded assumptions)
        $this->actingAs($finance)
            ->post(route('app.payroll.config.update'), [
                'allowance_rate_percent' => 15,
                'overtime_divisor_hours' => 173,
                'overtime_multiplier' => 2.0,
                'bpjs_rate_percent' => 2,
                'tax_rate_percent' => 0,
                'tax_threshold' => 10000000,
                'late_penalty_per_day' => 50000,
                'unpaid_leave_deduction_per_day' => 0,
                'formula_notes' => 'Kebijakan payroll internal PT Nusantara Q4.',
            ])
            ->assertRedirect();

        $config = PayrollConfig::forTenant($finance->tenant_id);
        $this->assertEquals(15.0, $config->allowance_rate_percent);
        $this->assertEquals(50000, $config->late_penalty_per_day);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll.config_updated']);

        // Seed attendance (1 late day), approved leave (1 day), approved overtime (2h), approved claim (250k)
        AttendanceLog::query()->create([
            'tenant_id' => $finance->tenant_id,
            'user_id' => $staff->id,
            'attendance_date' => now()->startOfMonth()->addDay()->toDateString(),
            'clock_in_at' => now()->startOfMonth()->addDay()->setTime(9, 15),
            'status' => 'Terlambat',
            'mood' => 'fokus',
        ]);
        LeaveRequest::query()->create([
            'tenant_id' => $finance->tenant_id,
            'user_id' => $staff->id,
            'type' => 'Cuti Tahunan',
            'start_date' => now()->startOfMonth()->addDays(2)->toDateString(),
            'end_date' => now()->startOfMonth()->addDays(2)->toDateString(),
            'days_count' => 1,
            'reason' => 'Keperluan keluarga',
            'status' => 'Disetujui',
        ]);
        OvertimeRequest::query()->create([
            'tenant_id' => $finance->tenant_id,
            'user_id' => $staff->id,
            'overtime_date' => now()->startOfMonth()->addDays(3)->toDateString(),
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'hours' => 2,
            'reason' => 'Deploy rilis bulanan',
            'status' => 'Disetujui',
        ]);
        $claim = ClaimRequest::query()->create([
            'tenant_id' => $finance->tenant_id,
            'user_id' => $staff->id,
            'category' => 'Transportasi',
            'claim_date' => now()->startOfMonth()->addDays(4)->toDateString(),
            'amount' => 250000,
            'description' => 'Transport kunjungan klien',
            'status' => 'Disetujui',
        ]);

        // Steps 1-5: Finance opens period & generates payroll using configured formula
        $this->actingAs($finance)
            ->post(route('app.payroll.generate'), ['period' => $period])
            ->assertRedirect();

        $run = PayrollRun::query()->where('tenant_id', $finance->tenant_id)->where('period', $period)->firstOrFail();
        $staffItem = PayrollItem::query()->where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();

        $this->assertGreaterThanOrEqual(1, $staffItem->attendance_days);
        $this->assertGreaterThanOrEqual(1, $staffItem->late_days);
        $this->assertGreaterThanOrEqual(1, $staffItem->leave_days);
        $this->assertGreaterThanOrEqual(250000, $staffItem->reimbursement_pay);
        $this->assertSame((int) round($staff->base_salary * 0.15), $staffItem->allowance);
        $this->assertSame((int) round($staff->base_salary * 0.02), $staffItem->bpjs_deduction);
        $this->assertSame(0, $staffItem->tax_deduction); // tax_rate_percent configured to 0%

        // Step 6: HR Manager validates attendance & HR data
        $this->actingAs($hrManager)
            ->post(route('app.payroll.hr-validate', $run), [
                'hr_validation_note' => 'Absensi, cuti, dan lembur sudah cocok dengan rekap HR.',
            ])
            ->assertRedirect();

        $run->refresh();
        $this->assertSame($hrManager->id, $run->hr_validated_by);
        $this->assertNotNull($run->hr_validated_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll.hr_validated']);

        // Step 8-9: Finance reconciles & submits for approval
        $this->actingAs($finance)
            ->get(route('app.payroll.reconcile', $run))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->actingAs($finance)
            ->post(route('app.payroll.submit', $run))
            ->assertRedirect();

        // Step 10: Owner approves -> Payroll is LOCKED!
        $this->actingAs($owner)
            ->post(route('app.payroll.owner-review', $run), ['decision' => 'approve'])
            ->assertRedirect();

        $run->refresh();
        $this->assertTrue($run->is_locked);
        $this->assertSame('Disetujui Owner', $run->status);

        // Security check: Locked payroll CANNOT be silently adjusted!
        $this->actingAs($finance)
            ->patch(route('app.payroll.items.adjust', $staffItem), [
                'bonus_pay' => 500000,
                'other_deduction' => 0,
            ])
            ->assertStatus(422);

        // Reopen with mandatory reason -> allows adjustment with audit trail -> re-approve
        $this->actingAs($owner)
            ->post(route('app.payroll.reopen', $run), [
                'reopen_reason' => 'Penambahan bonus insentif proyek yang baru disetujui direksi.',
            ])
            ->assertRedirect();

        $run->refresh();
        $this->assertFalse($run->is_locked);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll.reopened']);

        $this->actingAs($finance)
            ->patch(route('app.payroll.items.adjust', $staffItem), [
                'bonus_pay' => 500000,
                'other_deduction' => 0,
                'adjustment_reason' => 'Bonus insentif proyek Q4',
            ])
            ->assertRedirect();

        $this->assertSame('Bonus insentif proyek Q4', $staffItem->fresh()->adjustment_reason);

        // Re-approve & lock again
        $this->actingAs($finance)->post(route('app.payroll.submit', $run))->assertRedirect();
        $this->actingAs($owner)->post(route('app.payroll.owner-review', $run), ['decision' => 'approve'])->assertRedirect();

        // Steps 11-12: Failed Transfer Handling -> then Retry Succeeds
        $this->actingAs($finance)
            ->patch(route('app.payroll.items.transfer', $staffItem), [
                'transfer_status' => 'Gagal',
                'transfer_failure_reason' => 'Nomor rekening tujuan tidak aktif / salah digit.',
            ])
            ->assertRedirect();

        $staffItem->refresh();
        $this->assertSame('Gagal', $staffItem->transfer_status);
        $this->assertSame('Transfer Gagal', $staffItem->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll.transfer_failed']);

        // Retry transfer succeeds -> payslip released for employee
        $this->actingAs($finance)
            ->patch(route('app.payroll.items.transfer', $staffItem), [
                'transfer_status' => 'Berhasil',
                'transfer_reference' => 'TRF-BCA-998877',
            ])
            ->assertRedirect();

        $staffItem->refresh();
        $this->assertSame('Berhasil', $staffItem->transfer_status);
        $this->assertSame('Dibayar', $staffItem->payment_status);

        // Finalize pay run -> approved claim automatically marked Dibayar
        $this->actingAs($finance)
            ->post(route('app.payroll.pay', $run))
            ->assertRedirect();
        $this->assertSame('Dibayar', $claim->fresh()->status);

        // Step 13: Employee sees own payslip, CANNOT see another employee's payslip
        $this->actingAs($staff)
            ->get(route('ess.payslips.show', $staffItem))
            ->assertOk();

        $otherItem = PayrollItem::query()->where('payroll_run_id', $run->id)->where('user_id', '!=', $staff->id)->firstOrFail();
        $this->actingAs($staff)
            ->get(route('ess.payslips.show', $otherItem))
            ->assertForbidden();
    }

    public function test_payroll_security_and_dynamic_approval_workflow_resolver(): void
    {
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        // Manager & HR Staff cannot access Finance Payroll management
        $this->actingAs($manager)->get(route('app.payroll.index'))->assertForbidden();
        $this->actingAs($hrStaff)->get(route('app.payroll.index'))->assertForbidden();

        // Dynamic ApprovalWorkflowService resolves approvers from ApprovalAuthority & Org Hierarchy
        ApprovalAuthority::query()->updateOrCreate(
            [
                'tenant_id' => $owner->tenant_id,
                'workflow_type' => 'payroll',
                'stage_order' => 1,
            ],
            [
                'stage_name' => 'Persetujuan Final Direktur',
                'approver_role_slug' => 'owner',
                'min_amount' => 0,
                'max_amount' => null,
                'is_active' => true,
            ]
        );

        $payrollApprovers = ApprovalWorkflowService::resolveApprovers($owner->tenant_id, 'payroll', 1, null, 50000000);
        $this->assertTrue($payrollApprovers->contains('id', $owner->id));
        $this->assertFalse($payrollApprovers->contains('id', $staff->id));

        // Direct manager resolved dynamically for employee leave L1
        $staff->update(['manager_id' => $manager->id]);
        $this->assertTrue(ApprovalWorkflowService::canApprove($manager, 'leave', 1, $staff));
    }
}
