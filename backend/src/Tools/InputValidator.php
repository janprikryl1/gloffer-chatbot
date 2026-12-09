<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

/**
 * Validates tool input against the small JSON Schema subset the tools use.
 * Tool input comes from the model and, through it, indirectly from the user,
 * so it is treated like any request parameter: unknown keys (e.g. a smuggled
 * "user_id") are rejected, types are strict, strings are trimmed and bounded.
 */
final class InputValidator
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $schema
     * @return array<string, mixed> The validated input (trimmed strings, ints cast from numeric strings).
     */
    public static function validate(array $input, array $schema): array
    {
        $properties = $schema['properties'] ?? [];
        $required = $schema['required'] ?? [];

        foreach (array_keys($input) as $key) {
            if (!array_key_exists($key, $properties)) {
                throw new ToolInputException("Neznámý parametr \"$key\".");
            }
        }

        $result = [];
        foreach ($properties as $name => $rule) {
            if (!array_key_exists($name, $input) || $input[$name] === null || $input[$name] === '') {
                if (in_array($name, $required, true)) {
                    throw new ToolInputException("Chybí povinný parametr \"$name\".");
                }
                continue;
            }
            $result[$name] = self::value($name, $input[$name], $rule);
        }
        return $result;
    }

    /**
     * @param mixed                $value
     * @param array<string, mixed> $rule
     * @return mixed
     */
    private static function value(string $name, $value, array $rule)
    {
        $type = $rule['type'] ?? 'string';

        if ($type === 'array') {
            if (!is_array($value) || ($value !== [] && array_keys($value) !== range(0, count($value) - 1))) {
                throw new ToolInputException("Parametr \"$name\" musí být seznam.");
            }
            if (isset($rule['minItems']) && count($value) < $rule['minItems']) {
                throw new ToolInputException("Parametr \"$name\" musí mít alespoň {$rule['minItems']} položek.");
            }
            if (isset($rule['maxItems']) && count($value) > $rule['maxItems']) {
                throw new ToolInputException("Parametr \"$name\" může mít nejvýše {$rule['maxItems']} položek.");
            }
            $items = $rule['items'] ?? ['type' => 'string'];
            $result = [];
            foreach ($value as $i => $item) {
                $itemName = $name . '[' . ($i + 1) . ']';
                if (($items['type'] ?? null) === 'object') {
                    if (!is_array($item)) {
                        throw new ToolInputException("Položka \"$itemName\" musí být objekt.");
                    }
                    try {
                        $result[] = self::validate($item, $items);
                    } catch (ToolInputException $e) {
                        throw new ToolInputException("Položka \"$itemName\": " . $e->getMessage());
                    }
                } else {
                    $result[] = self::value($itemName, $item, $items);
                }
            }
            return $result;
        }

        if ($type === 'number') {
            if (is_string($value) && is_numeric(trim($value))) {
                $value = (float) trim($value);
            }
            if (!is_int($value) && !is_float($value)) {
                throw new ToolInputException("Parametr \"$name\" musí být číslo.");
            }
            $value = (float) $value;
            if (isset($rule['minimum']) && $value < $rule['minimum']) {
                throw new ToolInputException("Parametr \"$name\" musí být alespoň {$rule['minimum']}.");
            }
            if (isset($rule['maximum']) && $value > $rule['maximum']) {
                throw new ToolInputException("Parametr \"$name\" může být nejvýše {$rule['maximum']}.");
            }
            return $value;
        }

        if ($type === 'integer') {
            if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
                $value = (int) trim($value);
            }
            if (!is_int($value)) {
                throw new ToolInputException("Parametr \"$name\" musí být celé číslo.");
            }
            if (isset($rule['minimum']) && $value < $rule['minimum']) {
                throw new ToolInputException("Parametr \"$name\" musí být alespoň {$rule['minimum']}.");
            }
            if (isset($rule['maximum']) && $value > $rule['maximum']) {
                throw new ToolInputException("Parametr \"$name\" může být nejvýše {$rule['maximum']}.");
            }
            return $value;
        }

        if (!is_string($value)) {
            throw new ToolInputException("Parametr \"$name\" musí být text.");
        }
        $value = trim($value);
        $length = mb_strlen($value);
        if (isset($rule['minLength']) && $length < $rule['minLength']) {
            throw new ToolInputException("Parametr \"$name\" je příliš krátký (min. {$rule['minLength']} znaků).");
        }
        if (isset($rule['maxLength']) && $length > $rule['maxLength']) {
            throw new ToolInputException("Parametr \"$name\" je příliš dlouhý (max. {$rule['maxLength']} znaků).");
        }
        if (isset($rule['enum']) && !in_array($value, $rule['enum'], true)) {
            throw new ToolInputException("Parametr \"$name\" musí být jedna z hodnot: " . implode(', ', $rule['enum']) . '.');
        }
        if (isset($rule['pattern']) && !preg_match('/' . str_replace('/', '\/', $rule['pattern']) . '/u', $value)) {
            throw new ToolInputException("Parametr \"$name\" má neplatný formát.");
        }
        if (($rule['format'] ?? null) === 'date') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw new ToolInputException("Parametr \"$name\" musí být datum ve formátu RRRR-MM-DD.");
            }
        }
        return $value;
    }
}
