---
name: invoicing
description: Use when implementing or modifying invoicing business logic. Covers Panama electronic invoicing regulations, ITBMS tax calculations, CUFE generation, invoice number sequencing, stock management, PDF generation, and email delivery for the facturacion electronica system.
---

# Electronic Invoicing Business Rules

## Panama Regulations

### ITBMS (Impuesto de Transferencia de Bienes Muebles y Servicios)
- **Rate**: 7% on all taxable goods and services
- **Calculation**: `tax = subtotal * 0.07`
- **Rounding**: Always round to 2 decimal places using `round($value, 2)`
- **Exemptions**: Some essential goods are exempt (implement `exempt` flag on products)

```php
// Strategy Pattern implementation
final class PanamaItbmsStrategy implements TaxStrategy
{
    public function calculate(float $subtotal): float
    {
        return round($subtotal * 0.07, 2);
    }

    public function label(): string
    {
        return 'ITBMS (7%)';
    }
}
```

### Invoice Numbering
- Format: `{PREFIX}-{YEAR}-{SEQUENTIAL}`
- Example: `FE-2026-00001`
- Sequential per year, resets annually
- Prefix configurable in settings (default: `FE`)
- Must be unique and gap-free for audit trail

```php
private function nextNumber(PDO $pdo): string
{
    $year = date('Y');
    $prefix = $this->getSetting($pdo, 'invoice_prefix') ?: 'FE';

    $stmt = $pdo->prepare('SELECT COUNT(*) + 1 FROM facturas WHERE YEAR(issue_date) = :year');
    $stmt->execute(['year' => $year]);
    $next = (int) $stmt->fetchColumn();

    return sprintf('%s-%s-%05d', $prefix, $year, $next);
}
```

### CUFE (Codigo Unico de Validacion Electronica)
- **Current**: MD5 hash of `invoiceNumber + date + total`
- **Standard**: Should include company RUC, item details, and use SHA-256
- **Improvement**: Consider using a proper cryptographic signature

```php
// Enhanced CUFE generation
$cufeData = implode('|', [
    $invoiceNumber,
    $issueDate,
    $companyRuc,
    $clientRuc,
    $subtotal,
    $tax,
    $total,
    $itemHash,
]);
$cufe = hash('sha256', $cufeData);
```

## Invoice Lifecycle

### Status Flow
```
borrador -> emitido -> cancelado
   |            |
   v            v
 (edit)    (cannot edit)
```

### Validation Rules
1. **Client required** — must have a valid `client_id`
2. **At least one item** — invoice cannot be empty
3. **Valid product per item** — product must exist and be active
4. **Positive quantity** — quantity > 0
5. **Non-negative price** — unit_price >= 0
6. **Stock check** — available stock >= requested quantity
7. **Valid status** — must be one of: `borrador`, `emitido`, `cancelado`
8. **Valid date** — format YYYY-MM-DD, not in the future

### Stock Management
```php
// Use SELECT FOR UPDATE to prevent race conditions
private function assertAndDiscountStock(PDO $pdo, array $items): void
{
    $required = [];
    foreach ($items as $item) {
        $productId = (int) $item['product_id'];
        $required[$productId] = ($required[$productId] ?? 0) + max(1, (int) $item['quantity']);
    }

    $stockStmt = $pdo->prepare(
        'SELECT id, nombre, stock FROM productos WHERE id = :id FOR UPDATE'
    );
    $updateStmt = $pdo->prepare(
        'UPDATE productos SET stock = stock - :quantity WHERE id = :id'
    );

    foreach ($required as $productId => $quantity) {
        $stockStmt->execute(['id' => $productId]);
        $product = $stockStmt->fetch();

        if (!$product) {
            throw new DomainException('Producto no encontrado.');
        }

        if ((int) $product['stock'] < $quantity) {
            throw new DomainException(
                "Stock insuficiente para {$product['name']}. Disponible: {$product['stock']}."
            );
        }

        $updateStmt->execute(['id' => $productId, 'quantity' => $quantity]);
    }
}
```

