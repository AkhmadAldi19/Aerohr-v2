<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\DivisionMessage;
use App\Models\DivisionReport;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SaasInvoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriorityTwoV2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_employee_bank_account_payroll_adjust_and_csv_export(): void
    {
        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. HR updates employee bank details
        $this->actingAs($hr)
            ->patch(route('app.employees.update', $staff), [
                'name' => $staff->name,
                'position_title' => $staff->position_title,
                'department_id' => $staff->department_id,
                'work_shift_id' => $staff->work_shift_id,
                'base_salary' => $staff->base_salary,
                'annual_leave_quota' => $staff->annual_leave_quota ?? 12,
                'bank_name' => 'BNI',
                'bank_account' => '0998877665',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertSame('BNI', $staff->bank_name);
        $this->assertSame('0998877665', $staff->bank_account);

        // 2. Finance generates payroll and adjusts bonus & other deduction
        $this->actingAs($finance)
            ->post(route('app.payroll.generate'), ['period' => '2026-12'])
            ->assertRedirect();

        $run = PayrollRun::where('period', '2026-12')->firstOrFail();
        $item = PayrollItem::where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        $initialNet = $item->net_salary;

        $this->actingAs($finance)
            ->patch(route('app.payroll.items.adjust', $item), [
                'bonus_pay' => 1000000,
                'other_deduction' => 250000,
            ])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame(1000000, $item->bonus_pay);
        $this->assertSame(250000, $item->other_deduction);
        $this->assertSame($initialNet + 750000, $item->net_salary);

        // 3. Export CSV includes Bank and No Rekening columns & updated values
        $response = $this->actingAs($finance)->get(route('app.payroll.export-csv', $run));
        $response->assertOk();
        $csv = $response->getContent();
        $this->assertStringContainsString('Bank', $csv);
        $this->assertStringContainsString('No Rekening', $csv);
        $this->assertStringContainsString('BNI', $csv);
        $this->assertStringContainsString('0998877665', $csv);
    }

    public function test_communication_hub_announcements_chat_and_division_reports(): void
    {
        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();

        // 1. HR posts announcement
        $this->actingAs($hr)
            ->post(route('hub.announcements.store'), [
                'title' => 'Libur Bersama Akhir Tahun',
                'body' => 'Kantor dan pabrik libur mulai tanggal 25 Desember.',
                'is_pinned' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('announcements', [
            'title' => 'Libur Bersama Akhir Tahun',
            'is_pinned' => true,
        ]);

        // 2. Staff posts division chat message
        $this->actingAs($staff)
            ->post(route('hub.chat.store'), [
                'department_id' => $staff->department_id,
                'message' => 'Desain halaman billing sudah siap review!',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('division_messages', [
            'department_id' => $staff->department_id,
            'user_id' => $staff->id,
            'message' => 'Desain halaman billing sudah siap review!',
        ]);

        // 3. Mandor submits periodic division report & HR reviews it
        $this->actingAs($mandor)
            ->post(route('hub.reports.store'), [
                'period_label' => 'Minggu 3 Desember 2026',
                'title' => 'Evaluasi Batch Produksi Minggu 3',
                'summary' => 'Produksi Line A mencapai 105% target.',
                'blockers' => 'Tidak ada kendala.',
                'hiring_need' => 'Tidak ada',
            ])
            ->assertRedirect();

        $report = DivisionReport::where('period_label', 'Minggu 3 Desember 2026')->firstOrFail();
        $this->assertSame('Terkirim', $report->status);

        $this->actingAs($hr)
            ->patch(route('hub.reports.review', $report), [
                'status' => 'Diterima',
                'reviewer_note' => 'Kinerja sangat baik, pertahankan.',
            ])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame('Diterima', $report->status);

        // Hub page loads cleanly for staff
        $this->actingAs($staff)
            ->get(route('hub.index'))
            ->assertOk()
            ->assertSee('Libur Bersama Akhir Tahun');
    }

    public function test_saas_billing_flow_and_rbac_guard(): void
    {
        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $superadmin = User::where('email', 'superadmin@aerohr.id')->firstOrFail();

        // HR does NOT have billing.manage permission -> 403
        $this->actingAs($hr)
            ->get(route('app.billing.index'))
            ->assertForbidden();

        // Finance CAN access /app/billing & print invoice
        $unpaid = SaasInvoice::where('status', 'Belum Bayar')->firstOrFail();

        $this->actingAs($finance)
            ->get(route('app.billing.index'))
            ->assertOk()
            ->assertSee($unpaid->invoice_number);

        $this->actingAs($finance)
            ->get(route('app.billing.print', $unpaid))
            ->assertOk()
            ->assertSee($unpaid->invoice_number);

        // Finance confirms payment -> Menunggu Verifikasi
        $this->actingAs($finance)
            ->post(route('app.billing.confirm', $unpaid), [
                'payment_note' => 'Transfer BCA Ref #998811',
            ])
            ->assertRedirect();

        $unpaid->refresh();
        $this->assertSame('Menunggu Verifikasi', $unpaid->status);
        $this->assertSame('Transfer BCA Ref #998811', $unpaid->payment_note);

        // Superadmin verifies payment -> Lunas
        $this->actingAs($superadmin)
            ->post(route('superadmin.invoices.verify', $unpaid))
            ->assertRedirect();

        $unpaid->refresh();
        $this->assertSame('Lunas', $unpaid->status);
        $this->assertNotNull($unpaid->paid_at);

        // Superadmin can also issue a new invoice
        $this->actingAs($superadmin)
            ->post(route('superadmin.invoices.store'), [
                'tenant_id' => $unpaid->tenant_id,
                'plan_slug' => 'growth',
                'billing_period' => 'Januari 2027',
                'amount' => 1800000,
                'due_date' => now()->addDays(14)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('saas_invoices', [
            'tenant_id' => $unpaid->tenant_id,
            'billing_period' => 'Januari 2027',
            'status' => 'Belum Bayar',
        ]);
    }
}
