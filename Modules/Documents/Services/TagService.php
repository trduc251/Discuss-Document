<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Tag;

final class TagService
{
    public function isAvailable(): bool
    {
        return Schema::hasTable('doc_tags') && Schema::hasTable('doc_document_tag');
    }

    /**
     * Parses comma-separated freeform tags and attaches them to a document owned/managed by actor.
     *
     * @return array<int, Tag>
     */
    public function attachFromString(int $actorId, Document $doc, string $rawTags): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $names = array_values(array_filter(array_map(
            static fn (string $t) => mb_substr(trim($t), 0, 60),
            explode(',', $rawTags)
        ), static fn (string $t) => $t !== ''));

        $attached = [];
        DB::transaction(function () use ($actorId, $doc, $names, &$attached): void {
            $ownerId = (int) $doc->owner_id;
            foreach (array_slice($names, 0, 10) as $name) {
                $slug = Str::slug($name) ?: mb_strtolower(preg_replace('/\s+/', '-', $name) ?? $name);
                $slug = mb_substr($slug, 0, 80);
                $tag = Tag::where('owner_id', $ownerId)->where('slug', $slug)->first();
                if (! $tag) {
                    $tag = Tag::forceCreate([
                        'owner_id' => $ownerId,
                        'name' => $name,
                        'slug' => $slug,
                        'color' => '#087468',
                    ]);
                }
                DB::table('doc_document_tag')->insertOrIgnore([
                    'document_id' => (int) $doc->id,
                    'tag_id' => (int) $tag->id,
                    'created_at' => now(),
                ]);
                $attached[] = $tag;
            }

            if ($attached !== []) {
                DB::table('doc_audit_logs')->insert([
                    'entity_type' => 'document',
                    'entity_id' => (int) $doc->id,
                    'actor_id' => $actorId,
                    'action' => 'tags_attached',
                    'after_state' => json_encode(['tags' => array_map(fn ($t) => $t->name, $attached)], JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                ]);
            }
        });

        return $attached;
    }

    public function detach(int $actorId, Document $doc, int $tagId): void
    {
        if (! $this->isAvailable()) {
            return;
        }
        $deleted = DB::table('doc_document_tag')
            ->where('document_id', (int) $doc->id)
            ->where('tag_id', $tagId)
            ->delete();
        if ($deleted > 0) {
            DB::table('doc_audit_logs')->insert([
                'entity_type' => 'document',
                'entity_id' => (int) $doc->id,
                'actor_id' => $actorId,
                'action' => 'tag_detached',
                'after_state' => json_encode(['tag_id' => $tagId]),
                'created_at' => now(),
            ]);
        }
    }
}
