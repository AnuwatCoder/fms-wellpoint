<?php

namespace App\Policies;

use App\Models\StepEvidence;
use App\Models\User;

class StepEvidencePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('steps.submit') || $user->can('evidences.review');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, StepEvidence $stepEvidence): bool
    {
        return $stepEvidence->user_id === $user->id || $user->can('evidences.review');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('steps.submit');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, StepEvidence $stepEvidence): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, StepEvidence $stepEvidence): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, StepEvidence $stepEvidence): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, StepEvidence $stepEvidence): bool
    {
        return false;
    }

    public function review(User $user, StepEvidence $stepEvidence): bool
    {
        return $user->can('evidences.review');
    }
}
