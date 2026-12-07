---
name: database
description: Use when writing SQL queries, database schemas, models, or migrations. Covers MySQL/MariaDB optimization, query patterns, transaction management, indexing strategies, and data integrity for the invoicing system.
---

# Database Best Practices

## Schema Design

### Naming Conventions
- Table names: lowercase plural — `facturas`, `clientes`, `productos`
- Column names: snake_case — `issue_date`, `created_at`
- Foreign keys: `table_name_id` — `clientes_id`, `factura_id`
- Primary keys: `id` (auto-increment integer)
- Indexes: `idx_table_column` — `idx_facturas_issue_date`

### Data Types
```sql
-- IDs
id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY

-- Money values
subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00
-- NEVER use FLOAT for money

-- Strings
nombre VARCHAR(200) NOT NULL
descripcion TEXT
email VARCHAR(160) NOT NULL

-- Dates
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
issue_date DATE NOT NULL

-- Status enums (as VARCHAR with CHECK)
status ENUM('borrador', 'emitido', 'cancelado') NOT NULL DEFAULT 'borrador'

-- Stock (never negative)
stock INT UNSIGNED NOT NULL DEFAULT 0
```

### Relationships
```sql
-- One-to-Many: Client -> Invoices
ALTER TABLE facturas
  ADD CONSTRAINT fk_facturas_clientes
  FOREIGN KEY (clientes_id) REFERENCES clientes(id)
  ON DELETE RESTRICT ON UPDATE CASCADE;

-- Many-to-Many: Invoices <-> Products (via pivot)
ALTER TABLE factura_items
  ADD CONSTRAINT fk_items_factura
  FOREIGN KEY (factura_id) REFERENCES facturas(id)
  ON DELETE CASCADE,
  ADD CONSTRAINT fk_items_producto
  FOREIGN KEY (producto_id) REFERENCES productos(id)
  ON DELETE RESTRICT;
```

## Query Patterns

### Use Prepared Statements
```php
// Always
$stmt = $pdo->prepare('SELECT * FROM clientes WHERE email = :email');
$stmt->execute(['email' => $email]);
$client = $stmt->fetch();

// Never interpolate user input
```

### Use JOINs Instead of N+1
```php
// BAD — N+1 queries
$invoices = $pdo->query('SELECT * FROM facturas')->fetchAll();
foreach ($invoices as $inv) {
    $client = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
    $client->execute([$inv['clientes_id']]);
    $inv['client'] = $client->fetch();
}

// GOOD — Single JOIN query
$stmt = $pdo->query(
    'SELECT f.*, c.nombre AS client_name
     FROM facturas f
     INNER JOIN clientes c ON c.id = f.clientes_id
     ORDER BY f.created_at DESC'
);
$invoices = $stmt->fetchAll();
```

### Select Only Needed Columns
```php
// BAD
$stmt = $pdo->query('SELECT * FROM productos');

// GOOD — only what you need
$stmt = $pdo->query('SELECT id, codigo, nombre, precio, stock FROM productos WHERE active = 1');
```

### Use Aggregate Functions
```php
// Count with conditions
$stmt = $pdo->query(
    'SELECT COUNT(*) FROM facturas WHERE status = :status AND YEAR(issue_date) = :year'
);
$stmt->execute(['status' => 'emitido', 'year' => date('Y')]);
$count = (int) $stmt->fetchColumn();
```

## Transaction Management

### Critical Operations
```php
$pdo->beginTransaction();
try {
    // 1. Assert stock with FOR UPDATE (pessimistic lock)
    $stmt = $pdo->prepare('SELECT stock FROM productos WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $productId]);
    $stock = (int) $stmt->fetchColumn();

    if ($stock < $quantity) {
        throw new DomainException('Stock insuficiente');
    }

    // 2. Discount stock
    $stmt = $pdo->prepare('UPDATE productos SET stock = stock - :qty WHERE id = :id');
    $stmt->execute(['qty' => $quantity, 'id' => $productId]);

    // 3. Create invoice
    $stmt = $pdo->prepare('INSERT INTO facturas (...) VALUES (...)');
    $stmt->execute([...]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
```

### Locking Strategies
```php
// Pessimistic locking (FOR UPDATE) — for inventory
$stmt = $pdo->prepare('SELECT stock FROM productos WHERE id = :id FOR UPDATE');

// Optimistic locking (version column) — for concurrent edits
$stmt = $pdo->prepare(
    'UPDATE clientes SET nombre = :n, version = version + 1
     WHERE id = :id AND version = :v'
);
$stmt->execute(['n' => $name, 'id' => $id, 'v' => $version]);
if ($stmt->rowCount() === 0) {
    throw new RuntimeException('Registro modificado por otro usuario');
}
```

## Indexing Strategy

### When to Add Indexes
```sql
-- Columns used in WHERE clauses
CREATE idx_clientes_email ON clientes(email);
CREATE idx_facturas_status ON facturas(status);
CREATE idx_facturas_issue_date ON facturas(issue_date);

-- Columns used in JOINs
CREATE idx_facturas_clientes ON facturas(clientes_id);
CREATE idx_factura_items_factura ON factura_items(factura_id);

-- Composite indexes for multi-column queries
CREATE idx_facturas_year_status ON facturas(YEAR(issue_date), status);
```

### Analyze Query Performance
```sql
-- Check query execution plan
EXPLAIN SELECT f.*, c.nombre
FROM facturas f
INNER JOIN clientes c ON c.id = f.clientes_id
WHERE f.status = 'emitido'
ORDER BY f.created_at DESC;

-- Look for:
-- type: ALL (bad) -> ref/range (better) -> const (best)
-- rows: high number = needs index
-- Extra: Using filesort = needs index on ORDER BY columns
```

## Model Patterns

### Repository Pattern
```php
final class Client
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getInstance()->pdo();
    }

    public function all(): array
    {
        $stmt = $this->pdo->query(
            'SELECT * FROM clientes ORDER BY created_at DESC'
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM clientes WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO clientes (nombre, ruc, email, telefono, direccion)
             VALUES (:nombre, :ruc, :email, :telefono, :direccion)'
        );
        $stmt->execute([
            'nombre' => $data['name'],
            'ruc' => $data['ruc'],
            'email' => $data['email'],
            'telefono' => $data['phone'],
            'direccion' => $data['address'],
        ]);
        return $this->find((int) $this->pdo->lastInsertId());
    }
}
```

### Soft Deletes (Recommended)
```sql
-- Add to tables that should not be permanently deleted
ALTER TABLE clientes ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE productos ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL;

-- Query pattern
SELECT * FROM clientes WHERE deleted_at IS NULL ORDER BY created_at DESC;

-- Soft delete
UPDATE clientes SET deleted_at = NOW() WHERE id = :id;
```

### Pagination
```php
// Server-side pagination for large datasets
$page = max(1, (int) ($params['page'] ?? 1));
$perPage = min(100, max(1, (int) ($params['per_page'] ?? 20)));
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->query('SELECT COUNT(*) FROM facturas WHERE deleted_at IS NULL');
$total = (int) $countStmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT * FROM facturas WHERE deleted_at IS NULL
     ORDER BY created_at DESC
     LIMIT :limit OFFSET :offset'
);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

return [
    'data' => $stmt->fetchAll(),
    'meta' => [
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ],
];
```

## Migration Strategy
- Never use `DROP TABLE` in production
- Version your schemas with migration files
- Back up before migrations
- Test migrations on a copy of production data
- Use `ALTER TABLE` with `IF NOT EXISTS` for idempotency
