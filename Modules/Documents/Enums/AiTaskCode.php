<?php

namespace Modules\Documents\Enums;

enum AiTaskCode: string
{
    case ClassifyFolder = 'DOC-AI-01';
    case ExtractMetadata = 'DOC-AI-02';
}
