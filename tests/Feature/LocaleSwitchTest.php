<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_default_navigation_is_indonesian_and_can_switch_to_english_and_back(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        // Default: Bahasa Indonesia
        $this->actingAs($owner)
            ->get(route('app.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Eksekutif')
            ->assertSee('Manajemen Karyawan')
            ->assertSee('Pusat Persetujuan')
            ->assertSee('Pusat Laporan');

        // Switch to English
        $this->actingAs($owner)
            ->get(route('locale.switch', 'en'))
            ->assertRedirect();

        $this->actingAs($owner)
            ->get(route('app.dashboard'))
            ->assertOk()
            ->assertSee('Executive Dashboard')
            ->assertSee('People Management')
            ->assertSee('Approval Center')
            ->assertSee('Reporting Center');

        // Switch back to Indonesian
        $this->actingAs($owner)
            ->get(route('locale.switch', 'id'))
            ->assertRedirect();

        $this->actingAs($owner)
            ->get(route('app.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Eksekutif');
    }
}
