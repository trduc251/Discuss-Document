<?php

namespace Modules\Documents\Enums;

enum AiJobStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Proposed = 'proposed';
    case Abstained = 'abstained';
    case Failed = 'failed';
    case Expired = 'expired';
}
