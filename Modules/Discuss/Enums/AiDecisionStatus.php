<?php

namespace Modules\Discuss\Enums;

enum AiDecisionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
