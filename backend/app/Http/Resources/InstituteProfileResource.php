<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\InstituteProfile;
use App\Services\Settings\InstituteProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InstituteProfile
 */
final class InstituteProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'currency_code' => $this->currency_code,
            'logo_url' => app(InstituteProfileService::class)->logoUrl($this->resource),
            'is_configured' => $this->exists,
            // The institute's clock: the frontend shows and enters every time in it, as the server writes notifications.
            'time_zone' => (string) config('institute.timezone', 'UTC'),
        ];
    }
}
