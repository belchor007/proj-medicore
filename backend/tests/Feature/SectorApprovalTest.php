<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SectorApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, bool $manager = false): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_sector_manager' => $manager])->save();
        return $user->fresh();
    }

    private function appointment(): Appointment
    {
        $patient = Patient::create(['name' => 'Paciente fictício', 'cpf' => '52998224725', 'phone' => '000']);
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $this->user('medico')->id, 'starts_at' => '2027-01-12 09:00:00', 'ends_at' => '2027-01-12 10:00:00', 'status' => 'scheduled']);
    }

    public function test_patient_identity_changes_wait_for_another_manager_of_the_same_sector(): void
    {
        $appointment = $this->appointment();
        $reception = $this->user('recepcao');
        $manager = $this->user('recepcao', true);
        $otherManager = $this->user('financeiro', true);
        $this->actingAs($reception, 'sanctum');
        $id = $this->patchJson('/api/patients/'.$appointment->patient_id, ['name' => 'Novo nome fictício', 'phone' => '111'])->assertAccepted()->json('approval_id');
        $this->assertDatabaseHas('patients', ['id' => $appointment->patient_id, 'name' => 'Paciente fictício', 'phone' => '000']);
        $this->assertStringNotContainsString('Novo nome fictício', DB::table('approval_requests')->where('id', $id)->value('details'));
        $this->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->actingAs($otherManager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->getJson('/api/approvals')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($manager, 'sanctum')->getJson('/api/approvals')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.details.after.name', 'Novo nome fictício');
        $this->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->postJson('/api/approvals/'.$id.'/approve')->assertStatus(409);
        $this->assertDatabaseHas('patients', ['id' => $appointment->patient_id, 'name' => 'Novo nome fictício', 'phone' => '111']);
        $this->assertDatabaseHas('approval_requests', ['id' => $id, 'status' => 'approved', 'requester_id' => $reception->id, 'decided_by' => $manager->id]);
    }

    public function test_payment_method_approval_follows_requesters_sector_and_keeps_audit_history(): void
    {
        $appointment = $this->appointment();
        $reception = $this->user('recepcao');
        $receptionManager = $this->user('recepcao', true);
        $finance = $this->user('financeiro');
        $financeManager = $this->user('financeiro', true);
        $this->actingAs($reception, 'sanctum')->putJson('/api/reception/appointments/'.$appointment->id.'/charge', ['amount_cents' => 10000, 'expected_version' => null])->assertOk();
        $this->postJson('/api/reception/appointments/'.$appointment->id.'/charge/confirm', ['expected_version' => 1, 'payment_method' => 'pix'])->assertOk();
        $path = '/api/appointments/'.$appointment->id.'/payment-method-request';
        $id = $this->actingAs($finance, 'sanctum')->postJson($path, ['payment_method' => 'cash', 'expected_version' => 2])->assertAccepted()->json('approval_id');
        $this->assertDatabaseHas('appointment_charges', ['appointment_id' => $appointment->id, 'payment_method' => 'pix', 'version' => 2]);
        $this->actingAs($receptionManager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->actingAs($financeManager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertDatabaseHas('appointment_charges', ['appointment_id' => $appointment->id, 'payment_method' => 'cash', 'version' => 3]);
        $this->assertDatabaseHas('appointment_charge_audit_logs', ['user_id' => $financeManager->id, 'action' => 'approved_method', 'previous_payment_method' => 'pix', 'payment_method' => 'cash']);
        $next = $this->actingAs($reception, 'sanctum')->postJson($path, ['payment_method' => 'debit_card', 'expected_version' => 3])->assertAccepted()->json('approval_id');
        $this->actingAs($financeManager, 'sanctum')->postJson('/api/approvals/'.$next.'/approve')->assertForbidden();
        $this->actingAs($receptionManager, 'sanctum')->postJson('/api/approvals/'.$next.'/approve')->assertOk();
    }

    public function test_manager_cannot_approve_own_request_or_approve_after_revocation(): void
    {
        $appointment = $this->appointment();
        $manager = $this->user('recepcao', true);
        $other = $this->user('recepcao', true);
        $id = $this->actingAs($manager, 'sanctum')->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertAccepted()->json('approval_id');
        $this->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $other->forceFill(['is_sector_manager' => false])->save();
        $this->actingAs($other->fresh(), 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'scheduled']);
    }

    public function test_stale_requests_and_rejections_do_not_change_records(): void
    {
        $appointment = $this->appointment();
        $requester = $this->user('recepcao');
        $manager = $this->user('recepcao', true);
        $this->actingAs($requester, 'sanctum');
        $id = $this->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertAccepted()->json('approval_id');
        $appointment->update(['status' => 'arrived']);
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertStatus(409);
        $this->postJson('/api/approvals/'.$id.'/reject')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'arrived']);
        $this->assertDatabaseHas('approval_requests', ['id' => $id, 'status' => 'rejected']);
    }

    public function test_general_admin_assigns_managers_but_cannot_assign_themself(): void
    {
        $admin = $this->user('admin');
        $reception = $this->user('recepcao');
        $this->actingAs($admin, 'sanctum');
        $data = ['name' => $reception->name, 'email' => $reception->email, 'role' => 'recepcao', 'is_active' => true, 'is_sector_manager' => true];
        $this->putJson('/api/users/'.$reception->id, $data)->assertOk()->assertJsonPath('is_sector_manager', true);
        $this->putJson('/api/users/'.$admin->id, ['name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'is_active' => true, 'is_sector_manager' => true])->assertUnprocessable();
        $id = $this->putJson('/api/users/'.$reception->id, [...$data, 'role' => 'financeiro'])->assertAccepted()->json('approval_id');
        $manager = $this->user('admin', true);
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $reception->id, 'role' => 'financeiro', 'is_sector_manager' => false]);
    }

    public function test_user_access_approval_never_exposes_password_or_password_hash(): void
    {
        $admin = $this->user('admin');
        $manager = $this->user('admin', true);
        $target = $this->user('recepcao');
        $data = ['name' => $target->name, 'email' => $target->email, 'role' => 'recepcao', 'is_active' => true, 'password' => 'senha-ficticia-123'];
        $id = $this->actingAs($admin, 'sanctum')->putJson('/api/users/'.$target->id, $data)->assertAccepted()->json('approval_id');
        $this->assertStringNotContainsString('senha-ficticia-123', DB::table('approval_requests')->where('id', $id)->value('details'));
        $this->actingAs($manager, 'sanctum')->getJson('/api/approvals')->assertOk()->assertJsonMissingPath('data.0.details.before.password')->assertJsonMissingPath('data.0.details.after.password')->assertJsonPath('data.0.details.password_change', true);
        $this->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('senha-ficticia-123', $target->fresh()->password));
    }

    public function test_manager_cannot_approve_a_change_to_own_account_and_revoked_requester_is_blocked(): void
    {
        $requester = $this->user('admin');
        $manager = $this->user('admin', true);
        $otherManager = $this->user('admin', true);
        $data = ['name' => $manager->name, 'email' => $manager->email, 'role' => 'admin', 'is_active' => false];
        $id = $this->actingAs($requester, 'sanctum')->putJson('/api/users/'.$manager->id, $data)->assertAccepted()->json('approval_id');
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $requester->forceFill(['is_active' => false])->save();
        $this->actingAs($otherManager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertStatus(409);
        $this->postJson('/api/approvals/'.$id.'/reject')->assertOk();
        $this->assertTrue($manager->fresh()->is_active);
    }

    public function test_identity_request_does_not_overwrite_newer_updates(): void
    {
        $appointment = $this->appointment();
        $reception = $this->user('recepcao');
        $manager = $this->user('recepcao', true);
        $id = $this->actingAs($reception, 'sanctum')->patchJson('/api/patients/'.$appointment->patient_id, ['name' => 'Nome fictício novo', 'phone' => '111'])->assertAccepted()->json('approval_id');
        Patient::whereKey($appointment->patient_id)->update(['phone' => '222']);
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertStatus(409);
        $this->assertDatabaseHas('patients', ['id' => $appointment->patient_id, 'name' => 'Paciente fictício', 'phone' => '222']);
    }

    public function test_switching_appointment_doctor_requires_same_sector_approval(): void
    {
        $appointment = $this->appointment();
        $newDoctor = $this->user('medico');
        $requester = $this->user('recepcao');
        $manager = $this->user('recepcao', true);
        $data = ['patient_id' => $appointment->patient_id, 'doctor_id' => $newDoctor->id, 'starts_at' => '2027-01-12T09:00', 'ends_at' => '2027-01-12T10:00', 'status' => 'scheduled'];
        $id = $this->actingAs($requester, 'sanctum')->putJson('/api/appointments/'.$appointment->id, $data)->assertAccepted()->json('approval_id');
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'doctor_id' => $appointment->doctor_id]);
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'doctor_id' => $newDoctor->id]);
    }

    public function test_appointment_status_cannot_bypass_check_in_or_medical_completion(): void
    {
        $appointment = $this->appointment();
        $data = ['patient_id' => $appointment->patient_id, 'doctor_id' => $appointment->doctor_id, 'starts_at' => '2027-01-12T09:00', 'ends_at' => '2027-01-12T10:00', 'status' => 'arrived'];
        $this->actingAs($this->user('recepcao'), 'sanctum');
        $this->postJson('/api/appointments', $data)->assertUnprocessable();
        $this->putJson('/api/appointments/'.$appointment->id, $data)->assertStatus(409);
        $this->putJson('/api/appointments/'.$appointment->id, [...$data, 'status' => 'completed'])->assertStatus(409);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'scheduled']);
    }
}
