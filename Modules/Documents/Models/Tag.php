<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    protected $table = 'doc_tags';

    protected $fillable = [
        'name',
        'slug',
        'color',
    ];

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'doc_document_tag', 'tag_id', 'document_id');
    }
}
