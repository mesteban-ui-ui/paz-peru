<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Listado de usuarios del sistema (solo admin).
     */
    public function index(): Response
    {
        $usuarios = User::orderBy('name')->get([
            'id',
            'name',
            'email',
            'role',
            'email_verified_at',
            'created_at',
        ]);

        return Inertia::render('Admin/Usuarios', [
            'usuarios' => $usuarios,
            'roles' => UserRole::options(),
        ]);
    }

    /**
     * Crea una cuenta de usuario. El rol es explicito: nunca se hereda del request.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);

        $rol = UserRole::from($datos['role']);

        $usuario = new User;
        $usuario->name = $datos['name'];
        $usuario->email = $datos['email'];
        $usuario->password = Hash::make($datos['password']);
        $usuario->role = $rol;
        $usuario->email_verified_at = now();
        $usuario->save();

        $this->log('create', $usuario, ['new' => ['name' => $usuario->name, 'email' => $usuario->email, 'role' => $rol->value]]);

        return response()->json([
            'ok' => true,
            'message' => 'Usuario creado correctamente.',
            'usuario' => $this->serialize($usuario),
        ], 201);
    }

    /**
     * Cambia el rol de un usuario. No se permite quedarse sin administradores.
     */
    public function updateRole(Request $request, User $user): JsonResponse
    {
        $datos = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);

        $rolActual = $user->role;
        $rolNuevo = UserRole::from($datos['role']);

        if ($rolActual === $rolNuevo) {
            return response()->json([
                'ok' => true,
                'message' => 'El rol ya era '.$rolNuevo->value.'.',
                'usuario' => $this->serialize($user),
            ]);
        }

        if ($rolActual === UserRole::Admin && $rolNuevo !== UserRole::Admin) {
            $this->ensureNotLastAdmin();
        }

        $user->role = $rolNuevo;
        $user->save();

        $this->log('update', $user, [
            'old' => ['role' => $rolActual->value],
            'new' => ['role' => $rolNuevo->value],
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Rol actualizado correctamente.',
            'usuario' => $this->serialize($user),
        ]);
    }

    /**
     * Elimina una cuenta de usuario. No se permite quedarse sin administradores.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->is($user)) {
            return response()->json([
                'ok' => false,
                'message' => 'No puedes eliminar tu propia cuenta.',
            ], 422);
        }

        if ($user->role === UserRole::Admin) {
            $this->ensureNotLastAdmin();
        }

        $datos = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value];

        $this->log('delete', $user, ['deleted' => $datos]);

        $user->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Usuario eliminado correctamente.',
        ]);
    }

    /**
     * Impide que el sistema se quede sin ningun administrador activo.
     */
    protected function ensureNotLastAdmin(): void
    {
        $admins = User::where('role', UserRole::Admin->value)->count();

        if ($admins <= 1) {
            abort(422, 'No se puede modificar al único administrador del sistema.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function serialize(User $usuario): array
    {
        return [
            'id' => $usuario->id,
            'name' => $usuario->name,
            'email' => $usuario->email,
            'role' => $usuario->role->value,
            'created_at' => $usuario->created_at,
        ];
    }

    protected function log(string $accion, User $usuario, array $changes): void
    {
        try {
            ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => $accion,
                'model' => 'users',
                'model_id' => $usuario->id,
                'changes' => $changes,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
