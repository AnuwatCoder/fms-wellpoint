<?php

namespace App\Enums;

enum StepEvidenceStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
