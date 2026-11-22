<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function login(array $credentials): array
    {
        $login = $credentials['login'] ?? null;
        $password = $credentials['password'] ?? null;

        if (!$login || !$password) {
            throw ValidationException::withMessages([
                'login' => ['Please provide your mobile number and password.'],
            ]);
        }

        // Find user by phone or email
        $user = User::where('phone', $login)
            ->orWhere('email', $login)
            ->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'login' => ['No account found with this mobile number or email.'],
            ]);
        }

        if (!Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Incorrect password.'],
            ]);
        }

        if ($user->status === 'disabled') {
            throw ValidationException::withMessages([
                'login' => ['This account has been disabled. Contact support.'],
            ]);
        }

        Auth::login($user);

        return [
            'user' => $user,
            'redirect' => $this->getRedirectRoute($user),
        ];
    }

    public function logout(): void
    {
        Auth::logout();
    }

    public function getRedirectRoute(User $user): string
    {
        if ($user->hasRole('admin')) {
            return 'admin.dashboard';
        }

        if ($user->hasRole('customer')) {
            return 'customer.dashboard';
        }

        if ($user->hasRole('supervisor')) {
            return 'supervisor.dashboard';
        }

        if ($user->hasRole('employee')) {
            return 'employee.dashboard';
        }

        return 'login';
    }

    public function getCurrentUser(): ?User
    {
        return Auth::user();
    }

    public function isAuthenticated(): bool
    {
        return Auth::check();
    }
}
