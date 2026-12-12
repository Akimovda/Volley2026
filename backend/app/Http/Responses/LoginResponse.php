<?php

namespace App\Http\Responses;

use App\Support\LoginRedirect;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

/**
 * Ответ Fortify после входа по паролю (и после двухфакторного кода): тот же адрес возврата, что у входов через провайдеров —
 * intended → адрес по умолчанию (/events или /profile по флагу). Незаполненную анкету дальше отправит на /profile/complete
 * middleware EnsureProfileCompleted (как и раньше).
 */
class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false], 200);
        }

        return redirect()->to(LoginRedirect::afterLogin($request));
    }
}
