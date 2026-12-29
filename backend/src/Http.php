<?php
declare(strict_types=1);

final class ApiError extends RuntimeException
{
    public function __construct(public int $status, string $message)
    {
        parent::__construct($message);
    }
}

function allowMethods(string ...$allowed): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        throw new ApiError(405, 'Method not allowed');
    }
}

function body(array $accepted): array
{
    $type = explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0];
    if (strtolower(trim($type)) !== 'application/json') {
        throw new ApiError(415, 'Expected application/json');
    }
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (strlen($raw) > 65536 || ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
        throw new ApiError(413, 'Request too large');
    }
    try {
        $decoded = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ApiError(400, 'Invalid JSON');
    }
    if (!is_object($decoded) || array_diff(array_keys((array)$decoded), $accepted)) {
        throw new ApiError(422, 'Expected a JSON object with supported fields');
    }
    return (array)$decoded;
}

function field(mixed $value, int $max, string $key): string
{
    if (!is_string($value) || trim($value) === '' || mb_strlen($value, 'UTF-8') > $max
        || preg_match('/[\x00-\x1f\x7f]/', $value)) {
        throw new ApiError(422, "Invalid $key");
    }
    return trim($value);
}

function positiveInt(mixed $value): int
{
    if (!is_int($value) || $value < 1 || $value > 4294967295) {
        throw new ApiError(422, 'Expected a positive integer');
    }
    return $value;
}

function created(array $data): array
{
    http_response_code(201);
    return $data;
}
