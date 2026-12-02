<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthApiController extends Controller
{
    public function me(Request $request)
    {
        $user = Auth::user();

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => $user ? $this->publicUser($user) : null,
                'csrf' => csrf_token(),
                'business' => $this->businessBlock(),
                'push_key' => config('services.vapid.public'),
                'today' => now()->toDateString(),
                'now' => now()->toDateTimeString(),
            ]
        ]);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login' => 'required|string|max:160',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $login = trim((string) $request->input('login'));
        $password = (string) $request->input('password');

        $user = $this->findUser($login);

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json([
                'ok' => false,
                'error' => 'That mobile number or password is not right. Check both and try again.',
                'field' => 'password',
            ], 422);
        }

        if ($user->status === 'disabled') {
            return response()->json([
                'ok' => false,
                'error' => 'This account is switched off. Message HEXAGON support to turn it back on.',
                'field' => 'login',
            ], 403);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => $this->publicUser($user),
                'csrf' => csrf_token(),
                'home' => $this->homeFor($user),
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
            'data' => ['signed_out' => true]
        ]);
    }

    /** First-time setup: mobile number + 6-digit code + a new password. Also used for password resets. */
    public function setup(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|max:40',
            'code' => 'required|string|max:12',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $phone = trim((string) $request->input('phone'));
        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        $password = (string) $request->input('password');

        if (strlen($code) !== 6) {
            return response()->json([
                'ok' => false,
                'error' => 'Enter the 6-digit setup code.',
                'field' => 'code',
            ], 422);
        }

        if (mb_strlen($password) < 8) {
            return response()->json([
                'ok' => false,
                'error' => 'Use at least 8 characters for your password.',
                'field' => 'password',
            ], 422);
        }

        $user = $this->findUser($phone);

        if (!$user || !$user->setup_code || !Hash::check($code, $user->setup_code)) {
            return response()->json([
                'ok' => false,
                'error' => 'That code doesn\'t match this mobile number. Check the message from HEXAGON and try again.',
                'field' => 'code',
            ], 422);
        }

        if ($user->setup_expires && $user->setup_expires->isPast()) {
            return response()->json([
                'ok' => false,
                'error' => 'This setup code has expired. Ask HEXAGON for a new one.',
                'field' => 'code',
            ], 422);
        }

        if ($user->status === 'disabled') {
            return response()->json([
                'ok' => false,
                'error' => 'This account is switched off. Message HEXAGON support to turn it back on.',
                'field' => 'phone',
            ], 403);
        }

        $user->forceFill([
            'password' => Hash::make($password),
            'setup_code' => null,
            'setup_pin' => null,
            'setup_expires' => null,
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'data' => [
                'user' => $this->publicUser($user->fresh()),
                'csrf' => csrf_token(),
                'home' => $this->homeFor($user),
            ]
        ]);
    }

    public function profile(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:80',
            'email' => 'nullable|email|max:160|unique:users,email,' . $user->id,
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $email = trim((string) $request->input('email'));

        if ($email !== '' && User::whereRaw('LOWER(email) = ?', [strtolower($email)])->where('id', '!=', $user->id)->exists()) {
            return response()->json([
                'ok' => false,
                'error' => 'Another account already uses this email.',
                'field' => 'email',
            ], 422);
        }

        $user->update([
            'name' => trim((string) $request->input('name')),
            'email' => $email !== '' ? $email : null,
        ]);

        return response()->json([
            'ok' => true,
            'data' => ['user' => $this->publicUser($user->fresh())]
        ]);
    }

    public function password(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'current' => 'required|string',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (!Hash::check((string) $request->input('current'), $user->password)) {
            return response()->json([
                'ok' => false,
                'error' => 'Your current password is not right.',
                'field' => 'current',
            ], 422);
        }

        $user->update(['password' => Hash::make((string) $request->input('password'))]);

        return response()->json([
            'ok' => true,
            'data' => ['changed' => true]
        ]);
    }

    private function publicUser(User $user): array
    {
        $name = trim((string) $user->name);

        return [
            'id' => (int) $user->id,
            'role' => $user->getRoleNames()->first(),
            'name' => $name,
            'first' => explode(' ', $name)[0] ?? $name,
            'phone' => $user->phone,
            'phone_local' => $this->phoneLocal($user->phone),
            'email' => $user->email,
        ];
    }

    private function homeFor(User $user): string
    {
        return '/' . ($user->getRoleNames()->first() ?: 'admin') . '/dashboard';
    }

    /** Find a user by email or phone, tolerating 03XX-XXXXXXX / 03XXXXXXXXX / 92XXXXXXXXXX formats. */
    private function findUser(string $login): ?User
    {
        $login = trim($login);
        if ($login === '') {
            return null;
        }
        if (str_contains($login, '@')) {
            return User::whereRaw('LOWER(email) = ?', [strtolower($login)])->first();
        }
        $digits = preg_replace('/\D/', '', $login);
        if ($digits === '') {
            return null;
        }
        $candidates = array_unique([$login, $digits]);
        $norm = $this->normPhone($digits);
        if (preg_match('/^92\d{10}$/', $norm)) {
            $local = '0' . substr($norm, 2);
            $candidates[] = $norm;
            $candidates[] = $local;
            $candidates[] = substr($local, 0, 4) . '-' . substr($local, 4);
        }
        return User::whereIn('phone', $candidates)->first();
    }

    /** Normalise Pakistani mobile digits to 92XXXXXXXXXX, like the original app. */
    private function normPhone(string $digits): string
    {
        if (strlen($digits) === 11 && $digits[0] === '0') {
            return '92' . substr($digits, 1);
        }
        if (strlen($digits) === 10 && $digits[0] === '3') {
            return '92' . $digits;
        }
        if (str_starts_with($digits, '0092')) {
            return substr($digits, 2);
        }
        return $digits;
    }

    private function phoneLocal(?string $phone): string
    {
        if (!$phone) {
            return '';
        }
        $digits = preg_replace('/\D/', '', $phone);
        $norm = $this->normPhone($digits);
        if (preg_match('/^92(\d{3})(\d{7})$/', $norm, $m)) {
            return '0' . $m[1] . '-' . $m[2];
        }
        return '+' . $digits;
    }

    private function businessBlock(): array
    {
        $settings = DB::table('settings')->pluck('value', 'key');

        return [
            'name' => $settings->get('business_name') ?: 'HEXAGON',
            'phone' => $settings->get('business_phone', ''),
            'whatsapp' => $settings->get('whatsapp', ''),
            'support_hours' => $settings->get('support_hours', ''),
            'website' => $settings->get('website', ''),
        ];
    }

    private function validationError($validator)
    {
        $errors = $validator->errors();
        $firstField = $errors->keys()[0] ?? null;
        $firstMessage = $firstField ? $errors->first($firstField) : 'Please check the form and try again.';

        return response()->json([
            'ok' => false,
            'error' => $firstMessage,
            'field' => $firstField,
            'errors' => $errors,
        ], 422);
    }
}
