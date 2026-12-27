<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Public (guest) self-registration.
 *
 * Allows ordinary people to submit their basic details without logging in.
 * Records are stored directly in the `members` table with a "pending" status
 * so that administrators can review and approve them later.
 */
class PublicRegistrationController extends Controller
{
    /**
     * Show the short public registration form.
     */
    public function showForm(): View
    {
        return view('public.register');
    }

    /**
     * Store the submitted basic details directly into the members table.
     */
    public function store(Request $request): RedirectResponse
    {
        // Simple honeypot: real users never fill this hidden field.
        if ($request->filled('website')) {
            return redirect()->route('public.register.success');
        }

        // Normalize whitespace before validation
        $request->merge([
            'full_name' => is_string($request->input('full_name')) ? trim($request->input('full_name')) : $request->input('full_name'),
            'phone'     => is_string($request->input('phone')) ? trim($request->input('phone')) : $request->input('phone'),
            'email'     => is_string($request->input('email')) && trim($request->input('email')) !== '' ? strtolower(trim($request->input('email'))) : null,
            'address'   => is_string($request->input('address')) ? trim($request->input('address')) : $request->input('address'),
        ]);

        // Prevent duplicate creation if user tapped Submit twice or pressed Back and resubmitted
        $recentDuplicate = Member::where('full_name', $request->input('full_name'))
            ->where('phone', $request->input('phone'))
            ->where('created_at', '>=', now()->subMinutes(5))
            ->first();

        if ($recentDuplicate) {
            return redirect()->route('public.register.success');
        }

        $data = $request->validate([
            'full_name'      => ['required', 'string', 'max:255'],
            'phone'          => ['required', 'string', 'max:20'],
            'email'          => ['nullable', 'email', 'max:255', 'unique:users,email', 'unique:members,email'],
            'gender'         => ['nullable', 'in:male,female,other'],
            'date_of_birth'  => ['nullable', 'date', 'before:today'],
            'marital_status' => ['nullable', 'in:single,married,widowed,divorced'],
            'address'        => ['nullable', 'string', 'max:500'],
        ], [
            'full_name.required'   => 'Tafadhali ingiza jina lako kamili.',
            'phone.required'       => 'Tafadhali ingiza namba yako ya simu.',
            'email.email'          => 'Barua pepe uliyoingiza si sahihi.',
            'email.unique'         => 'Barua pepe hii tayari inatumika na mtumiaji mwingine.',
            'date_of_birth.before' => 'Tarehe ya kuzaliwa haiwezi kuwa ya baadaye.',
        ]);

        // members.email is required and unique, so generate one when missing
        if (empty($data['email'])) {
            $data['email'] = $this->generateUniqueEmail($data['full_name']);
        }

        $plainPassword = 'password123';

        try {
            [$user, $member] = DB::transaction(function () use ($data, $plainPassword) {
                // Ensure the default member role exists so assignRole never throws 500
                Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);

                User::$createMemberProfile = false;
                try {
                    $user = User::create([
                        'name'     => $data['full_name'],
                        'email'    => $data['email'],
                        'password' => Hash::make($plainPassword),
                    ]);
                } finally {
                    User::$createMemberProfile = true;
                }

                $user->assignRole('member');

                $data['user_id']           = $user->id;
                $data['status']            = 'active';
                $data['registration_type'] = 'Mshiriki Rasmi';

                $member = Member::create($data);

                return [$user, $member];
            });
        } catch (\Throwable $e) {
            Log::error('Public registration failed: ' . $e->getMessage(), [
                'exception' => $e,
                'full_name' => $data['full_name'] ?? null,
                'phone'     => $data['phone'] ?? null,
                'email'     => $data['email'] ?? null,
            ]);

            return redirect()->route('public.register')
                ->withInput($request->except(['_token', 'website']))
                ->withErrors(['general' => 'Samahani, tatizo la muda limetokea wakati wa kuhifadhi taarifa zako. Tafadhali jaribu tena.']);
        }

        // Send Welcome SMS asynchronously after response so slow/failing SMS API never causes 500 or timeout
        if (!empty($member->phone)) {
            $phone    = $member->phone;
            $fullName = $member->full_name;
            $email    = $user->email;

            app()->terminating(function () use ($phone, $fullName, $email, $plainPassword) {
                try {
                    SmsService::sendRegistrationWelcome($phone, $fullName, $email, $plainPassword);
                } catch (\Throwable $e) {
                    Log::error('Welcome SMS failed after public registration: ' . $e->getMessage());
                }
            });
        }

        return redirect()->route('public.register.success');
    }

    /**
     * Thank-you page shown after a successful submission.
     */
    public function success(): View
    {
        return view('public.register-success');
    }

    /**
     * Build a unique placeholder email for members who did not provide one.
     */
    protected function generateUniqueEmail(string $fullName): string
    {
        $base = Str::slug($fullName, '.');
        if (empty($base)) {
            $base = 'mshiriki';
        }

        do {
            $candidate = $base . random_int(1000, 99999) . '@hosannachurch.org';
        } while (
            Member::withTrashed()->where('email', $candidate)->exists()
            || User::where('email', $candidate)->exists()
        );

        return $candidate;
    }
}
