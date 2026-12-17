<?php

namespace Tests\Feature;

use App\Models\ClaimRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_finance_generate_owner_approve_pay_and_employee_payslip_flow(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();

        // Approve overtime & claim first so payroll pulls them automatically
        OvertimeRequest::where('user_id', $operator->id)->update(['status' => 'Disetujui']);
        ClaimRequest::where('user_id', $staff->id)->update(['status' => 'Disetujui']);

        $period = now()->format('Y-m');

        // 1. Finance generates Draft Payroll
        $this->actingAs($finance)->post(route('app.payroll.generate'), ['period' => $period])->assertRedirect();

        $run = PayrollRun::where('period', $period)->firstOrFail();
        $this->assertSame('Draft', $run->status);
        $this->assertGreaterThan(0, $run->total_net);

        $operatorItem = PayrollItem::where('payroll_run_id', $run->id)->where('user_id', $operator->id)->firstOrFail();
        $this->assertGreaterThan(0, $operatorItem->overtime_pay);

        $staffItem = PayrollItem::where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        $this->assertSame(175000, $staffItem->reimbursement_pay);

        // 2. Finance submits Draft to Owner
        $this->actingAs($finance)->post(route('app.payroll.submit', $run))->assertRedirect();
        $this->assertSame('Menunggu Owner', $run->fresh()->status);

        // Finance CANNOT self-approve as Owner
        $this->actingAs($finance)->post(route('app.payroll.owner-review', $run), ['decision' => 'approve'])->assertForbidden();

        // 3. Owner requests revision without owner_note (regression test), then Finance resubmits and Owner approves
        $this->actingAs($owner)->post(route('app.payroll.owner-review', $run), ['decision' => 'revise'])->assertRedirect();
        $this->assertSame('Draft', $run->fresh()->status);
        $this->assertNotEmpty($run->fresh()->owner_note);

        $this->actingAs($finance)->post(route('app.payroll.submit', $run))->assertRedirect();
        $this->actingAs($owner)->post(route('app.payroll.owner-review', $run), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('Disetujui Owner', $run->fresh()->status);

        // 4. Finance pays & releases payslips + exports Bank CSV
        $this->actingAs($finance)->post(route('app.payroll.pay', $run))->assertRedirect();
        $this->assertSame('Dibayar', $run->fresh()->status);

        $this->actingAs($finance)->get(route('app.payroll.export-csv', $run))->assertOk();

        // 5. Employee sees & opens their PDF payslip
        $this->actingAs($staff)->get(route('ess.payslips.index'))->assertOk()->assertSee($period);
        $this->actingAs($staff)->get(route('ess.payslips.show', $staffItem))->assertOk()->assertSee('SLIP GAJI RESMI');
    }
}
