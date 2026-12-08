<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Auth\AdminAuthProvider;
use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

class AdminSocialAuthService
{
    public function redirect(AdminAuthProvider $provider): RedirectResponse
    {
        $redirectUrl = route('admin.auth.callback', ['provider' => $provider->value]);

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider->value);

        return $driver
            ->redirectUrl($redirectUrl)
            ->redirect();
    }

    public function callback(AdminAuthProvider $provider): string
    {
        $socialiteUser = Socialite::driver($provider->value)->user();

        $admin = Admin::where('email', $socialiteUser->getEmail())
            ->where('auth_provider', $provider->value)
            ->firstOrFail();

        $token = $admin->createToken('admin-token')->plainTextToken;

        return $token;
    }
}
