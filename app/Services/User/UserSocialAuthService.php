<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Enums\Auth\UserAuthProvider;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

class UserSocialAuthService
{
    public function redirect(UserAuthProvider $provider): RedirectResponse
    {
        $redirectUrl = route('user.auth.callback', ['provider' => $provider->value]);

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider->value);

        return $driver
            ->redirectUrl($redirectUrl)
            ->redirect();
    }

    public function callback(UserAuthProvider $provider): string
    {
        $socialiteUser = Socialite::driver($provider->value)->user();

        $user = User::firstOrCreate(
            ['email' => $socialiteUser->getEmail()],
            ['name' => $socialiteUser->getName()]
        );

        $token = $user->createToken('user-token')->plainTextToken;

        return $token;
    }
}
