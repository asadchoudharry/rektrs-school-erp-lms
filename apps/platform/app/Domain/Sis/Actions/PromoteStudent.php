<?php

namespace App\Domain\Sis\Actions;

use App\Domain\Sis\Models\Student;
use App\Models\User;

final class PromoteStudent
{
    public function __construct(
        private readonly TransitionStudentLifecycle $transitionStudentLifecycle,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{student:Student,replayed:bool}
     */
    public function handle(
        User $actor,
        string $studentId,
        array $input,
        string $idempotencyKey,
    ): array {
        return $this->transitionStudentLifecycle->handle(
            actor: $actor,
            studentId: $studentId,
            transition: 'promotion',
            input: $input,
            idempotencyKey: $idempotencyKey,
        );
    }
}
