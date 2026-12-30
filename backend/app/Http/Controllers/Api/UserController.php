<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return User::query()->select('id', 'name', 'email', 'role', 'is_active', 'is_sector_manager')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validateUser($request);
        $user = DB::transaction(function () use ($data, $request) {
            $user = new User;
            $user->forceFill($data);
            $user->is_active = true;
            $user->is_sector_manager = (bool) ($data['is_sector_manager'] ?? false);
            $user->save();
            DB::table('user_security_audit_logs')->insert(['actor_id' => $request->user()->id, 'target_id' => $user->id, 'action' => 'created', 'created_at' => now()]);
            return $user;
        });

        return response()->json($user->only('id', 'name', 'email', 'role', 'is_active', 'is_sector_manager'), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validateUser($request, $user);
        if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'] || (isset($data['is_sector_manager']) && (bool) $data['is_sector_manager'] !== $user->is_sector_manager))) {
            throw ValidationException::withMessages(['role' => 'Você não pode alterar seu próprio perfil ou desativar sua conta.']);
        }

        $result = DB::transaction(function () use ($user, $data, $request) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'] || (isset($data['is_sector_manager']) && (bool) $data['is_sector_manager'] !== $user->is_sector_manager))) {
                throw ValidationException::withMessages(['role' => 'Você não pode alterar seu próprio perfil, responsabilidade ou desativar sua conta.']);
            }
            if ($user->role !== $data['role']) $data['is_sector_manager'] = false;
            $sensitive = $user->role !== $data['role'] || $user->is_active !== (bool) $data['is_active'] || $user->email !== $data['email'] || ! empty($data['password']);
            if ($sensitive && (! $user->is($request->user()) || $user->email !== $data['email'])) {
                $before = $user->only('name', 'email', 'role', 'is_active', 'is_sector_manager', 'password');
                if (! empty($data['password'])) $data['password'] = Hash::make($data['password']);
                else unset($data['password']);
                return ApprovalService::request($request->user(), 'user_security', $user->id, ['before' => $before, 'after' => $data]);
            }
            $revoke = $user->role !== $data['role'] || $user->is_active !== $data['is_active'] || (isset($data['is_sector_manager']) && (bool) $data['is_sector_manager'] !== $user->is_sector_manager) || ! empty($data['password']);
            if (empty($data['password'])) unset($data['password']);
            $user->forceFill($data)->save();
            if ($revoke) $user->tokens()->delete();
            DB::table('user_security_audit_logs')->insert(['actor_id' => $request->user()->id, 'target_id' => $user->id, 'action' => 'updated', 'created_at' => now()]);
            return $user;
        });
        if ($result instanceof ApprovalRequest) return response()->json(['message' => 'Alteração de acesso enviada para aprovação.', 'approval_id' => $result->id], 202);
        return response()->json($result->only('id', 'name', 'email', 'role', 'is_active', 'is_sector_manager'));
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::in(['admin', 'medico', 'recepcao', 'financeiro'])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'max:255'],
            'is_sector_manager' => ['sometimes', 'boolean'],
            ...($user ? ['is_active' => ['required', 'boolean']] : []),
        ]);
    }
}
