<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;

/** JSON-Body der Editor-/Pool-Endpunkte lesen (contracts/editor-api.md). */
final class JsonBody
{
    /** @return array<mixed>|Response dekodiertes Objekt oder fertige Fehlerantwort (413/400) */
    public static function parse(Request $request): array|Response
    {
        if (strlen($request->body) > Request::MAX_BODY) {
            return Response::json(['error' => 'too_large'], 413);
        }
        try {
            $data = json_decode($request->body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return Response::json(['error' => 'invalid_json'], 400);
        }
        return is_array($data) ? $data : Response::json(['error' => 'invalid_json'], 400);
    }

    /** Striktes Base64 → Bytes; null bei ungültiger Eingabe. */
    public static function base64(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $bytes = base64_decode($value, true);
        return $bytes === false ? null : $bytes;
    }
}
