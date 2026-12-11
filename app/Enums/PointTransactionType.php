<?php

namespace App\Enums;

enum PointTransactionType: string
{
    case Earn = 'earn';
    case Bonus = 'bonus';
    case Redeem = 'redeem';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
    case Expired = 'expired';
}
