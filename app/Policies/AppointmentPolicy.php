<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only the Staff member who booked an Appointment can view or edit it, change
 * its status, or record and remove its Payments. Anyone else is told it does
 * not exist.
 */
class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): Response
    {
        return $this->booker($user, $appointment);
    }

    public function update(User $user, Appointment $appointment): Response
    {
        return $this->booker($user, $appointment);
    }

    public function changeStatus(User $user, Appointment $appointment): Response
    {
        return $this->booker($user, $appointment);
    }

    public function recordPayment(User $user, Appointment $appointment): Response
    {
        return $this->booker($user, $appointment);
    }

    public function removePayment(User $user, Appointment $appointment): Response
    {
        return $this->booker($user, $appointment);
    }

    private function booker(User $user, Appointment $appointment): Response
    {
        return $appointment->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
