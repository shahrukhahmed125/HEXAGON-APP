<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\User;

class AuthApiController extends Controller
{
    public function me(Request $request)
    {
        $user = Auth::user();
        
        return response()->json([
            'ok' => true,
            'data' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->getRoleNames()->first(),
                ] : null,
                'csrf' => csrf_token(),
                'business' => [
                    'name' => config('app.name', 'HEXAGON'),
                    'currency' => 'PKR',
                ],
                'push_key' => null,
                'today' => now()->format('Y-m-d'),
            ]
        ]);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $credentials = $request->only('phone', 'password');
        
        // Try to find user by phone or email
        $user = User::where('phone', $credentials['phone'])
                    ->orWhere('email', $credentials['phone'])
                    ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid credentials',
            ], 401);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->getRoleNames()->first(),
                ],
                'redirect' => $this->getRedirectUrl($user),
            ]
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Logged out successfully']
        ]);
    }

    public function setup(Request $request)
    {
        // First-time setup logic
        $validator = Validator::make($request->all(), [
            'admin_name' => 'required|string|max:255',
            'admin_phone' => 'required|string|unique:users,phone',
            'admin_email' => 'required|email|unique:users,email',
            'admin_password' => 'required|string|min:8|confirmed',
            'business_name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Create admin user
        $user = User::create([
            'name' => $request->admin_name,
            'phone' => $request->admin_phone,
            'email' => $request->admin_email,
            'password' => Hash::make($request->admin_password),
        ]);

        $user->assignRole('admin');

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => 'admin',
                ],
                'redirect' => '/admin/dashboard',
            ]
        ]);
    }

    public function profile(Request $request)
    {
        $user = Auth::user();
        
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'required|string|unique:users,phone,' . $user->id,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user->update($request->only('name', 'email', 'phone'));

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->getRoleNames()->first(),
                ],
            ]
        ]);
    }

    public function password(Request $request)
    {
        $user = Auth::user();
        
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'ok' => false,
                'error' => 'Current password is incorrect',
            ], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Password updated successfully']
        ]);
    }

    private function getRedirectUrl(User $user): string
    {
        $role = $user->getRoleNames()->first();
        
        return match($role) {
            'admin' => '/admin/dashboard',
            'customer' => '/customer/dashboard',
            'employee' => '/employee/dashboard',
            'supervisor' => '/supervisor/dashboard',
            default => '/',
        };
    }
}
