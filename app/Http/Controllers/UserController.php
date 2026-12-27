<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', User::class);
        $users = User::with(['roles', 'member'])->orderBy('created_at', 'desc')->paginate(15);
        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        $this->authorize('create', User::class);
        $roles = Role::all();
        $members = Member::with('user.roles')
            ->orderBy('full_name')
            ->get(['id', 'user_id', 'full_name', 'email', 'member_number']);
        return view('users.create', compact('roles', 'members'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $request->validate([
            'member_id' => 'required|exists:members,id',
        ]);

        $member = Member::with('user')->findOrFail($request->input('member_id'));
        $existingUser = $member->user;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'email' => $existingUser
                ? 'required|email|unique:users,email,' . $existingUser->id
                : 'required|email|unique:users,email',
            'password' => $existingUser
                ? 'nullable|string|min:8|confirmed'
                : 'required|string|min:8|confirmed',
            'role' => 'required|exists:roles,name',
        ]);

        if ($existingUser) {
            $updateData = [
                'name' => $member->full_name,
                'email' => $validated['email'],
            ];
            if ($request->filled('password')) {
                $updateData['password'] = bcrypt($validated['password']);
            }
            $existingUser->update($updateData);
            $existingUser->syncRoles([$validated['role']]);

            return redirect()->route('users.index')
                ->with('status', 'User account updated and role assigned successfully');
        }

        // The member profile already exists, so skip auto-creating one
        User::$createMemberProfile = false;
        try {
            $user = User::create([
                'name' => $member->full_name,
                'email' => $validated['email'],
                'password' => bcrypt($validated['password']),
            ]);
        } finally {
            User::$createMemberProfile = true;
        }

        $member->update(['user_id' => $user->id]);

        $user->assignRole($validated['role']);

        return redirect()->route('users.index')
            ->with('status', 'User created successfully');
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);
        return view('users.show', compact('user'));
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);
        $roles = Role::all();
        return view('users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:8|confirmed',
            'role' => 'required|exists:roles,name',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($request->filled('password')) {
            $user->update(['password' => bcrypt($validated['password'])]);
        }

        $user->syncRoles([$validated['role']]);

        return redirect()->route('users.index')
            ->with('status', 'User updated successfully');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        // Prevent deleting yourself
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account');
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('status', 'User deleted successfully');
    }
}
