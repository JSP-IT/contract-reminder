@php($editing = $user->exists)
@php($roleManaged = \App\Oidc\Settings::enabled() && ($user->oidc_subject !== null || ! \App\Oidc\Settings::localLogin()))
<x-app-layout :title="$editing ? $user->name : __('admin.users.new')">
    <x-page-header :title="$editing ? $user->name : __('admin.users.new')" />
    <x-error-summary />
    <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="card card-body max-w-2xl space-y-4" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="name" :label="__('auth.name')" :value="$user->name" required maxlength="100" />
        <x-field name="email" type="email" :label="__('auth.email')" :value="$user->email" required maxlength="255" />
        <x-select name="role" :label="__('admin.users.role')" :value="$user->role" required :hint="$roleManaged ? __('sso.role_managed') : null"
                  :options="collect(\App\Enums\UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()" />
        <x-select name="locale" :label="__('app.language')" :value="$user->locale ?? app()->getLocale()"
                  :options="collect(config('app.supported_locales'))->mapWithKeys(fn ($l) => [$l => __('app.languages.'.$l)])->all()" />
        @if (\App\Oidc\Settings::localLogin())
            <x-field name="password" type="password" autocomplete="new-password" :required="! $editing"
                     :label="$editing ? __('admin.users.new_password') : __('auth.password')"
                     :hint="$editing ? __('admin.users.new_password_hint', ['min' => \App\Models\User::MIN_PASSWORD_LENGTH]) : __('auth.password_hint', ['min' => \App\Models\User::MIN_PASSWORD_LENGTH])" />
        @endif
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4" @checked(old('is_active', $user->is_active ?? true))>
            {{ __('admin.users.active_label') }}
        </label>
        @error('is_active') <p class="field-error">{{ $message }}</p> @enderror
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
            <a href="{{ route('users.index') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
</x-app-layout>
