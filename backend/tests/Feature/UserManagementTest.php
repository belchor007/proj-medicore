<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function withRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    public function test_only_admin_can_manage_users_and_data_is_validated(): void
    {
        $data = ['name' => 'Médica', 'email' => 'medica@example.com', 'role' => 'medico', 'password' => 'senha-segura-123'];
        $this->getJson('/api/users')->assertUnauthorized();
        foreach (['medico', 'recepcao', 'financeiro'] as $role) {
            $this->actingAs($this->withRole($role), 'sanctum')->postJson('/api/users', $data)->assertForbidden();
            $this->getJson('/api/users')->assertForbidden();
        }
        $this->actingAs($this->withRole('admin'), 'sanctum');
        $this->postJson('/api/users', [...$data, 'role' => 'invalid', 'password' => '123'])->assertUnprocessable()->assertJsonValidationErrors(['role', 'password']);
        $response = $this->postJson('/api/users', $data)->assertCreated()->assertJsonPath('role', 'medico')->assertJsonMissingPath('password');
        $user = User::findOrFail($response->json('id'));
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->postJson('/api/users', $data)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->getJson('/api/users')->assertOk()->assertJsonMissingPath('0.password');
    }

    public function test_deactivation_and_role_changes_revoke_tokens_and_block_login(): void
    {
        $admin = $this->withRole('admin');
        $user = $this->withRole('medico');
        $token = $user->createToken('test')->plainTextToken;
        $approval = $this->actingAs($admin, 'sanctum')->putJson('/api/users/'.$user->id, [
            'name' => $user->name, 'email' => $user->email, 'role' => 'financeiro', 'is_active' => false,
        ])->assertAccepted()->json('approval_id');
        $manager = $this->withRole('admin');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$approval.'/approve')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertUnauthorized();
        $user->createToken('stale');
        $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/me')->assertForbidden();
    }

    public function test_admin_cannot_demote_or_deactivate_self(): void
    {
        $admin = $this->withRole('admin');
        $data = ['name' => $admin->name, 'email' => $admin->email, 'role' => 'medico', 'is_active' => true];
        $this->actingAs($admin, 'sanctum')->putJson('/api/users/'.$admin->id, $data)->assertUnprocessable();
        $this->putJson('/api/users/'.$admin->id, [...$data, 'role' => 'admin', 'is_active' => false])->assertUnprocessable();
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_admin_can_reactivate_user_and_reset_password(): void
    {
        $admin = $this->withRole('admin');
        $user = $this->withRole('recepcao');
        $user->forceFill(['is_active' => false])->save();
        $user->createToken('test');
        $approval = $this->actingAs($admin, 'sanctum')->putJson('/api/users/'.$user->id, [
            'name' => $user->name, 'email' => $user->email, 'role' => 'recepcao',
            'is_active' => true, 'password' => 'nova-senha-segura',
        ])->assertAccepted()->json('approval_id');
        $manager = $this->withRole('admin');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$approval.'/approve')->assertOk();
        $this->assertTrue(Hash::check('nova-senha-segura', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_first_admin_command_requires_unique_email_and_cannot_run_twice(): void
    {
        $this->artisan('medcore:admin')->expectsQuestion('Nome do administrador', 'Admin')->expectsQuestion('E-mail do administrador', 'admin@example.com')->expectsQuestion('Senha (mínimo de 12 caracteres)', 'senha-segura-123')->expectsQuestion('Confirme a senha', 'senha-segura-123')->assertExitCode(0);
        $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => 'admin', 'is_active' => true]);
        $this->artisan('medcore:admin')->assertExitCode(1);
    }
}
