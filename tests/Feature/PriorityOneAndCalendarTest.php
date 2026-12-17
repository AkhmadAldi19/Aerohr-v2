<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AttendanceLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PriorityOneAndCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_integrated_calendar_geofence_uploads_notifications_and_audit_log(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        $emails = [
            'superadmin@aerohr.id',
            'owner@nusantara.id',
            'hr@nusantara.id',
            'finance@nusantara.id',
            'manager@nusantara.id',
            'operator@nusantara.id',
            'pelamar@email.com',
        ];

        // 1. ALL 7 roles can open the Integrated Calendar
        foreach ($emails as $email) {
            $u = User::where('email', $email)->firstOrFail();
            $this->actingAs($u)->get(route('calendar.index'))->assertOk()->assertSee('Kalender Terintegrasi');
        }

        $owner = User::where('email', 'owner@nusantara.id')->firstOrFail();
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 2. Owner adds official Calendar Event & Geofence location (logged in AuditLog)
        $this->actingAs($owner)->post(route('calendar.events.store'), [
            'title' => 'Audit ISO Tahunan',
            'category' => 'Agenda',
            'event_date' => now()->addDays(3)->toDateString(),
        ])->assertRedirect();

        $this->actingAs($owner)->get(route('app.settings.index'))->assertOk()->assertSee('Kantor Pusat Jakarta');
        $this->actingAs($owner)->post(route('app.settings.locations.store'), [
            'name' => 'Gudang Surabaya',
            'latitude' => -7.2575,
            'longitude' => 112.7521,
            'radius_meters' => 150,
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['action' => 'geofence.created', 'target_label' => 'Gudang Surabaya']);

        // 3. GPS Geofence check on Clock-In (clear seeded today log for staff first)
        AttendanceLog::where('user_id', $staff->id)->delete();

        // Outside geofence -> rejected
        $this->actingAs($staff)->post(route('ess.clock'), [
            'mood' => 'semangat',
            'lat' => -6.9000,
            'lng' => 107.6000,
        ])->assertSessionHasErrors('gps');

        // Inside Kantor Pusat Jakarta (-6.2241, 106.8096) with Selfie -> succeeds!
        $selfie = UploadedFile::fake()->image('selfie.jpg', 300, 300);
        $this->actingAs($staff)->post(route('ess.clock'), [
            'mood' => 'fokus',
            'lat' => -6.2241,
            'lng' => 106.8096,
            'selfie' => $selfie,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $log = AttendanceLog::where('user_id', $staff->id)->firstOrFail();
        $this->assertNotNull($log->selfie_path);
        $this->assertSame(0, $log->distance_meters);

        // 4. Leave with Surat Dokter + Notification delivered to Manager IT
        $doc = UploadedFile::fake()->create('surat-dokter.pdf', 80, 'application/pdf');
        $this->actingAs($staff)->post(route('ess.requests.leave'), [
            'type' => 'Sakit',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'reason' => 'Demam tinggi',
            'attachment' => $doc,
        ])->assertRedirect();

        $this->assertDatabaseHas('app_notifications', ['user_id' => $mgrIt->id, 'category' => 'approval']);

        // 5. Mark all notifications read
        $this->actingAs($mgrIt)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, AppNotification::where('user_id', $mgrIt->id)->whereNull('read_at')->count());
    }
}
