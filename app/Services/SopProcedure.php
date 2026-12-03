<?php

namespace App\Services;

final class SopProcedure
{
    private const INLINE_FORMATS = ['bold', 'italic', 'underline'];

    /** @return array<string, string> */
    public static function operationRules(string $ops, bool $required = true): array
    {
        $formats = implode(',', [...self::INLINE_FORMATS, 'list']);
        $rules = [
            $ops => $required ? 'required|list|max:5000' : 'list|max:5000',
            "$ops.*" => 'required|array:insert,attributes',
            "$ops.*.insert" => 'present|string|max:30000',
            "$ops.*.attributes" => 'sometimes|array:'.$formats,
            "$ops.*.attributes.list" => 'sometimes|string|in:ordered,bullet',
        ];

        foreach (self::INLINE_FORMATS as $format) {
            $rules["$ops.*.attributes.$format"] = 'sometimes|boolean';
        }

        return $rules;
    }

    /** @return array{ops: list<array{insert: string, attributes?: array<string, bool|string>}>} */
    public static function clean(mixed $procedure): array
    {
        if (is_string($procedure)) {
            return ['ops' => [['insert' => $procedure]]];
        }

        $ops = [];
        $storedOps = is_array($procedure) && is_array($procedure['ops'] ?? null) ? $procedure['ops'] : [];
        foreach ($storedOps as $operation) {
            if (! is_array($operation) || ! is_string($operation['insert'] ?? null)) {
                continue;
            }

            $attributes = [];
            $storedAttributes = is_array($operation['attributes'] ?? null) ? $operation['attributes'] : [];
            foreach (self::INLINE_FORMATS as $format) {
                if (in_array($storedAttributes[$format] ?? null, [true, 1, '1'], true)) {
                    $attributes[$format] = true;
                }
            }
            $list = $storedAttributes['list'] ?? null;
            if (in_array($list, ['ordered', 'bullet'], true)) {
                $attributes['list'] = $list;
            }

            $ops[] = ['insert' => $operation['insert']] + ($attributes === [] ? [] : ['attributes' => $attributes]);
        }

        return ['ops' => $ops];
    }
}
