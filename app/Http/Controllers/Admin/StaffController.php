<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            'staff' => User::whereIn('role', [User::STAFF, User::MANAGER])->orderBy('role')->orderBy('name')->paginate(15),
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
            'role' => ['required', Rule::in([User::STAFF, User::MANAGER])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        User::create($data);

        return redirect()->route('admin.staff.index')->with('status', 'Staff account created.');
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, [User::STAFF, User::MANAGER], true), 404);

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('status', $user->is_active ? 'Staff account activated.' : 'Staff account deactivated.');
    }
}
