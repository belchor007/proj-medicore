<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function appointment(string $status = 'scheduled', string $start = '2027-01-12 09:00:00'): Appointment
    {
        $patient = Patient::create(['name' => 'Paciente de teste', 'cpf' => fake()->unique()->numerify('###########')]);
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $this->userWithRole('medico')->id, 'starts_at' => $start, 'ends_at' => '2027-01-12 10:00:00', 'status' => $status]);
    }

    public function test_check_in_is_idempotent_and_records_actor_without_changing_the_appointment(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-12 12:00:00', 'UTC'));
        $appointment = $this->appointment('confirmed');
        $reception = $this->userWithRole('recepcao');
        $this->actingAs($reception, 'sanctum');
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in')->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('status', 'arrived')->assertJsonPath('queue_ticket.code', 'A-0001');
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('status', 'arrived')->assertJsonPath('queue_ticket.code', 'A-0001');
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'emergency'])->assertStatus(409);
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'doctor_id' => $appointment->doctor_id, 'patient_id' => $appointment->patient_id, 'starts_at' => '2027-01-12 09:00:00', 'status' => 'arrived']);
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $appointment->id, 'user_id' => $reception->id, 'action' => 'checked_in']);
        $this->assertDatabaseCount('appointment_audit_logs', 1);
    }

    public function test_check_in_rejects_finished_cancelled_and_other_day_consultations(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-12 12:00:00', 'UTC'));
        $this->actingAs($this->userWithRole('admin'), 'sanctum');
        foreach ([$this->appointment('cancelled'), $this->appointment('completed'), $this->appointment('scheduled', '2027-01-13 09:00:00')] as $appointment) {
            $this->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertStatus(409);
            $this->assertSame($appointment->status, $appointment->fresh()->status);
        }
        $this->assertDatabaseCount('appointment_audit_logs', 0);
    }

    public function test_only_reception_and_admin_can_check_in_and_brasilia_date_is_used(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-13 01:30:00', 'UTC'));
        $appointment = $this->appointment();
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in')->assertUnauthorized();
        foreach (['medico', 'financeiro'] as $role) {
            $this->actingAs($this->userWithRole($role), 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in')->assertForbidden();
        }
        $this->actingAs($this->userWithRole('admin'), 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
    }
}
