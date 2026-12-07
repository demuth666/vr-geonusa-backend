<?php

namespace App\Domain\Learning\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Learning\Models\LearningActivitySubmission;

class LearningActivitySubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isInternal();
    }

    public function view(User $user, LearningActivitySubmission $submission): bool
    {
        return $this->viewAny($user);
    }
}
