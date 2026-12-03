<?php

namespace App\Services\Ai\Support;

/**
 * Small JSON-Schema validator for model output and tool arguments (the provider's own "strict" mode is not trusted).
 * Supports: type (incl. arrays of types), enum, const, properties, required, additionalProperties, items, minItems,
 * maxItems, minLength, maxLength, pattern, minimum, maximum, exclusiveMinimum/Maximum, anyOf, oneOf, allOf, $ref (#/$defs, #/definitions).
 * Data is what json_decode(..., true) returns.
 */
class JsonSchemaValidator
{
    /** @return string[] human-readable errors, empty when valid */
    public static function validate(mixed $data, array $schema): array
    {
        $errors = [];
        (new self($schema))->check($data, $schema, '$', $errors);

        return $errors;
    }

    private function __construct(private array $root)
    {
    }

    private function check(mixed $data, array $schema, string $path, array &$errors): void
    {
        if (isset($schema['$ref'])) {
            $target = $this->resolve((string) $schema['$ref']);
            if ($target === null) {
                $errors[] = "$path: unresolvable \$ref";

                return;
            }
            $schema = $target;
        }

        if (isset($schema['allOf'])) {
            foreach ($schema['allOf'] as $sub) {
                $this->check($data, $sub, $path, $errors);
            }
        }
        if (isset($schema['anyOf'])) {
            $ok = false;
            foreach ($schema['anyOf'] as $sub) {
                $e = [];
                $this->check($data, $sub, $path, $e);
                if (!$e) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                $errors[] = "$path: matches none of anyOf";
            }
        }
        if (isset($schema['oneOf'])) {
            $matches = 0;
            foreach ($schema['oneOf'] as $sub) {
                $e = [];
                $this->check($data, $sub, $path, $e);
                $matches += $e ? 0 : 1;
            }
            if ($matches !== 1) {
                $errors[] = "$path: must match exactly one of oneOf";
            }
        }

        if (array_key_exists('const', $schema) && $data !== $schema['const']) {
            $errors[] = "$path: must equal the constant value";
        }
        if (isset($schema['enum']) && !in_array($data, $schema['enum'], true)) {
            $errors[] = "$path: not an allowed value";
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $ok = false;
            foreach ($types as $t) {
                $ok = $ok || $this->isType($data, (string) $t);
            }
            if (!$ok) {
                $errors[] = "$path: expected " . implode('|', $types);

                return; // further keyword checks would only add noise
            }
        }

        if (is_string($data)) {
            $len = mb_strlen($data);
            if (isset($schema['minLength']) && $len < $schema['minLength']) {
                $errors[] = "$path: shorter than {$schema['minLength']}";
            }
            if (isset($schema['maxLength']) && $len > $schema['maxLength']) {
                $errors[] = "$path: longer than {$schema['maxLength']}";
            }
            if (isset($schema['pattern']) && @preg_match('/' . str_replace('/', '\/', (string) $schema['pattern']) . '/u', $data) !== 1) {
                $errors[] = "$path: does not match pattern";
            }
        }

        if ((is_int($data) || is_float($data)) && !is_bool($data)) {
            if (isset($schema['minimum']) && $data < $schema['minimum']) {
                $errors[] = "$path: below minimum";
            }
            if (isset($schema['maximum']) && $data > $schema['maximum']) {
                $errors[] = "$path: above maximum";
            }
            if (isset($schema['exclusiveMinimum']) && $data <= $schema['exclusiveMinimum']) {
                $errors[] = "$path: not above exclusiveMinimum";
            }
            if (isset($schema['exclusiveMaximum']) && $data >= $schema['exclusiveMaximum']) {
                $errors[] = "$path: not below exclusiveMaximum";
            }
        }

        if (is_array($data) && array_is_list($data) && $this->isListSchema($schema)) {
            $n = count($data);
            if (isset($schema['minItems']) && $n < $schema['minItems']) {
                $errors[] = "$path: fewer than {$schema['minItems']} items";
            }
            if (isset($schema['maxItems']) && $n > $schema['maxItems']) {
                $errors[] = "$path: more than {$schema['maxItems']} items";
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($data as $i => $item) {
                    $this->check($item, $schema['items'], "{$path}[{$i}]", $errors);
                }
            }
        } elseif (is_array($data) && (!array_is_list($data) || $data === [])) {
            $props = (array) ($schema['properties'] ?? []);
            foreach ((array) ($schema['required'] ?? []) as $req) {
                if (!array_key_exists($req, $data)) {
                    $errors[] = "$path.$req: required";
                }
            }
            foreach ($data as $k => $v) {
                if (isset($props[$k])) {
                    $this->check($v, $props[$k], "$path.$k", $errors);
                } elseif (array_key_exists('additionalProperties', $schema)) {
                    if ($schema['additionalProperties'] === false) {
                        $errors[] = "$path.$k: unexpected property";
                    } elseif (is_array($schema['additionalProperties'])) {
                        $this->check($v, $schema['additionalProperties'], "$path.$k", $errors);
                    }
                }
            }
        }
    }

    private function isListSchema(array $schema): bool
    {
        return isset($schema['items']) || isset($schema['minItems']) || isset($schema['maxItems']) || ($schema['type'] ?? null) === 'array';
    }

    private function isType(mixed $v, string $t): bool
    {
        return match ($t) {
            'string'  => is_string($v),
            'integer' => is_int($v) || (is_float($v) && floor($v) === $v && is_finite($v)),
            'number'  => is_int($v) || is_float($v),
            'boolean' => is_bool($v),
            'null'    => $v === null,
            'array'   => is_array($v) && array_is_list($v),
            'object'  => is_array($v) && ($v === [] || !array_is_list($v)),
            default   => true,
        };
    }

    private function resolve(string $ref): ?array
    {
        if (!str_starts_with($ref, '#/')) {
            return null;
        }
        $node = $this->root;
        foreach (explode('/', substr($ref, 2)) as $seg) {
            $seg = str_replace(['~1', '~0'], ['/', '~'], $seg);
            if (!is_array($node) || !array_key_exists($seg, $node)) {
                return null;
            }
            $node = $node[$seg];
        }

        return is_array($node) ? $node : null;
    }
}
