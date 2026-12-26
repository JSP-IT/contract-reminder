<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Oidc\Settings;
use App\Suite\SuiteLanguage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', ['users' => User::query()->orderBy('name')->get()]);
    }

    public function create(): View
    {
        // Without password sign-in, people are added at the single sign-on provider.
        abort_unless(Settings::localLogin(), 404);

        return view('admin.users.form', ['user' => new User(['role' => UserRole::Editor, 'locale' => app()->getLocale(), 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Settings::localLogin(), 404);
        $data = $this->validated($request);
        $data['password'] = $request->validate(['password' => ['required', 'string', Password::defaults()]])['password'];
        User::query()->create($data);

        return redirect()->route('users.index')->with('status', __('admin.users.created'));
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user, SuiteLanguage $suite): RedirectResponse
    {
        $data = $this->validated($request, $user);
        // Without password sign-in, passwords are managed at the single sign-on provider.
        $newPassword = Settings::localLogin()
            ? $request->validate(['password' => ['nullable', 'string', Password::defaults()]])['password'] ?? null
            : null;

        if ($user->is($request->user()) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('admin.users.cannot_deactivate_self')]);
        }

        DB::transaction(function () use ($user, $data, $newPassword) {
            $user->fill($data);
            if ($newPassword !== null) {
                // A new password ends the user's other sessions (auth.session middleware) and lifts a lockout.
                $user->password = $newPassword;
                $user->forceFill(['failed_logins' => 0, 'locked_until' => null]);
            }
            $user->save();

            // The admin rows are locked and counted here, because PostgreSQL cannot lock an aggregate query. Roles that
            // come from single sign-on are not checked: the provider decides them.
            $activeAdmins = count(User::query()->where('role', UserRole::Admin->value)->where('is_active', true)->lockForUpdate()->pluck('id')->all());
            if ($activeAdmins === 0) {
                throw ValidationException::withMessages(['role' => __('admin.users.last_admin')]);
            }
        });

        // Only the administrator's own language is also theirs in the suite, never another person's.
        if ($user->is($request->user()) && $user->wasChanged('locale')) {
            $request->session()->put('locale', $user->locale);
            $suite->tell($request, $user->locale);
        }

        return redirect()->route('users.index')->with('status', __('admin.users.updated'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'locale' => ['required', Rule::in(config('app.supported_locales'))],
            'is_active' => ['boolean'],
        ]);
        $data['email'] = Str::lower($data['email']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
