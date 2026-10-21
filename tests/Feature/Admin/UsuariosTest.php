<?php

use App\Enums\UserRole;
use App\Models\Inventario;
use App\Models\Salida;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

function admin(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

function miembro(): User
{
    return User::factory()->create(['role' => UserRole::Miembro]);
}

function equipo(): User
{
    return User::factory()->create(['role' => UserRole::Equipo]);
}

test('un miembro no puede ver la pantalla de usuarios', function () {
    $this->actingAs(miembro())->get('/usuarios')->assertForbidden();
});

test('un usuario del equipo no puede ver la pantalla de usuarios', function () {
    $this->actingAs(equipo())->get('/usuarios')->assertForbidden();
});

test('un usuario sin sesión es redirigido al login', function () {
    $this->get('/usuarios')->assertRedirect(route('login'));
});

test('el admin ve el listado de usuarios con los roles disponibles', function () {
    $response = $this->actingAs(admin())->get('/usuarios');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Admin/Usuarios')
        ->has('usuarios')
        ->has('roles')
        ->where('auth.user.role', 'admin')
        ->where('auth.role', 'admin')
        ->where('can.manageUsuarios', true)
    );
});

test('el admin puede crear un usuario con el rol indicado', function () {
    $admin = admin();

    $response = $this->actingAs($admin)->postJson('/usuarios', [
        'name' => 'Nuevo Usuario',
        'email' => 'nuevo@example.com',
        'password' => 'secreto1234',
        'password_confirmation' => 'secreto1234',
        'role' => 'equipo',
    ]);

    $response->assertCreated();

    $this->assertDatabaseHas('users', [
        'email' => 'nuevo@example.com',
        'role' => 'equipo',
    ]);
});

test('el admin no puede crear un usuario con un rol inválido', function () {
    $this->actingAs(admin())
        ->postJson('/usuarios', [
            'name' => 'Nuevo Usuario',
            'email' => 'nuevo@example.com',
            'password' => 'secreto1234',
            'password_confirmation' => 'secreto1234',
            'role' => 'superadmin',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('role');

    expect(User::where('email', 'nuevo@example.com')->exists())->toBeFalse();
});

test('el admin no puede crear un usuario con un correo duplicado', function () {
    User::factory()->create(['email' => 'duplicado@example.com']);

    $this->actingAs(admin())
        ->postJson('/usuarios', [
            'name' => 'Otro Usuario',
            'email' => 'duplicado@example.com',
            'password' => 'secreto1234',
            'password_confirmation' => 'secreto1234',
            'role' => 'miembro',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

test('el admin puede cambiar el rol de un usuario', function () {
    $usuario = miembro();

    $this->actingAs(admin())
        ->putJson("/usuarios/{$usuario->id}/role", ['role' => 'admin'])
        ->assertOk();

    expect($usuario->fresh()->role)->toBe(UserRole::Admin);
});

test('el admin no puede asignar un rol inválido', function () {
    $usuario = miembro();

    $this->actingAs(admin())
        ->putJson("/usuarios/{$usuario->id}/role", ['role' => 'root'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('role');

    expect($usuario->fresh()->role)->toBe(UserRole::Miembro);
});

test('no se puede degradar al unico administrador del sistema', function () {
    $admin = admin();

    $this->actingAs($admin)
        ->putJson("/usuarios/{$admin->id}/role", ['role' => 'miembro'])
        ->assertStatus(422);

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

test('no se puede eliminar al unico administrador del sistema', function () {
    $admin = admin();

    $this->actingAs($admin)
        ->deleteJson("/usuarios/{$admin->id}")
        ->assertStatus(422);

    expect(User::find($admin->id))->not->toBeNull();
});

test('un admin no puede eliminar su propia cuenta', function () {
    $admin = admin();
    $otro = admin();

    $this->actingAs($admin)
        ->deleteJson("/usuarios/{$admin->id}")
        ->assertStatus(422);

    expect(User::find($admin->id))->not->toBeNull();
});

test('el admin puede eliminar a otro usuario', function () {
    $admin = admin();
    $usuario = miembro();

    $this->actingAs($admin)
        ->deleteJson("/usuarios/{$usuario->id}")
        ->assertOk();

    expect(User::find($usuario->id))->toBeNull();
});

test('el rol no se puede asignar por mass assignment', function () {
    $usuario = User::create([
        'name' => 'Intruso',
        'email' => 'intruso@example.com',
        'password' => 'secreto1234',
        'role' => 'admin',
    ]);

    expect($usuario->role)->not->toBe(UserRole::Admin);
    expect($usuario->fresh()->role)->toBe(UserRole::Miembro);
});

test('un miembro no puede crear ni editar inventarios', function () {
    expect(Gate::forUser(miembro())->allows('create', Inventario::class))->toBeFalse();
    expect(Gate::forUser(miembro())->allows('update', Inventario::class))->toBeFalse();
    expect(Gate::forUser(miembro())->allows('delete', Inventario::class))->toBeFalse();
});

test('un miembro no puede crear, editar ni eliminar salidas', function () {
    expect(Gate::forUser(miembro())->allows('create', Salida::class))->toBeFalse();
    expect(Gate::forUser(miembro())->allows('update', Salida::class))->toBeFalse();
    expect(Gate::forUser(miembro())->allows('delete', Salida::class))->toBeFalse();
});

test('el equipo opera salidas pero no las elimina', function () {
    $usuario = equipo();

    expect(Gate::forUser($usuario)->allows('create', Salida::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('update', Salida::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('delete', Salida::class))->toBeFalse();
    expect(Gate::forUser($usuario)->allows('cambiarEstado', Salida::class))->toBeFalse();
});

test('el admin tiene control total sobre inventarios y salidas', function () {
    $usuario = admin();

    expect(Gate::forUser($usuario)->allows('create', Inventario::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('update', Inventario::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('delete', Inventario::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('create', Salida::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('update', Salida::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('delete', Salida::class))->toBeTrue();
    expect(Gate::forUser($usuario)->allows('cambiarEstado', Salida::class))->toBeTrue();
});
