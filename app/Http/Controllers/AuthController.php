<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validate->errors(),
            ], 400);
        }

        $credentials = $request->only('email', 'password');

        /**
         * @var User|null $user
         */
        $user = Auth::getProvider()->retrieveByCredentials($credentials);
        if (!$user?->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => 'unauthorized',
            ], 401);
        }
        $user->token_version++;
        $user->save();

        //$token = auth()->guard('api')->attempt();
        $token = Auth::attempt($credentials);
        if (!$token) {
            return response()->json([
                'status' => 'error',
                'message' => 'unauthorized',
            ], 401);
        }

        return response()->json([
            'status' => 'success',
            'user' => $user,
            'authorization' => [
                'token' => $token,
                'type' => 'bearer',
            ]
        ]);
    }

    public function logout(): JsonResponse
    {
        Auth::logout();
        return response()->json([
            'status' => 'success',
            'message' => 'bye!',
        ]);
    }

    public function refresh(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'user' => Auth::user(),
            'authorization' => [
                'token' => Auth::guard('api')->refresh(),
                'type' => 'bearer',
            ]
        ]);
    }

    public function forgot(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'email' => 'required|string|email', 
        ]);

        if ($validate->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validate->errors(),
            ], 400);
        }

        try {
            $status = Password::sendResetLink(
                $request->only('email'),
            );

            switch ($status) {
                case Password::ResetLinkSent:
                    return response()->json([
                        'status' => 'success',
                        'message' => trans($status),
                    ], 200);
                default:
                    return response()->json([
                        'status' => 'error',
                        'message' => trans($status),
                    ], 400);
            }
        } catch (\Exception $ex) {
            return response()->json([
                'status' => 'error',
                'message' => config('app.env') === 'local' ? $ex->getMessage() : 'unknown error'
            ], 500);
        }
    }

    /*public function recover(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'old_password' => 'string|required',
            'new_password' => 'string|required|min:8',
            'confirm_password' => 'string|required|same:new_password',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validate->errors(),
            ]);
        }

        try {
            if (!Hash::check(request('old_password'), Auth::user()->password)) {
                return request()->json([
                    'status' => 'error',
                    'message' => 
                ])
            }
        }
    }*/
}
