<?php

namespace Modules\Documents\Enums;

enum AiSuggestionType: string
{
    case ClassifyFolder = 'classify_folder';
    case ExtractMetadata = 'extract_metadata';
}
