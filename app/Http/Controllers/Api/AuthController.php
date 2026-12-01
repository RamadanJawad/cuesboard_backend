<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgetPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\VerifyRequest;
use App\Http\Requests\Auth\VerifyForgetPasswordRequest;
use App\Http\Resources\RegisterResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function login(LoginRequest $request)
    {
        $result = $this->authService->login($request->validated());

        if ($result === null) {
            return Response::errorResponse(
                'Invalid email or password',
                null,
                ResponseStatus::HTTP_UNAUTHORIZED,
            );
        }

        if ($result['requires_verification'] ?? false) {
            return Response::errorResponse(
                'Email verification required',
                ['requires_verification' => true],
                ResponseStatus::HTTP_FORBIDDEN,
            );
        }

        return Response::successResponse(
            [
                'user' => (new UserResource($result['user']))->resolve(),
                'token' => $result['token'],
                'token_type' => 'Bearer',
            ],
            'Login successful',
        );
    }

    public function forgetPassword(ForgetPasswordRequest $request)
    {
        $this->authService->forgetPassword($request->validated());

        return Response::successResponse(
            null,
            'If the account exists, a password reset code will be sent.',
        );
    }

    public function verifyForgetPassword(VerifyForgetPasswordRequest $request)
    {
        $this->authService->verifyForgetPassword($request->validated());

        return Response::successResponse(null, 'Password reset successfully');
    }

    public function register(RegisterRequest $request)
    {
        $user = $this->authService->register($request->validated());

        return Response::successResponse(
            (new RegisterResource($user))->resolve(),
            'User registered successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function verify(VerifyRequest $request)
    {
        $result = $this->authService->verify($request->validated());

        return Response::successResponse(
            [
                'user' => (new UserResource($result['user']))->resolve(),
                'token' => $result['token'],
                'token_type' => 'Bearer',
            ],
            'Email verified successfully',
        );
    }

    public function logout(Request $request)
    {
        $this->authService->logout($request->user());

        return Response::successResponse(null, 'Logout successful');
    }
}
