<?php

namespace Modules\Documents\Enums;

enum AiDecisionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
