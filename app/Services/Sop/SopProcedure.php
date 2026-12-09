<?php

namespace App\Services\Sop;

use Illuminate\Support\Str;

final class SopProcedure
{
    private const INLINE_FORMATS = ['bold', 'italic', 'underline'];

    /**
     * @param  array<array-key, mixed>  $document
     * @return array<array-key, mixed>
     */
    public static function trimDocument(array $document): array
    {
        $document = array_map(fn (mixed $value): mixed => is_string($value) ? Str::trim($value) : $value, $document);

        if (is_array($document['procedure'] ?? null)) {
            $document['procedure'] = self::trimEdges($document['procedure']);
        } elseif (isset($document['ops'])) {
            $document = self::trimEdges($document);
        }

        return $document;
    }

    /**
     * @param  array<array-key, mixed>  $procedure
     * @return array<array-key, mixed>
     */
    public static function trimEdges(array $procedure): array
    {
        $ops = $procedure['ops'] ?? null;
        if (! is_array($ops) || ! array_is_list($ops)
            || ! array_all($ops, fn (mixed $op): bool => is_array($op) && is_string($op['insert'] ?? null))) {
            return $procedure;
        }

        // Quill stores line breaks and list markers in newline operations.
        $keys = array_keys($ops);
        foreach ([false, true] as $fromEnd) {
            foreach ($fromEnd ? array_reverse($keys) : $keys as $key) {
                $text = $ops[$key]['insert'];
                $trimmed = $fromEnd ? Str::rtrim($text) : Str::ltrim($text);
                $paddingLength = strlen($text) - strlen($trimmed);
                $padding = $fromEnd ? substr($text, strlen($trimmed)) : substr($text, 0, $paddingLength);
                $lineBreaks = preg_replace('/[^\r\n]/', '', $padding);
                $ops[$key]['insert'] = $fromEnd ? $trimmed.$lineBreaks : $lineBreaks.$trimmed;

                if ($trimmed !== '') {
                    break;
                }
            }
        }
        $procedure['ops'] = $ops;

        return $procedure;
    }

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
