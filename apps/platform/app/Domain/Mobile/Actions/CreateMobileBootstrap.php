<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateMobileBootstrap
{
    private const ROLE_CAPABILITIES = [
        'student' => [
            'dashboard.read',
            'attendance.read',
            'timetable.read',
            'learning.read',
            'learning.submissions.create',
            'results.read',
            'communications.read',
        ],
        'guardian' => [
            'dashboard.read',
            'children.switch',
            'attendance.read',
            'fees.read',
            'payments.intent.create',
            'results.read',
            'communications.read',
        ],
        'teacher' => [
            'dashboard.read',
            'classes.read',
            'attendance.register.submit',
            'learning.assignments.read',
            'learning.submissions.grade',
            'communications.read',
        ],
    ];

    /** @return array<string, mixed> */
    public function handle(User $actor, MobileDeviceInstallation $installation, string $role): array
    {
        Gate::forUser($actor)->authorize('mobile.bootstrap.read');

        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }

        if (! array_key_exists($role, self::ROLE_CAPABILITIES)) {
            throw ValidationException::withMessages(['role' => 'Unsupported mobile role profile.']);
        }

        return [
            'role' => $role,
            'capabilities' => self::ROLE_CAPABILITIES[$role],
            'trust_state' => $installation->trust_state,
            'offline_policy' => [
                'max_staleness_minutes' => $role === 'teacher' ? 120 : 360,
                'sensitive_collections' => ['fees', 'results'],
                'requires_unlock' => true,
            ],
            'sync' => [
                'cursor' => 0,
                'pull_limit' => 500,
                'command_limit' => 100,
            ],
        ];
    }
}
