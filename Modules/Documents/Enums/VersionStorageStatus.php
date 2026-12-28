<?php

namespace Modules\Documents\Enums;

enum VersionStorageStatus: string
{
    case Receiving = 'receiving';
    case Stored = 'stored';
    case Failed = 'failed';
}
