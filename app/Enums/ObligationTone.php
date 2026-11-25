<?php

namespace App\Enums;

/** How urgent an Obligation looks: red when overdue, amber when due soon, plain otherwise. */
enum ObligationTone: string
{
    case Danger = 'danger';
    case Warning = 'warning';
    case Neutral = 'neutral';
}
