<?php

namespace Modules\Documents\Enums;

enum VersionRenderStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Warning = 'warning';
    case Failed = 'failed';
}
