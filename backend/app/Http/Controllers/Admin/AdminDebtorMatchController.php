<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DebtorIdentityGuard;

/** Ручной перенос бана/долга удалённого должника на новый аккаунт (совпал только телефон/email). */
class AdminDebtorMatchController extends Controller
{
    public function show(string $key, User $user)
    {
        $info = DebtorIdentityGuard::groupInfo($key);

        return view('admin.debtor_match', compact('key', 'user', 'info'));
    }

    public function confirm(string $key, User $user)
    {
        $ok = DebtorIdentityGuard::groupInfo($key) && DebtorIdentityGuard::transferManually($user, $key);

        return redirect()->route('admin.users.show', $user)
            ->with($ok ? 'status' : 'error', $ok ? 'Блокировка и долг перенесены на этот аккаунт.' : 'Запись уже обработана или устарела.');
    }
}
