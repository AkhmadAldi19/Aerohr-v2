<?php

namespace Tests\Feature;

use App\Models\CompanyAsset;
use App\Models\PerformanceReview;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PriorityThreeV2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_profile_update_password_change_and_quick_search(): void
    {
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. View profile & see assigned asset
        $this->actingAs($staff)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('MacBook Pro 14');

        // 2. Update profile name & bank info
        $this->actingAs($staff)
            ->patch(route('profile.update'), [
                'name' => 'Nadia Kusuma Putri',
                'bank_name' => 'BCA',
                'bank_account' => '5270199999',
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertSame('Nadia Kusuma Putri', $staff->name);
        $this->assertSame('5270199999', $staff->bank_account);

        // 3. Change password safely
        $this->actingAs($staff)
            ->patch(route('profile.password'), [
                'current_password' => 'password',
                'password' => 'newsecret123',
                'password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertTrue(Hash::check('newsecret123', $staff->password));

        // 4. Quick Search Ctrl+K JSON endpoint
        $this->actingAs($staff)
            ->getJson(route('search.quick', ['q' => 'Slip']))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Slip Gaji PDF']);
    }

    public function test_performance_kpi_review_and_division_scoping(): void
    {
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();

        // Manager IT cannot review Factory Operator (different division) -> 403
        $this->actingAs($mgrIt)
            ->post(route('app.performance.store'), [
                'user_id' => $operator->id,
                'period_label' => 'Q1 2027',
                'score' => 88,
            ])
            ->assertForbidden();

        // Manager IT CAN review IT Staff
        $this->actingAs($mgrIt)
            ->post(route('app.performance.store'), [
                'user_id' => $staff->id,
                'period_label' => 'Q1 2027',
                'score' => 96,
                'goals_achieved' => 'Luncurkan fitur Command Palette & KPI.',
                'feedback' => 'Sangat solid!',
            ])
            ->assertRedirect();

        $review = PerformanceReview::where('user_id', $staff->id)->where('period_label', 'Q1 2027')->firstOrFail();
        $this->assertSame(96, $review->score);
        $this->assertSame('Sangat Baik', $review->rating);

        // Staff sees the finalized review in ESS
        $this->actingAs($staff)
            ->get(route('ess.performance.index'))
            ->assertOk()
            ->assertSee('Q1 2027')
            ->assertSee('Luncurkan fitur Command Palette');
    }

    public function test_company_asset_tracking_and_return_flow(): void
    {
        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. HR registers and assigns a new asset
        $this->actingAs($hr)
            ->post(route('app.assets.store'), [
                'asset_code' => 'AST-009',
                'name' => 'iPhone 15 Kerja',
                'category' => 'HP Kerja',
                'serial_number' => 'SN-IPH-009',
                'assigned_to' => $staff->id,
                'condition' => 'Baik',
                'notes' => 'Untuk uji aplikasi mobile ESS',
            ])
            ->assertRedirect();

        $asset = CompanyAsset::where('asset_code', 'AST-009')->firstOrFail();
        $this->assertSame('Dipinjam', $asset->status);
        $this->assertSame($staff->id, $asset->assigned_to);

        // 2. HR marks asset as returned
        $this->actingAs($hr)
            ->patch(route('app.assets.update', $asset), [
                'assigned_to' => null,
                'status' => 'Dikembalikan',
                'condition' => 'Baik',
                'notes' => 'Sudah kembali lengkap ke HR',
            ])
            ->assertRedirect();

        $asset->refresh();
        $this->assertSame('Dikembalikan', $asset->status);
        $this->assertNull($asset->assigned_to);
    }
}
