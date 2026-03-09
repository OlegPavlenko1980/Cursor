<?php

namespace App\ApiSecurity;

/**
 * Strict input validation & sanitization for API parameters.
 */
class InputValidator
{
    private array $errors = [];

    public function validate(array $rules, ?array $data = null): array
    {
        $this->errors = [];
        $data ??= $this->getRequestData();
        $clean = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;

            foreach ((array)$fieldRules as $rule) {
                if ($rule === 'required' && ($value === null || $value === '')) {
                    $this->errors[$field] = "Field '$field' is required";
                    continue 2;
                }

                if ($value === null) {
                    continue 2;
                }

                if ($rule === 'int') {
                    if (!ctype_digit((string)$value) && !is_int($value)) {
                        $this->errors[$field] = "Field '$field' must be an integer";
                        continue 2;
                    }
                    $value = (int)$value;
                }

                if ($rule === 'string') {
                    $value = strip_tags((string)$value);
                }

                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[$field] = "Field '$field' must be a valid email";
                    continue 2;
                }

                if (preg_match('/^max:(\d+)$/', $rule, $m) && mb_strlen((string)$value) > (int)$m[1]) {
                    $this->errors[$field] = "Field '$field' must not exceed {$m[1]} characters";
                    continue 2;
                }

                if (preg_match('/^min:(\d+)$/', $rule, $m) && mb_strlen((string)$value) < (int)$m[1]) {
                    $this->errors[$field] = "Field '$field' must be at least {$m[1]} characters";
                    continue 2;
                }

                if (preg_match('/^in:(.+)$/', $rule, $m)) {
                    $allowed = explode(',', $m[1]);
                    if (!in_array((string)$value, $allowed, true)) {
                        $this->errors[$field] = "Field '$field' must be one of: {$m[1]}";
                        continue 2;
                    }
                }
            }

            $clean[$field] = $value;
        }

        return $clean;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function denyIfInvalid(): void
    {
        if ($this->hasErrors()) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'error'   => ['code' => 422, 'message' => 'Validation failed'],
                'details' => $this->errors,
            ]);
            exit;
        }
    }

    private function getRequestData(): array
    {
        $data = $_GET;
        if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH'])) {
            $body = file_get_contents('php://input');
            $json = json_decode($body, true);
            $data = array_merge($data, is_array($json) ? $json : $_POST);
        }
        return $data;
    }
}
