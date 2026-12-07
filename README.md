# Proyecto ING2 - Facturacion Electronica

Sistema de facturacion electronica con ITBMS (7%) para Panama. Backend PHP 8+ con arquitectura MVC, frontend SPA vanilla JS, base de datos MySQL/MariaDB.

## Instalación y pruebas

Requisitos: XAMPP con PHP 8.2 o superior, Composer y Git.

1. Clona el repositorio en `C:\xampp\htdocs`, de modo que quede en `C:\xampp\htdocs\Proyecto-ING2`:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/kalilerbrown/ProyectoFinal-INGIII.git Proyecto-ING2
   ```
2. En `C:\xampp\php\php.ini`, comprueba que la línea `extension=zip` no empiece con `;`. Si la tiene, quítala y reinicia Apache. Composer la necesita para descargar los paquetes.
3. Instala las dependencias (PHPUnit 11.5 y Guzzle):
   ```
   cd C:\xampp\htdocs\Proyecto-ING2
   composer install
   ```
4. Inicia Apache y MySQL en XAMPP. En phpMyAdmin, importa `database/schema.sql`: crea la base `proyecto_ing2` con los datos de ejemplo. Al importar aparecerán avisos amarillos (#1046 y #1051); son normales y la base se crea bien. `config/config.php` ya viene listo para XAMPP (usuario `root`, sin contraseña); no hace falta `.env`.
5. Abre `http://localhost/Proyecto-ING2/public/` y entra con `admin@facturapro.test` / `password`.
6. Corre las pruebas:
   ```
   .\vendor\bin\phpunit --testdox
   ```

Antes de cada ciclo de pruebas (ciclo 1 y ciclo 2), reimporta `database/schema.sql`, porque las pruebas crean facturas y descuentan stock.

> **Nota:** el login tiene límite de intentos: a partir del sexto inicio de sesión con el mismo correo en 5 minutos (incluso si son correctos), el sistema bloquea por 5 minutos. Cada ejecución de phpunit inicia sesión una sola vez, sin importar cuántas clases de prueba haya (la sesión se comparte desde `ApiTestCase`). Si las pruebas fallan con HTTP 429, espera 5 minutos y vuelve a correrlas.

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
