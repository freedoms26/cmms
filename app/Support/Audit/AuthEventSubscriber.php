<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;

/**
 * Sign-in trail. A failed attempt stores the email that was typed (never
 * the password) and the matching account when there is one, so repeated
 * attempts on one account are easy to find.
 */
class AuthEventSubscriber
{
    public function login(Login $event): void
    {
        AuditLogger::log(AuditLog::LOG_AUTH, 'login', 'Signed in', [
            'remember' => $event->remember,
        ], causer: $this->model($event->user));
    }

    public function logout(Logout $event): void
    {
        if ($event->user === null) {
            return;
        }

        AuditLogger::log(AuditLog::LOG_AUTH, 'logout', 'Signed out', causer: $this->model($event->user));
    }

    public function failed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        AuditLogger::log(AuditLog::LOG_AUTH, 'login_failed', 'Sign-in failed', [
            'email' => $email,
            'reason' => $event->user === null ? 'unknown account' : 'wrong password or inactive account',
        ], subject: $event->user instanceof User ? $event->user : null);
    }

    public function lockout(Lockout $event): void
    {
        AuditLogger::log(AuditLog::LOG_AUTH, 'lockout', 'Too many sign-in attempts', [
            'email' => (string) $event->request->input('email'),
        ]);
    }

    public function passwordReset(PasswordReset $event): void
    {
        AuditLogger::log(AuditLog::LOG_AUTH, 'password_reset', 'Password reset by email link', causer: $this->model($event->user));
    }

    private function model(?Authenticatable $user): ?Model
    {
        return $user instanceof Model ? $user : null;
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Logout::class => 'logout',
            Failed::class => 'failed',
            Lockout::class => 'lockout',
            PasswordReset::class => 'passwordReset',
        ];
    }
}