## PDF Generation Requirements

### Document Structure
1. **Header** — Company logo, name, RUC, address, phone
2. **Badge** — "FACTURA ELECTRONICA" label
3. **Invoice Info** — Number, issue date, payment condition
4. **Client Section** — Name, RUC, address, phone, email
5. **Items Table** — Code, description, quantity, unit price, line total
6. **Notes Section** — Observations or special conditions
7. **Totals** — Subtotal, discount, ITBMS, total
8. **CUFE** — Validation code with generation timestamp
9. **Footer** — Company name, system note

### UTF-8 Support
- Use `mb_` functions for all string operations
- Escape special PDF characters: `\`, `(`, `)`
- For Unicode support, consider using a font subset or TTF font

```php
private function esc(string $t): string
{
    // Escape PDF special characters
    return str_replace(
        ['\\', '(', ')'],
        ['\\\\', '\\(', '\\)'],
        $t
    );
}

// Use mb_ functions for length calculations
$text = mb_substr($notes, 0, 80);
$width = mb_strlen($text) * $fontSize * 0.52;
```

### Multi-Page Support
```php
// Track Y position and add pages when needed
if ($rowY < $pageMargin) {
    // Add new page
    $pageCount++;
    $stream .= $this->addNewPage();
    $rowY = $pageTop;
}
```

## Email Delivery

### SMTP Configuration
```php
$mailConfig = [
    'smtp' => true,
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => getenv('MAIL_USERNAME'),
    'password' => getenv('MAIL_PASSWORD'),
    'from_email' => getenv('MAIL_FROM_EMAIL'),
    'from_name' => 'FacturaPro',
];
```

### Email Template Structure
1. Responsive HTML template
2. Company branding header
3. Invoice summary (number, date, total)
4. Call-to-action button (view/download PDF)
5. Footer with company info

### Attachment Handling
```php
// Attach generated PDF
$pdfPath = $pdfService->generate($invoice, $client, $settings);
$mailService->sendInvoiceEmail($invoice, $client, $htmlBody, $pdfPath);

// Clean up old PDFs periodically
$files = glob($storageDir . '/factura_*.pdf');
foreach ($files as $file) {
    if (filemtime($file) < strtotime('-30 days')) {
        unlink($file);
    }
}
```

## Report Generation

### Sales Reports
```sql
-- Daily sales summary
SELECT DATE(issue_date) AS sale_date,
       COUNT(*) AS invoice_count,
       SUM(subtotal) AS total_sales,
       SUM(itbms) AS total_tax,
       SUM(total) AS total_with_tax
FROM facturas
WHERE status = 'emitido'
  AND issue_date BETWEEN :start AND :end
GROUP BY DATE(issue_date)
ORDER BY sale_date DESC;
```

### Product Reports
```sql
-- Top selling products
SELECT p.codigo, p.nombre,
       SUM(fi.cantidad) AS total_quantity,
       SUM(fi.line_total) AS total_revenue
FROM factura_items fi
INNER JOIN productos p ON p.id = fi.producto_id
INNER JOIN facturas f ON f.id = fi.factura_id
WHERE f.status = 'emitido'
  AND f.issue_date BETWEEN :start AND :end
GROUP BY p.id
ORDER BY total_revenue DESC
LIMIT 10;
```

### Export Formats
- **PDF**: Browser print with `@media print` CSS
- **Excel**: HTML table with `.xls` mime type
- **CSV**: For data analysis tools

## Security Considerations

### Invoice Integrity
- CUFE must be generated at creation time
- Invoices cannot be edited after status is `emitido`
- Stock discounts are transactional (atomic)
- All changes logged with timestamps

### Access Control
- Only authenticated users can create invoices
- Only admins can cancel invoices
- Invoice data visible only to associated users
- PDF generation requires valid session
