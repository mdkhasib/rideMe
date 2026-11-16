<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\RequestOtp;
use App\Actions\Auth\VerifyOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function requestOtp(RequestOtpRequest $request, RequestOtp $action): JsonResponse
    {
        $code = $action->handle($request->validated('phone'), $request->ip());

        $response = [
            'message' => __('A verification code has been sent.'),
            'expires_in' => (int) config('rideme.otp.ttl_minutes') * 60,
        ];

        // Development aid only; never in production whatever the setting says.
        if (config('rideme.otp.expose_code') && ! app()->isProduction()) {
            $response['debug_code'] = $code;
        }

        return response()->json($response);
    }

    public function verifyOtp(VerifyOtpRequest $request, VerifyOtp $action): JsonResponse
    {
        $result = $action->handle(
            $request->validated('phone'),
            $request->validated('code'),
            $request->validated('device_name'),
        );

        return response()->json([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'is_new_user' => $result['is_new'],
            'user' => new UserResource($result['user']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('Signed out.')]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(['message' => __('Signed out of all devices.')]);
    }
}
