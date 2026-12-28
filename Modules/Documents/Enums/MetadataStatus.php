<?php

namespace Modules\Documents\Enums;

enum MetadataStatus: string
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
}
