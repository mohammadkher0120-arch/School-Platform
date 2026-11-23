<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;

class StoreUserRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255', 'regex:/\S/u'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', $this->uniqueEmail()],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:4096', 'not_regex:/\x00/'],
            'roles' => ['bail', 'sometimes', 'array', 'list'],
            'roles.*' => ['bail', 'required', 'string', 'distinct:strict', 'exists:roles,name'],
        ];
    }

    /**
     * Addresses are unique regardless of letter case, matching the database index.
     */
    protected function uniqueEmail(?int $ignoreUserId = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($ignoreUserId): void {
            $taken = User::query()->whereRaw('lower(email) = ?', [Str::lower((string) $value)])
                ->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))->exists();
            if ($taken) {
                $fail('The email has already been taken.');
            }
        };
    }
}
