<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfficerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        return view('admin.staff.index', [
            'staff' => User::whereIn('role', User::TEAM_ROLES)->orderBy('role')->orderBy('name')->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.staff.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::in(User::TEAM_ROLES)],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        User::create($data);

        return redirect()->route('admin.staff.index')->with('status', 'Staff account created.');
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::TEAM_ROLES, true), 404);

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('status', $user->is_active ? 'Staff account activated.' : 'Staff account deactivated.');
    }

    /** Employee details, target and commission rates for an Acquiring Officer. */
    public function officerProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::OFFICER, 404);
        $profile = OfficerProfile::for($user);

        $profile->update($request->validate([
            'employee_id' => ['required', 'string', 'max:20', Rule::unique('officer_profiles', 'employee_id')->ignore($profile->id)],
            'branch' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:60'],
            'monthly_target' => ['required', 'integer', 'min:0', 'max:10000'],
            'commission_per_approval' => ['required', 'numeric', 'min:0', 'max:100000'],
            'commission_per_qr' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]));

        return back()->with('status', 'Officer profile saved.');
    }
}
