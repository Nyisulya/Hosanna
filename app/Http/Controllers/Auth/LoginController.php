<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        // Support both 'login' and legacy 'email' field names
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email') ?? ''));
        $request->merge(['login' => $loginInput]);

        $request->validate([
            'login'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'login.required'    => 'Tafadhali ingiza namba yako ya simu, jina, au barua pepe.',
            'password.required' => 'Tafadhali ingiza nenosiri lako.',
        ]);

        $password = (string) $request->input('password');
        $remember = $request->boolean('remember');

        $matchedUsers = collect();

        // 1. Login by Email
        if (str_contains($loginInput, '@')) {
            $user = User::whereRaw('LOWER(email) = ?', [strtolower($loginInput)])->first();
            if ($user && Hash::check($password, $user->password)) {
                $matchedUsers->push($user);
            }
        } else {
            // 2. Login by Phone Number (matches 0712..., +255712..., 255712..., 712..., with or without spaces/dashes)
            $digitsOnly = preg_replace('/[^0-9]/', '', $loginInput);
            if (strlen($digitsOnly) >= 9 && preg_match('/^[0-9+\-\s()]+$/', $loginInput)) {
                $lastNine = substr($digitsOnly, -9);

                $members = Member::whereNotNull('user_id')
                    ->whereNotNull('phone')
                    ->with('user')
                    ->get()
                    ->filter(function ($member) use ($lastNine, $digitsOnly) {
                        $storedDigits = preg_replace('/[^0-9]/', '', (string) $member->phone);
                        if ($storedDigits === '') {
                            return false;
                        }
                        return $storedDigits === $digitsOnly
                            || (strlen($storedDigits) >= 9 && substr($storedDigits, -9) === $lastNine);
                    });

                foreach ($members as $member) {
                    if ($member->user && Hash::check($password, $member->user->password)) {
                        $matchedUsers->push($member->user);
                    }
                }
            }

            // 3. Login by Full Name or First Name (fallback if not matched by phone)
            if ($matchedUsers->isEmpty()) {
                $lowerName = strtolower($loginInput);
                $candidates = User::whereRaw('LOWER(name) = ?', [$lowerName])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$lowerName . ' %'])
                    ->get();

                foreach ($candidates as $candidate) {
                    if (Hash::check($password, $candidate->password)) {
                        $matchedUsers->push($candidate);
                    }
                }
            }
        }

        $matchedUsers = $matchedUsers->unique('id')->values();

        if ($matchedUsers->count() > 1) {
            return back()->withErrors([
                'login' => 'Kuna watumiaji zaidi ya mmoja wenye jina hili. Tafadhali ingia kwa kutumia namba yako ya simu.',
            ])->onlyInput('login');
        }

        if ($matchedUsers->count() === 1) {
            $user = $matchedUsers->first();
            Auth::login($user, $remember);

            $request->session()->regenerate();
            $request->session()->put('locale', 'sw');
            app()->setLocale('sw');

            // Role-based redirects
            if ($user->hasRole('accountant') && !$user->hasAnyRole(['super_admin', 'admin', 'pastor'])) {
                return redirect()->route('financial.dashboard');
            }

            if (!$user->hasAnyRole(['super_admin', 'admin', 'pastor', 'secretary'])) {
                return redirect()->route('profile.index');
            }

            return redirect()->intended('dashboard');
        }

        return back()->withErrors([
            'login' => 'Taarifa za kuingia (namba ya simu/jina/email au nenosiri) si sahihi.',
        ])->onlyInput('login');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', 'sw');
        app()->setLocale('sw');

        return redirect('/');
    }
}
