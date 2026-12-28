<?php

namespace Modules\Discuss\Enums;

enum AttachmentSourceType: string
{
    case LocalUpload = 'local_upload';
    case DocumentsRef = 'documents_ref';
}
