<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Settings\UpdateInstituteProfileRequest;
use App\Http\Requests\Settings\UploadLogoRequest;
use App\Http\Resources\InstituteProfileResource;
use App\Services\Settings\InstituteProfileService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class InstituteProfileController extends Controller
{
    public function __construct(private readonly InstituteProfileService $profiles) {}

    /** Every signed-in user reads the profile: the app shell shows the institute's name and logo. */
    public function show(): JsonResponse
    {
        return $this->respond(new InstituteProfileResource($this->profiles->current()));
    }

    /** The logo image for every signed-in user; 204 when the institute has none. */
    public function logo(): Response
    {
        return $this->profiles->logoResponse($this->profiles->current()) ?? response()->noContent();
    }

    public function update(UpdateInstituteProfileRequest $request): JsonResponse
    {
        return $this->respond(new InstituteProfileResource($this->profiles->update($request->validated())));
    }

    public function uploadLogo(UploadLogoRequest $request): JsonResponse
    {
        return $this->respond(new InstituteProfileResource($this->profiles->replaceLogo($request->file('logo'))));
    }
}
