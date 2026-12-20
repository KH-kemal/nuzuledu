<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class IdentityInput
{
    public static function password(): array
    {
        return [...self::credential(), 'min:12', 'confirmed'];
    }

    public static function credential(): array
    {
        return ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                $fail('Gunakan password hingga 72 byte tanpa karakter nul.');
            }
        }];
    }

    public static function only(Request $request, array $fields): void
    {
        $unexpected = array_diff(array_keys($request->all()), $fields);

        if ($unexpected !== []) {
            throw ValidationException::withMessages(array_fill_keys($unexpected, 'Isian ini tidak dapat diubah.'));
        }
    }
}
