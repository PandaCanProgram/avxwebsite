<?php

namespace App\Http\Requests;

class UserLoginRequest extends AdminLoginRequest
{
    protected function isAdministratorLogin(): bool
    {
        return false;
    }

    protected function getRedirectUrl(): string
    {
        return route('user.login');
    }
}
