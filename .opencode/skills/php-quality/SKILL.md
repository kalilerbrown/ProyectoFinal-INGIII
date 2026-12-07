---
name: php-quality
description: Use when writing, reviewing, or refactoring PHP code in this project. Enforces PSR-12 coding standards, PHP 8+ best practices, SOLID principles, and clean architecture patterns for the invoicing system.
---

# PHP Quality Standards

## PSR-12 Coding Standard

### File Structure
- Opening `<?php` tag on its own line
- One `declare(strict_types=1)` at the top of every file
- Namespace declaration followed by a blank line
- One class per file
- `use` declarations grouped: PHP, project, vendor (separated by blank lines)

### Naming Conventions
- **Classes**: `PascalCase` — `InvoiceController`, `TaxStrategy`
- **Methods**: `camelCase` — `nextNumber()`, `assertAndDiscountStock()`
- **Variables**: `$camelCase` — `$invoiceNumber`, `$clientName`
- **Constants**: `UPPER_SNAKE_CASE` — `PAGE_W`, `C_PRIMARY`
- **Interfaces**: adjective or noun ending in `Interface` or descriptive — `TaxStrategy`
- **Files**: match class name — `InvoiceController.php`

### Formatting
- 4 spaces for indentation (no tabs)
- Lines max 120 characters
- Visibility must be declared on all properties and methods
- `final` on classes that are not meant to be extended
- Return type declarations on all methods
- Nullable types use `?Type` syntax
- Property promotion in constructors when appropriate

```php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\Client;
use PDOException;

final class ClientController
{
    public function __construct(
        private Client $clientModel = new Client(),
    ) {}

    public function index(): void
    {
        Response::json(['ok' => true, 'data' => $this->clientModel->all()]);
    }
}
```

### Type Safety
- Use strict comparisons (`===`, `!==`) always
- Avoid `null` coalescing `??` for critical logic — check explicitly
- Use `enum` for fixed sets (statuses, roles) when PHP 8.1+ available
- Never use `var` keyword
- Prefer named arguments for clarity in complex calls

```php
// Good
$validStatuses = ['borrador', 'emitido', 'cancelado'];
if (!in_array($status, $validStatuses, true)) {
    throw new InvalidArgumentException("Estado invalido: {$status}");
}

// Bad
if ($status == "borrador" || $status == "emitido") { ... }
```

### Error Handling
- Use specific exception types: `DomainException`, `InvalidArgumentException`, `RuntimeException`
- Never suppress errors with `@`
- Log errors with context, never expose stack traces to users
- Use `try/catch` at controller level, let models throw domain exceptions

```php
try {
    $invoice = $this->model->create($payload);
    Response::json(['ok' => true, 'data' => $invoice], 201);
} catch (DomainException $e) {
    Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (PDOException $e) {
    error_log("Error creando factura: " . $e->getMessage());
    Response::json(['ok' => false, 'message' => 'Error interno.'], 500);
}
```

### SOLID Principles
- **S**: Each class has one responsibility (Controller handles HTTP, Model handles DB)
- **O**: Use interfaces (`TaxStrategy`) for extensibility
- **L**: Implementations must honor the interface contract
- **I**: Keep interfaces small and focused
- **D**: Depend on abstractions (`TaxStrategy`), not concretions

### Code Smells to Avoid
- God classes (>300 lines) — split into smaller classes
- Magic numbers — extract to named constants
- Duplicated validation logic — create a Validator class
- Deeply nested conditionals (>3 levels) — extract early returns
- String concatenation in SQL — always use prepared statements

### Testing Conventions
- Test files in `tests/` mirroring `app/` structure
- Method names: `test_methodName_expectation`
- Use `@dataProvider` for parameterized tests
- Each test covers one behavior
- Arrange-Act-Assert pattern

### Performance Guidelines
- Use `PDO::prepare()` for repeated queries
- Avoid N+1 queries — use JOINs or eager loading
- Use `yield` for large dataset processing
- Cache expensive computations with static variables
- Profile before optimizing — measure, don't guess
