<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    private array $errors = [];

    public static function make(): self
    {
        return new self();
    }

    public function required(mixed $value, string $field): self
    {
        if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) {
            $this->errors[] = "{$field} es requerido.";
        }
        return $this;
    }

    public function maxLength(mixed $value, int $max, string $field): self
    {
        if (is_string($value) && mb_strlen($value) > $max) {
            $this->errors[] = "{$field} no puede exceder {$max} caracteres.";
        }
        return $this;
    }

    public function email(mixed $value, string $field): self
    {
        if (is_string($value) && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[] = "{$field} debe ser un correo electronico valido.";
        }
        return $this;
    }

    public function numeric(mixed $value, string $field): self
    {
        if ($value !== null && $value !== '' && !is_numeric($value)) {
            $this->errors[] = "{$field} debe ser un numero.";
        }
        return $this;
    }

    public function min(mixed $value, float $min, string $field): self
    {
        if (is_numeric($value) && (float) $value < $min) {
            $this->errors[] = "{$field} debe ser al menos {$min}.";
        }
        return $this;
    }

    public function inArray(mixed $value, array $allowed, string $field): self
    {
        if ($value !== null && !in_array($value, $allowed, true)) {
            $this->errors[] = "{$field} tiene un valor invalido.";
        }
        return $this;
    }

    public function regex(mixed $value, string $pattern, string $field, string $message = ''): self
    {
        if (is_string($value) && $value !== '' && !preg_match($pattern, $value)) {
            $this->errors[] = $message ?: "{$field} tiene un formato invalido.";
        }
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function firstError(): ?string
    {
        return $this->errors[0] ?? null;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validate(array $data, array $rules): ?string
    {
        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;

            foreach ($fieldRules as $rule) {
                if (is_array($rule)) {
                    $method = $rule[0];
                    $args = array_slice($rule, 1);
                } else {
                    $method = $rule;
                    $args = [];
                }

                $this->$method($value, ...array_merge($args, [$field]));

                if ($this->fails()) {
                    return $this->firstError();
                }
            }
        }

        return null;
    }
}
