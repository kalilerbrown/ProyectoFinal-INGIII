<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\User;
use PDOException;

final class UserController
{
    public function index(): void
    {
        Response::json(['ok' => true, 'data' => (new User())->all()]);
    }

    public function store(): void
    {
        $payload = Request::json();
        $error = $this->validate($payload);

        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        try {
            Response::json([
                'ok' => true,
                'message' => 'Usuario creado correctamente.',
                'data' => (new User())->create($payload),
            ], 201);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                Response::json(['ok' => false, 'message' => 'Ya existe un usuario con ese correo electronico.'], 409);
                return;
            }
            error_log("Error creando usuario: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al crear el usuario.'], 500);
        }
    }

    public function update(): void
    {
        $id = (int) Request::query('id', 0);
        $payload = Request::json();

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de usuario invalido.'], 422);
            return;
        }

        $error = $this->validate($payload);
        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        $user = (new User())->update($id, $payload);
        if (!$user) {
            Response::json(['ok' => false, 'message' => 'Usuario no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Usuario actualizado correctamente.', 'data' => $user]);
    }

    public function destroy(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de usuario invalido.'], 422);
            return;
        }

        if ($id === \App\Core\Auth::id()) {
            Response::json(['ok' => false, 'message' => 'No puede eliminar su propia cuenta.'], 422);
            return;
        }

        $deleted = (new User())->delete($id);

        if (!$deleted) {
            Response::json(['ok' => false, 'message' => 'Usuario no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Usuario eliminado correctamente.']);
    }

    private function validate(array $payload): ?string
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $role = $payload['role'] ?? '';
        $password = $payload['password'] ?? '';

        $v = Validator::make();

        if ($v->required($name, 'Nombre')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($name, 120, 'Nombre')->fails()) {
            return $v->firstError();
        }

        if ($v->required($email, 'Correo electronico')->fails()) {
            return $v->firstError();
        }
        if ($v->email($email, 'Correo electronico')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($email, 160, 'Correo electronico')->fails()) {
            return $v->firstError();
        }

        if ($v->inArray($role, ['admin', 'facturador'], 'Rol')->fails()) {
            return $v->firstError();
        }

        if ($password !== '' && mb_strlen((string) $password) < 6) {
            return 'La contrasena debe tener al menos 6 caracteres.';
        }

        return null;
    }
}
