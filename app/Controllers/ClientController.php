<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Request;
use App\Core\Validator;
use App\Models\Client;
use PDOException;

final class ClientController
{
    public function index(): void
    {
        Response::json(['ok' => true, 'data' => (new Client())->all()]);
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
                'message' => 'Cliente creado correctamente.',
                'data' => (new Client())->create($payload),
            ], 201);
        } catch (PDOException $e) {
            error_log("Error creando cliente: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al crear el cliente.'], 500);
        }
    }

    public function update(): void
    {
        $id = (int) Request::query('id', 0);
        $payload = Request::json();

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de cliente invalido.'], 422);
            return;
        }

        $error = $this->validate($payload);
        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        $client = (new Client())->update($id, $payload);
        if (!$client) {
            Response::json(['ok' => false, 'message' => 'Cliente no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Cliente actualizado correctamente.', 'data' => $client]);
    }

    public function destroy(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de cliente invalido.'], 422);
            return;
        }

        try {
            $deleted = (new Client())->delete($id);
        } catch (PDOException $e) {
            error_log("Error eliminando cliente {$id}: " . $e->getMessage());
            Response::json([
                'ok' => false,
                'message' => 'No se puede eliminar el cliente porque tiene facturas asociadas.',
            ], 409);
            return;
        }

        if (!$deleted) {
            Response::json(['ok' => false, 'message' => 'Cliente no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Cliente eliminado correctamente.']);
    }

    private function validate(array $payload): ?string
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $ruc = trim((string) ($payload['ruc'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));
        $address = trim((string) ($payload['address'] ?? ''));

        $v = Validator::make();

        if ($v->required($name, 'Nombre')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($name, 200, 'Nombre')->fails()) {
            return $v->firstError();
        }

        if ($v->required($ruc, 'RUC')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($ruc, 30, 'RUC')->fails()) {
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

        if ($v->required($phone, 'Telefono')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($phone, 20, 'Telefono')->fails()) {
            return $v->firstError();
        }

        if ($v->required($address, 'Direccion')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($address, 255, 'Direccion')->fails()) {
            return $v->firstError();
        }

        $tipoReceptor = $payload['tipo_receptor'] ?? '01';
        if (!in_array($tipoReceptor, ['01', '02', '03', '04'], true)) {
            return 'Tipo de receptor invalido.';
        }

        $dv = trim((string) ($payload['dv'] ?? ''));
        if ($dv !== '' && !preg_match('/^\d{1,2}$/', $dv)) {
            return 'DV invalido. Debe ser un numero de 1 o 2 digitos.';
        }

        return null;
    }
}
