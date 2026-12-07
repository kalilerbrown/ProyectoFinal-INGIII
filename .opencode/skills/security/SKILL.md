---
name: security
description: Use when writing or reviewing code for security vulnerabilities. Covers SQL injection prevention, XSS mitigation, CSRF protection, authentication hardening, input validation, rate limiting, and secure configuration for the PHP invoicing system.
---

# Security Hardening Guide

## SQL Injection Prevention

### Always Use Prepared Statements
```php
// VULNERABLE — NEVER DO THIS
$stmt = $pdo->query("SELECT * FROM users WHERE email = '$email'");

// SAFE — Prepared statements
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');
$stmt->execute(['email' => $email]);
```

### Parameter Binding Rules
- Bind all user input — never interpolate into SQL
- Use named parameters (`:email`) for readability
- Cast integer IDs explicitly: `(int) $id`
- Verify affected rows count on INSERT/UPDATE/DELETE

## Cross-Site Scripting (XSS) Prevention

### Output Encoding
```php
// In PHP responses — always JSON-encode or use htmlspecialchars
echo htmlspecialchars($userInput, ENT_QUOTES, 'UTF-8');

// In JSON API — the framework handles Content-Type
Response::json(['data' => $userInput]);
```

### Frontend Sanitization
```javascript
// Always use textContent, never innerHTML for user data
element.textContent = userInput;

// If HTML is required, sanitize first
function escapeHtml(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}
```

## CSRF Protection

### Token-Based Defense
- Generate CSRF token per session (already implemented in `App\Core\Csrf`)
- Validate on every state-changing request (POST/PUT/DELETE)
- Send token via `X-CSRF-Token` header or `_csrf` form field
- Tokens must be unpredictable — use `random_bytes(32)` or `bin2hex`

```php
// Validate before processing
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $token = Request::header('X-CSRF-Token') ?? Request::json()['_csrf'] ?? '';
    if (!Csrf::validate($token)) {
        Response::json(['ok' => false, 'message' => 'Token CSRF invalido.'], 403);
        return;
    }
}
```

## Authentication & Session Security

### Password Handling
```php
// Hashing — use password_hash with bcrypt or argon2id
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

// Verification — never compare hashes directly
if (password_verify($input, $storedHash)) {
    // authenticated
}

// Rehash if algorithm or cost changed
if (password_needs_rehash($storedHash, PASSWORD_BCRYPT, ['cost' => 12])) {
    $newHash = password_hash($input, PASSWORD_BCRYPT, ['cost' => 12]);
    // update in DB
}
```

### Session Configuration
```php
// In bootstrap.php — secure session settings
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', '1');    // HTTPS only
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '1800'); // 30 minutes
session_start();
```

### Role-Based Access
```php
// Always check auth before operations
\Auth::requireAuth();
\Auth::requireRole('admin');

// Validate user owns the resource
if ($userId !== Auth::id() && !Auth::hasRole('admin')) {
    Response::json(['ok' => false, 'message' => 'No autorizado.'], 403);
    return;
}
```

## Input Validation

### Validate Everything
```php
// Validate type, length, format, and range
$email = trim((string) ($payload['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
    return 'Email invalido.';
}

// Validate numeric ranges
$price = (float) ($payload['price'] ?? 0);
if ($price < 0 || $price > 999999.99) {
    return 'Precio fuera de rango.';
}

// Whitelist allowed values
$validStatuses = ['borrador', 'emitido', 'cancelado'];
if (!in_array($status, $validStatuses, true)) {
    return 'Estado invalido.';
}
```

### Sanitize Strings
```php
// Trim whitespace
$value = trim((string) ($payload['field'] ?? ''));

// Limit length before any processing
$value = mb_substr($value, 0, 255);

// Remove null bytes
$value = str_replace("\0", '', $value);
```

## Rate Limiting

### Brute Force Prevention
- Login: 5 attempts per 5 minutes per IP (already implemented)
- API endpoints: consider rate limiting for sensitive operations
- Return `429 Too Many Requests` with `Retry-After` header

```php
// Add Retry-After header on rate limit
header('Retry-After: 300');
Response::json(['ok' => false, 'message' => 'Demasiados intentos.'], 429);
```

## Security Headers

### Required Headers (already in Response class)
```
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
X-XSS-Protection: 1; mode=block
Referrer-Policy: strict-origin-when-cross-origin
Cache-Control: no-store, no-cache, must-revalidate, max-age=0
```

### Additional Recommended Headers
```
Strict-Transport-Security: max-age=31536000; includeSubDomains
Content-Security-Policy: default-src 'self'
Permissions-Policy: camera=(), microphone=(), geolocation=()
```

## Sensitive Data Protection

### Never Expose
- Database passwords (use environment variables)
- Session tokens in URLs
- Stack traces to users
- Internal file paths
- SQL errors in responses

### Environment Variables
```php
// Use getenv() or $_ENV for secrets
$dbPassword = getenv('DB_PASSWORD') ?: '';

// Never log sensitive data
error_log("Login attempt for: {$email}"); // OK
error_log("Password attempt: {$password}"); // NEVER
```

## File Upload Security (if implemented)
- Validate MIME type AND file extension
- Generate random filenames — never use user-provided names
- Store outside web root
- Limit file size
- Scan for malware in production

## Dependencies
- Keep PHP version updated (>=8.1)
- Use `composer audit` to check for known vulnerabilities
- Pin dependency versions in `composer.lock`
- Review vendor packages before adding

## Common Vulnerability Checklist
- [ ] All SQL uses prepared statements
- [ ] All user output is escaped
- [ ] CSRF tokens validated on state changes
- [ ] Passwords hashed with `password_hash()`
- [ ] Auth checks before every protected operation
- [ ] Rate limiting on login and sensitive endpoints
- [ ] Security headers set on all responses
- [ ] No secrets in version control
- [ ] Error messages don't leak internals
- [ ] Input validation on all API endpoints
