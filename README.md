# Proyecto ING2 - Facturacion Electronica

Sistema de facturacion electronica con ITBMS (7%) para Panama. Backend PHP 8+ con arquitectura MVC, frontend SPA vanilla JS, base de datos MySQL/MariaDB.

## Instalacion

1. Copia el proyecto en `C:\xampp\htdocs\Proyecto-ING2`.
2. Inicia Apache y MySQL desde el panel de XAMPP.
3. Abre phpMyAdmin e importa `database/schema.sql`.
4. Copia `.env.example` a `.env` y configura tus credenciales.
5. (Opcional) Ejecuta `composer install` para autoloading PSR-4.
6. Abre `http://localhost/Proyecto-ING2/public/`.

## Credenciales Demo

| Campo | Valor |
|-------|-------|
| Email | `admin@facturapro.test` |
| Contrasena | `password` |

## Arquitectura

```
Proyecto-ING2/
├── app/                    # Capa de aplicacion PHP
│   ├── Contracts/          # Interfaces (TaxStrategy)
│   ├── Strategies/         # Implementaciones (PanamaItbmsStrategy)
│   ├── Decorators/         # Patrones de diseño (InvoicePayloadDecorator)
│   ├── Core/               # Infraestructura (Auth, Database, Router, Validator, etc.)
│   ├── Controllers/        # Controladores HTTP
│   ├── Models/             # Modelos de datos
│   └── Services/           # Servicios (PDF, Mail, EmailBuilder)
├── config/                 # Configuracion de la app
├── database/               # Schema SQL y migraciones
├── public/                 # Frontend SPA + API
│   ├── api/index.php       # Punto de entrada API JSON
│   ├── assets/css/         # Estilos CSS
│   ├── assets/js/          # JavaScript SPA
│   └── index.php           # HTML principal
├── storage/                # Archivos generados (PDFs, rate limiting)
└── .opencode/skills/       # Skills de AI para desarrollo
```

## Pantallas

- Inicio de sesion con rate limiting
- Dashboard principal con metricas
- Historial de facturas con paginacion
- Gestion de clientes (CRUD)
- Gestion de productos (CRUD + stock)
- Crear factura electronica con ITBMS
- Reportes y estadisticas (Excel/PDF)
- Gestion de usuarios (admin)
- Configuracion del sistema
- Perfil de usuario

## API Endpoints

### Autenticacion
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| POST | `/auth/login` | Iniciar sesion |
| POST | `/auth/logout` | Cerrar sesion |
| GET | `/auth/me` | Usuario actual |

### Clientes
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| GET | `/clients` | Listar clientes |
| POST | `/clients` | Crear cliente |
| PUT | `/clients&id=X` | Actualizar cliente |
| DELETE | `/clients&id=X` | Eliminar cliente |

### Productos
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| GET | `/products` | Listar productos |
| POST | `/products` | Crear producto |
| PUT | `/products&id=X` | Actualizar producto |
| DELETE | `/products&id=X` | Eliminar producto |

### Facturas
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| GET | `/invoices` | Listar facturas |
| GET | `/invoice&id=X` | Ver factura |
| POST | `/invoices` | Crear factura |
| GET | `/invoices/next-number` | Siguiente numero secuencial |

### Usuarios (admin)
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| GET | `/users` | Listar usuarios |
| POST | `/users` | Crear usuario |
| PUT | `/users&id=X` | Actualizar usuario |
| DELETE | `/users&id=X` | Eliminar usuario |

### Configuracion
| Metodo | Ruta | Descripcion |
|--------|------|-------------|
| GET | `/settings` | Obtener configuracion |
| POST | `/settings` | Guardar configuracion |

## Tecnologias

- **Backend**: PHP 8+, MySQL/MariaDB
- **Frontend**: HTML5, CSS3, JavaScript vanilla (SPA)
- **Patrones**: MVC, Strategy, Decorator, Singleton, Repository
- **Seguridad**: CSRF, rate limiting, prepared statements, session hardening
- **Impuestos**: ITBMS 7% (Panama) via Strategy pattern
- **PDF**: Generacion custom sin librerias externas

## Skills de AI

El proyecto incluye skills para asistentes de desarrollo en `.opencode/skills/`:

- `php-quality` — Estandares PSR-12, mejores practicas PHP 8+
- `security` — Hardening, validacion, prevencion de vulnerabilidades
- `database` — Optimizacion SQL, migraciones, integridad
- `invoicing` — Reglas de negocio, ITBMS, CUFE, PDF

## Pruebas automatizadas (caja negra)

Requisitos: XAMPP activo, base de datos importada desde database/schema.sql y PHP 8.1+.

composer install
vendor\bin\phpunit

Las pruebas están en la carpeta tests/ (PHPUnit + Guzzle).
