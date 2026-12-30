<?php

namespace Modules\Documents\Enums;

enum MetadataValueType: string
{
    case String = 'string';
    case Date = 'date';
    case Money = 'money';
    case Number = 'number';
    case Boolean = 'boolean';
    case List = 'list';
    case Absent = 'absent';
}
