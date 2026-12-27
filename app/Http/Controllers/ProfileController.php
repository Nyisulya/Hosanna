<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\Department;

class ProfileController extends Controller
{
    /**
     * Display the authenticated user's profile
     */
    public function index()
    {
        $user = Auth::user();
        $member = $user->member;

        return view('profile.index', compact('user', 'member'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit()
    {
        $user = Auth::user();
        $member = $user->member;
        $departments = Department::all();

        return view('profile.edit', compact('user', 'member', 'departments'));
    }

    /**
     * Update the user's profile information
     */
    public function update(Request $request)
    {
        $user = Auth::user();
        $member = $user->member;

        $existingMemberByEmail = !$member && $request->filled('email')
            ? \App\Models\Member::withTrashed()->where('email', trim((string) $request->input('email')))->first()
            : null;

        // If an unlinked member with this email already exists, we will link it instead of failing uniqueness
        $ignoreMemberId = $member?->id;
        if (!$ignoreMemberId && $existingMemberByEmail && (empty($existingMemberByEmail->user_id) || $existingMemberByEmail->user_id === $user->id)) {
            $ignoreMemberId = $existingMemberByEmail->id;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id . ($ignoreMemberId ? '|unique:members,email,' . $ignoreMemberId : '|unique:members,email'),
            'phone' => 'nullable|string|max:20',
            'gender' => 'nullable|in:male,female,other',
            'date_of_birth' => 'nullable|date|before:today',
            'marital_status' => 'nullable|in:single,married,widowed,divorced',
            'wedding_date' => 'nullable|date|before_or_equal:today',
            'address' => 'nullable|string|max:500',
            'salvation_date' => 'nullable|date|before_or_equal:today',
            'baptism_date' => 'nullable|date|before_or_equal:today',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'profile_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'departments' => 'nullable|array',
            'departments.*' => 'exists:departments,id',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        // Enforce current name for non-administrators to prevent unauthorized name changes
        if (!$user->hasAnyRole(['super_admin', 'admin', 'pastor'])) {
            $validated['name'] = $user->name;
        }

        try {
            // Update user basic details
            $userData = [
                'name' => $validated['name'],
                'email' => $validated['email'],
            ];

            // Update password if entered
            if ($request->filled('password')) {
                $userData['password'] = \Illuminate\Support\Facades\Hash::make($request->password);
            }

            $user->update($userData);

            // Handle profile photo upload
            $photoPath = null;
            if ($request->hasFile('profile_photo')) {
                if ($member && $member->profile_photo) {
                    Storage::disk('public')->delete($member->profile_photo);
                }

                $photoPath = $request->file('profile_photo')->store('profile_photos', 'public');
            }

            // Build member payload safely without assuming optional keys exist in $validated
            $memberFields = [
                'full_name'               => $validated['name'],
                'email'                   => $validated['email'],
                'phone'                   => array_key_exists('phone', $validated) ? $validated['phone'] : ($member?->phone),
                'gender'                  => array_key_exists('gender', $validated) ? $validated['gender'] : ($member?->gender),
                'date_of_birth'           => array_key_exists('date_of_birth', $validated) ? $validated['date_of_birth'] : ($member?->date_of_birth),
                'marital_status'          => array_key_exists('marital_status', $validated) ? $validated['marital_status'] : ($member?->marital_status),
                'wedding_date'            => array_key_exists('wedding_date', $validated) ? $validated['wedding_date'] : ($member?->wedding_date),
                'address'                 => array_key_exists('address', $validated) ? $validated['address'] : ($member?->address),
                'salvation_date'          => array_key_exists('salvation_date', $validated) ? $validated['salvation_date'] : ($member?->salvation_date),
                'baptism_date'            => array_key_exists('baptism_date', $validated) ? $validated['baptism_date'] : ($member?->baptism_date),
                'emergency_contact_name'  => array_key_exists('emergency_contact_name', $validated) ? $validated['emergency_contact_name'] : ($member?->emergency_contact_name),
                'emergency_contact_phone' => array_key_exists('emergency_contact_phone', $validated) ? $validated['emergency_contact_phone'] : ($member?->emergency_contact_phone),
            ];

            if (!$member && $existingMemberByEmail && (empty($existingMemberByEmail->user_id) || $existingMemberByEmail->user_id === $user->id)) {
                if ($existingMemberByEmail->trashed()) {
                    $existingMemberByEmail->restore();
                }
                $member = $existingMemberByEmail;
                $memberFields['user_id'] = $user->id;
                $memberFields['status'] = $member->status ?: 'active';
                $memberFields['profile_photo'] = $photoPath ?? $member->profile_photo;
                $member->update($memberFields);
            } elseif (!$member) {
                $memberFields['user_id'] = $user->id;
                $memberFields['profile_photo'] = $photoPath;
                $memberFields['status'] = 'active';
                $member = \App\Models\Member::create($memberFields);
            } else {
                $memberFields['profile_photo'] = $photoPath ?? $member->profile_photo;
                $member->update($memberFields);
            }

            // Sync departments only when departments section was submitted
            if ($request->has('departments')) {
                $member->departments()->sync($validated['departments'] ?? []);
            } elseif ($request->has('departments_submitted')) {
                $member->departments()->detach();
            }

            return redirect()->route('profile.index')
                ->with('success', 'Profile updated successfully!');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Profile update failed: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return back()
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('error', 'Samahani, imeshindikana kuhifadhi taarifa za wasifu. Tafadhali jaribu tena.');
        }
    }
    
    /**
     * Download member QR code
     */
    public function downloadQr()
    {
        $user = Auth::user();
        $member = $user->member;
        
        if (!$member) {
            return redirect()->route('profile.index')
                ->with('error', 'No member profile found.');
        }
        
        // Generate QR code as SVG (no imagick extension required)
        $qrCode = \SimpleSoftwareIO\QrCode\Facades\QrCode::size(400)
            ->margin(2)
            ->generate($member->qr_code_content);
        
        // Return as download
        return response($qrCode)
            ->header('Content-Type', 'image/svg+xml')
            ->header('Content-Disposition', 'attachment; filename="my-qr-code-' . $member->member_number . '.svg"');
    }

    /**
     * Show dedicated change password form
     */
    public function showChangePasswordForm()
    {
        return view('profile.change-password');
    }

    /**
     * Securely update user password verify current password first
     */
    public function changePassword(Request $request)
    {
        $user = Auth::user();
        
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed|different:current_password',
        ], [
            'password.different' => 'Nenosiri jipya lazima liwe tofauti na nenosiri la sasa.',
            'password.confirmed' => 'Nenosiri jipya halifanani na thibitisho la nenosiri.',
            'password.min' => 'Nenosiri jipya lazima liwe na angalau herufi 8.'
        ]);

        if (!\Illuminate\Support\Facades\Hash::check($request->current_password, $user->password)) {
            return back()->with('error', 'Nenosiri la sasa (la zamani) si sahihi.');
        }

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
        ]);

        return back()->with('success', 'Nenosiri lako limebadilishwa kwa mafanikio!');
    }
}
