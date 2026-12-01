<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangeEmailRequest;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateUserDetailsRequest;
use App\Http\Requests\Profile\VerifyEmailChangeRequest;
use App\Http\Resources\UserResource;
use App\Services\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
    ) {}

    public function show(Request $request)
    {
        $user = $this->profileService->getUserProfile($request->user());

        if (!$user) {
            return Response::errorResponse(
                'User profile not found',
                null,
                ResponseStatus::HTTP_NOT_FOUND,
            );
        }

        return Response::successResponse(
            (new UserResource($user))->resolve(),
            'Profile retrieved successfully'
        );
    }

    public function update(UpdateUserDetailsRequest $request)
    {
        $user = $this->profileService->updateUserDetails(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new UserResource($user))->resolve(),
            'Profile updated successfully',
        );
    }

    public function requestEmailChange(ChangeEmailRequest $request)
    {
        $result = $this->profileService->requestEmailChange(
            $request->user(),
            $request->validated('email'),
        );

        return Response::successResponse(
            $result,
            'Verification code generated for the new email address',
        );
    }

    public function verifyEmailChange(VerifyEmailChangeRequest $request)
    {
        $user = $this->profileService->verifyEmailChange(
            $request->user(),
            $request->validated('verification_code'),
        );

        return Response::successResponse(
            (new UserResource($user))->resolve(),
            'Email changed successfully',
        );
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        $this->profileService->changePassword(
            $request->user(),
            $request->validated('password'),
        );

        return Response::successResponse(null, 'Password changed successfully');
    }
}
