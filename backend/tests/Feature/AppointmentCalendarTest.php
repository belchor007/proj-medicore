<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppointmentCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function appointment(User $doctor, string $date, string $status = 'scheduled'): Appointment
    {
        $patient = Patient::create(['name' => 'Pessoa fictícia', 'cpf' => fake()->unique()->numerify('###########')]);
        return Appointment::create(['doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'starts_at' => $date.' 09:00:00', 'ends_at' => $date.' 10:00:00', 'status' => $status]);
    }

    public function test_calendar_counts_only_non_cancelled_appointments_in_the_requested_month(): void
    {
        $doctor = $this->role('medico');
        $this->appointment($doctor, '2028-02-01');
        $this->appointment($doctor, '2028-02-01', 'confirmed');
        $this->appointment($doctor, '2028-02-29');
        $this->appointment($doctor, '2028-02-15', 'cancelled');
        $this->appointment($doctor, '2028-03-01');
        $this->actingAs($this->role('recepcao'), 'sanctum')->getJson('/api/appointments/calendar?month=2028-02')->assertOk()
            ->assertJsonCount(2)->assertJsonPath('0.date', '2028-02-01')->assertJsonPath('0.total', 2)->assertJsonPath('1.date', '2028-02-29');
        $this->getJson('/api/appointments/calendar?month=2028-13')->assertUnprocessable();
    }

    public function test_calendar_limits_doctor_to_own_counts_and_requires_authorization(): void
    {
        $doctor = $this->role('medico');
        $other = $this->role('medico');
        $this->appointment($doctor, '2028-05-10');
        $this->appointment($other, '2028-05-10');
        $this->appointment($other, '2028-05-11');
        $this->getJson('/api/appointments/calendar?month=2028-05')->assertUnauthorized();
        $this->actingAs($doctor, 'sanctum')->getJson('/api/appointments/calendar?month=2028-05')->assertOk()->assertJsonCount(1)->assertJsonPath('0.total', 1);
        $this->actingAs($this->role('financeiro'), 'sanctum')->getJson('/api/appointments/calendar?month=2028-05')->assertForbidden();
    }

    public function test_cancellation_is_audited_idempotent_and_restricted(): void
    {
        $doctor = $this->role('medico');
        $appointment = $this->appointment($doctor, '2028-05-10');
        $this->actingAs($doctor, 'sanctum')->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertForbidden();
        $user = $this->role('recepcao');
        $id = $this->actingAs($user, 'sanctum')->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertAccepted()->json('approval_id');
        $manager = $this->role('recepcao');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->actingAs($user, 'sanctum')->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $appointment->id, 'user_id' => $manager->id, 'action' => 'cancelled']);
        $this->assertSame(1, DB::table('appointment_audit_logs')->where('appointment_id', $appointment->id)->count());
    }

    public function test_cannot_cancel_completed_appointments_or_appointments_with_clinical_notes(): void
    {
        $doctor = $this->role('medico');
        $completed = $this->appointment($doctor, '2028-05-10', 'completed');
        $withNotes = $this->appointment($doctor, '2028-05-11', 'arrived');
        ClinicalNote::create(['appointment_id' => $withNotes->id, 'doctor_id' => $doctor->id, 'content' => 'Conteúdo fictício']);
        $this->actingAs($this->role('admin'), 'sanctum');
        $this->patchJson('/api/appointments/'.$completed->id.'/cancel')->assertStatus(409);
        $this->patchJson('/api/appointments/'.$withNotes->id.'/cancel')->assertStatus(409);
        $this->assertSame('arrived', $withNotes->fresh()->status);
    }

    public function test_stale_rescheduling_does_not_overwrite_check_in(): void
    {
        $appointment = $this->appointment($this->role('medico'), '2028-05-10');
        $this->actingAs($this->role('recepcao'), 'sanctum');
        $original = ['patient_id' => $appointment->patient_id, 'doctor_id' => $appointment->doctor_id, 'starts_at' => '2028-05-10T09:00', 'ends_at' => '2028-05-10T10:00', 'status' => 'scheduled'];
        $appointment->update(['status' => 'arrived']);
        $this->putJson('/api/appointments/'.$appointment->id, [...$original, 'starts_at' => '2028-05-10T11:00', 'ends_at' => '2028-05-10T12:00', 'expected' => $original])->assertStatus(409);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'arrived', 'starts_at' => '2028-05-10 09:00:00']);
    }
}
