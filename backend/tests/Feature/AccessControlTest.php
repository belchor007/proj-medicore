<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    public function test_login_and_token_logout(): void
    {
        $user = $this->userWithRole('medico');
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password']);
        $response->assertOk()->assertJsonPath('user.role', 'medico');
        $token = $response->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_patient_access_follows_role_and_action(): void
    {
        $patient = Patient::create(['name' => 'Paciente de teste', 'cpf' => '12345678901']);
        $this->getJson('/api/patients')->assertUnauthorized();

        foreach (['admin', 'medico', 'recepcao'] as $role) {
            $this->actingAs($this->userWithRole($role), 'sanctum')->getJson('/api/patients')->assertOk();
        }
        $this->actingAs($this->userWithRole('financeiro'), 'sanctum')->getJson('/api/patients')->assertForbidden();
        $this->actingAs($this->userWithRole('medico'), 'sanctum')->postJson('/api/patients', [])->assertForbidden();
        $this->actingAs($this->userWithRole('recepcao'), 'sanctum')->deleteJson('/api/patients/'.$patient->id)->assertForbidden();
        $this->actingAs($this->userWithRole('admin'), 'sanctum')->deleteJson('/api/patients/'.$patient->id)->assertAccepted();
    }
}
