<?php

namespace App\Services\Assessment;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Preserve score number lexemes and reject duplicate JSON keys before PHP loses them. */
final class AssessmentJson
{
    public function payload(Request $request): array
    {
        $payload = $request->all();
        if (! $request->isJson()) {
            return $payload;
        }
        $raw = $request->getContent();
        try {
            json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['score' => 'JSON tidak valid.']);
        }
        $pattern = <<<'REGEX'
~"(?:[^"\\]|\\.)*"|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?|true|false|null|[{}\[\],:]~s
REGEX;
        preg_match_all($pattern, $raw, $matches);
        $position = 0;
        $parsed = $this->value($matches[0], $position);
        if (! $parsed instanceof \stdClass) {
            throw ValidationException::withMessages(['score' => 'Payload wajib berupa objek.']);
        }
        if (property_exists($parsed, 'score')) {
            $payload['score'] = $parsed->score instanceof \stdClass ? (array) $parsed->score : $parsed->score;
        }

        return $payload;
    }

    private function value(array $tokens, int &$position): mixed
    {
        $token = $tokens[$position++];
        if ($token === '{') {
            $object = new \stdClass;
            $seen = [];
            if ($tokens[$position] !== '}') {
                do {
                    $key = json_decode($tokens[$position++], true, 64, JSON_THROW_ON_ERROR);
                    if (array_key_exists($key, $seen)) {
                        throw ValidationException::withMessages(['score' => 'Key JSON duplikat tidak diizinkan.']);
                    }
                    $seen[$key] = true;
                    $position++; // colon; syntax already validated by json_decode.
                    $object->{$key} = $this->value($tokens, $position);
                } while ($tokens[$position++] === ',');
            } else {
                $position++;
            }

            return $object;
        }
        if ($token === '[') {
            $items = [];
            if ($tokens[$position] !== ']') {
                do {
                    $items[] = $this->value($tokens, $position);
                } while ($tokens[$position++] === ',');
            } else {
                $position++;
            }

            return $items;
        }
        if ($token[0] === '"' || in_array($token, ['true', 'false', 'null'], true)) {
            return json_decode($token, true, 64, JSON_THROW_ON_ERROR);
        }

        return $token; // decimal precision/exponent is validated without float coercion.
    }
}
