# Guia de Desarrollo - Proyecto ING2

## Convenciones del Proyecto

### PHP
- Declarar `declare(strict_types=1)` en todos los archivos
- Seguir PSR-12 para formateo de codigo
- Usar `final` en clases que no estan pensadas para extender
- Siempre usar prepared statements para queries SQL
- Loguear errores con `error_log()`, nunca exponer stack traces al usuario

### JavaScript
- Vanilla JS sin dependencias externas
- Funciones nombradas (no arrow functions para handlers globales)
- Manejar errores con try/catch en llamadas API
- Usar `escapeHtml()` para prevenir XSS en rendering dinamico

### Base de Datos
- Tablas en plural: `clientes`, `facturas`, `productos`
- Columnas snake_case: `issue_date`, `created_at`
- Foreign keys: `table_name_id` — `clientes_id`, `factura_id`
- Nunca usar FLOAT para valores monetarios — usar DECIMAL(10,2)

### Seguridad
- CSRF token en cada peticion POST/PUT/DELETE
- Rate limiting en login: 5 intentos por 5 minutos
- Validar y sanitizar todos los inputs del usuario
- Usar `password_hash()` con bcrypt para contrasenas
- Session cookies: httponly, samesite=Strict

## Comandos Utiles

```bash
# Instalar dependencias
composer install

# Analisis estatico
composer analyze

# Formateo de codigo
composer format

# Verificar formato
composer format:check
```

## Patron de Validacion

Usar la clase `App\Core\Validator` para validar inputs:

```php
$v = Validator::make();
if ($v->required($name, 'Nombre')->fails()) {
    return $v->firstError();
}
if ($v->email($email, 'Correo')->fails()) {
    return $v->firstError();
}
```

## Estructura de un Controller

```php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Request;
use App\Core\Validator;

final class ExampleController
{
    public function index(): void
    {
        Response::json(['ok' => true, 'data' => []]);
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
            Response::json(['ok' => true, 'data' => []], 201);
        } catch (\PDOException $e) {
            error_log("Error: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error interno.'], 500);
        }
    }

    private function validate(array $payload): ?string
    {
        $v = Validator::make();
        // ... validaciones
        return null;
    }
}
```
