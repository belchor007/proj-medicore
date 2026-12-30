<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function appointment(string $status = 'scheduled', string $date = '2027-01-12 09:00:00'): Appointment
    {
        $patient = Patient::create(['name' => 'Paciente fictício', 'cpf' => (string) (52998224725 + Patient::count()), 'phone' => '(61) 99999-0000']);
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $this->role('medico')->id, 'starts_at' => $date, 'ends_at' => $date, 'status' => $status, 'procedure_name' => 'Exame fictício']);
    }

    public function test_reception_records_and_confirms_payment_finance_sees_totals(): void
    {
        $reception = $this->role('recepcao');
        $finance = $this->role('financeiro');
        $paid = $this->appointment();
        $pending = $this->appointment('completed');
        $this->appointment();
        $this->appointment('scheduled', '2027-02-01 09:00:00');
        $this->actingAs($reception, 'sanctum');
        $this->getJson('/api/reception/appointments?date=2027-01-12')->assertOk()->assertJsonCount(3)->assertJsonPath('0.patient.phone', '(61) 99999-0000')->assertJsonPath('0.procedure_name', 'Exame fictício')->assertHeader('Cache-Control', 'no-store, private');
        $this->putJson('/api/reception/appointments/'.$paid->id.'/charge', ['amount_cents' => 15025, 'expected_version' => null])->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('version', 1);
        $this->putJson('/api/reception/appointments/'.$pending->id.'/charge', ['amount_cents' => 3250, 'expected_version' => null])->assertOk();
        $this->postJson('/api/reception/appointments/'.$paid->id.'/charge/confirm', ['expected_version' => 1, 'payment_method' => 'pix'])->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('version', 2)->assertJsonPath('payment_method', 'pix');
        $this->assertDatabaseHas('appointment_charges', ['appointment_id' => $paid->id, 'paid_by' => $reception->id, 'amount_cents' => 15025, 'status' => 'paid', 'payment_method' => 'pix']);
        $this->assertDatabaseHas('appointment_charge_audit_logs', ['user_id' => $reception->id, 'action' => 'paid', 'amount_cents' => 15025, 'payment_method' => 'pix']);
        $this->getJson('/api/reception/appointments?date=2027-01-12')->assertOk()->assertJsonPath('0.charge.payment_method', 'pix');
        $this->actingAs($finance, 'sanctum')->getJson('/api/finance/dashboard?month=2027-01')->assertOk()->assertJsonPath('summary.paid_cents', 15025)->assertJsonPath('summary.pending_cents', 3250)->assertJsonPath('summary.unpriced_count', 1)->assertJsonCount(3, 'appointments.data')->assertJsonFragment(['payment_method' => 'pix'])->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/finance/dashboard?month=2027-02')->assertOk()->assertJsonPath('summary.paid_cents', 0)->assertJsonPath('summary.unpriced_count', 1);
    }

    public function test_separation_of_roles_and_stale_write_protection(): void
    {
        $appointment = $this->appointment();
        $path = '/api/reception/appointments/'.$appointment->id.'/charge';
        $this->getJson('/api/finance/dashboard?month=2027-01')->assertUnauthorized();
        foreach (['financeiro', 'admin', 'medico'] as $role) {
            $this->actingAs($this->role($role), 'sanctum');
            $this->getJson('/api/reception/appointments?date=2027-01-12')->assertForbidden();
            $this->putJson($path, ['amount_cents' => 12000, 'expected_version' => null])->assertForbidden();
            $this->postJson($path.'/confirm', ['expected_version' => 1, 'payment_method' => 'cash'])->assertForbidden();
        }
        $reception = $this->role('recepcao');
        $this->actingAs($reception, 'sanctum');
        $this->getJson('/api/finance/dashboard?month=2027-01')->assertForbidden();
        $this->putJson($path, ['amount_cents' => 0, 'expected_version' => null])->assertUnprocessable();
        $this->putJson($path, ['amount_cents' => 10000, 'expected_version' => null])->assertOk();
        $approval = $this->putJson($path, ['amount_cents' => 12000, 'expected_version' => 1])->assertAccepted()->json('approval_id');
        $manager = $this->role('recepcao');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$approval.'/approve')->assertOk();
        $this->actingAs($reception, 'sanctum');
        $this->postJson($path.'/confirm', ['expected_version' => 1, 'payment_method' => 'cash'])->assertStatus(409);
        $this->postJson($path.'/confirm', ['expected_version' => 2])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->postJson($path.'/confirm', ['expected_version' => 2, 'payment_method' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertDatabaseHas('appointment_charges', ['appointment_id' => $appointment->id, 'status' => 'pending', 'version' => 2, 'payment_method' => null]);
        $this->postJson($path.'/confirm', ['expected_version' => 2, 'payment_method' => 'cash'])->assertOk();
        $this->postJson($path.'/confirm', ['expected_version' => 2, 'payment_method' => 'cash'])->assertStatus(409);
        $this->putJson($path, ['amount_cents' => 20000, 'expected_version' => 3])->assertStatus(409);
        $this->assertDatabaseCount('appointment_charge_audit_logs', 3);
    }

    public function test_cancelled_pending_is_excluded_but_confirmed_payment_remains_visible(): void
    {
        $pending = $this->appointment();
        $paid = $this->appointment();
        $reception = $this->role('recepcao');
        $this->actingAs($reception, 'sanctum');
        foreach ([$pending, $paid] as $appointment) $this->putJson('/api/reception/appointments/'.$appointment->id.'/charge', ['amount_cents' => 10000, 'expected_version' => null])->assertOk();
        $this->postJson('/api/reception/appointments/'.$paid->id.'/charge/confirm', ['expected_version' => 1, 'payment_method' => 'credit_card'])->assertOk();
        $first = $this->patchJson('/api/appointments/'.$pending->id.'/cancel')->assertAccepted()->json('approval_id');
        $second = $this->patchJson('/api/appointments/'.$paid->id.'/cancel')->assertAccepted()->json('approval_id');
        $manager = $this->role('recepcao');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$first.'/approve')->assertOk();
        $this->postJson('/api/approvals/'.$second.'/approve')->assertOk();
        $this->actingAs($reception, 'sanctum');
        $this->postJson('/api/reception/appointments/'.$pending->id.'/charge/confirm', ['expected_version' => 1, 'payment_method' => 'pix'])->assertStatus(409);
        $this->actingAs($this->role('financeiro'), 'sanctum')->getJson('/api/finance/dashboard?month=2027-01')->assertOk()->assertJsonPath('summary.paid_cents', 10000)->assertJsonPath('summary.pending_cents', 0)->assertJsonCount(1, 'appointments.data')->assertJsonPath('appointments.data.0.appointment_status', 'cancelled');
    }

    public function test_appointment_with_charge_cannot_be_moved_to_another_patient(): void
    {
        $appointment = $this->appointment();
        $other = $this->appointment();
        $this->actingAs($this->role('recepcao'), 'sanctum');
        $this->putJson('/api/reception/appointments/'.$appointment->id.'/charge', ['amount_cents' => 10000, 'expected_version' => null])->assertOk();
        $this->putJson('/api/appointments/'.$appointment->id, ['patient_id' => $other->patient_id, 'doctor_id' => $appointment->doctor_id, 'starts_at' => '2027-01-12T09:00', 'ends_at' => '2027-01-12T10:00', 'status' => 'scheduled'])->assertStatus(409);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'patient_id' => $appointment->patient_id]);
    }

    public function test_totals_include_all_pages_not_just_visible_items(): void
    {
        for ($i = 0; $i < 23; $i++) $this->appointment();
        $this->actingAs($this->role('financeiro'), 'sanctum')->getJson('/api/finance/dashboard?month=2027-01&page=2')
            ->assertOk()->assertJsonCount(3, 'appointments.data')->assertJsonPath('summary.unpriced_count', 23);
    }

    public function test_legacy_payments_remain_visible_without_inventing_a_payment_method(): void
    {
        $appointment = $this->appointment();
        $reception = $this->role('recepcao');
        $this->actingAs($reception, 'sanctum');
        $this->putJson('/api/reception/appointments/'.$appointment->id.'/charge', ['amount_cents' => 12300, 'expected_version' => null])->assertOk();
        \Illuminate\Support\Facades\DB::table('appointment_charges')->where('appointment_id', $appointment->id)->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $reception->id]);
        $this->getJson('/api/reception/appointments?date=2027-01-12')->assertOk()->assertJsonPath('0.charge.payment_method', null);
        $this->actingAs($this->role('financeiro'), 'sanctum')->getJson('/api/finance/dashboard?month=2027-01')->assertOk()->assertJsonPath('summary.paid_cents', 12300)->assertJsonPath('appointments.data.0.payment_method', null);
    }
}
