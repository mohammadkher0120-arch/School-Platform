<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class InvoicePolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): Response
    {
        return $this->manages($user);
    }

    /** The finance manager, or the student the invoice belongs to. */
    public function view(User $user, Invoice $invoice): Response
    {
        if ($user->hasPermission('finance.manage')) {
            return Response::allow();
        }
        if (! $user->hasPermission('finance.view_own')) {
            return Response::deny();
        }

        return $this->scope->studentId($user) === $invoice->student_id ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        return $this->manages($user);
    }

    public function void(User $user, Invoice $invoice): Response
    {
        return $this->manages($user);
    }

    /** The signed-in student's own account. */
    public function viewOwnAccount(User $user): Response
    {
        return $user->hasPermission('finance.view_own') ? Response::allow() : Response::deny();
    }

    private function manages(User $user): Response
    {
        return $user->hasPermission('finance.manage') ? Response::allow() : Response::deny();
    }
}
