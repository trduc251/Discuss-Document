<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\MetadataValue;

final class MetadataService
{
    public const VALID_VALUE_TYPES = ['string', 'date', 'money', 'number', 'boolean', 'list', 'absent'];

    /**
     * Ensure the 3 approved ERP metadata schemas exist (DOC-AI-02-RQ-01).
     */
    public function ensureDefaultSchemas(): Collection
    {
        $defaults = [
            [
                'code' => 'invoice',
                'name' => 'Hóa đơn (Invoice)',
                'schema_version' => 'v1',
                'fields_json' => [
                    ['key' => 'invoice_number', 'label' => 'Số hóa đơn', 'type' => 'string', 'required' => true],
                    ['key' => 'issue_date', 'label' => 'Ngày lập', 'type' => 'date', 'required' => true],
                    ['key' => 'vendor_name', 'label' => 'Nhà cung cấp', 'type' => 'string', 'required' => true],
                    ['key' => 'total_amount', 'label' => 'Tổng tiền', 'type' => 'money', 'required' => true],
                    ['key' => 'tax_code', 'label' => 'Mã số thuế', 'type' => 'string', 'required' => false],
                    ['key' => 'line_items', 'label' => 'Danh sách dòng hàng', 'type' => 'list', 'required' => false],
                ],
                'is_active' => true,
            ],
            [
                'code' => 'contract',
                'name' => 'Hợp đồng (Contract)',
                'schema_version' => 'v1',
                'fields_json' => [
                    ['key' => 'contract_number', 'label' => 'Số hợp đồng', 'type' => 'string', 'required' => true],
                    ['key' => 'effective_date', 'label' => 'Ngày hiệu lực', 'type' => 'date', 'required' => true],
                    ['key' => 'expiry_date', 'label' => 'Ngày hết hạn', 'type' => 'date', 'required' => false],
                    ['key' => 'contract_value', 'label' => 'Giá trị hợp đồng', 'type' => 'money', 'required' => true],
                    ['key' => 'signatories', 'label' => 'Các bên ký', 'type' => 'list', 'required' => true],
                ],
                'is_active' => true,
            ],
            [
                'code' => 'meeting_minutes',
                'name' => 'Biên bản họp (Meeting Minutes)',
                'schema_version' => 'v1',
                'fields_json' => [
                    ['key' => 'minutes_code', 'label' => 'Mã biên bản', 'type' => 'string', 'required' => true],
                    ['key' => 'meeting_date', 'label' => 'Ngày họp', 'type' => 'date', 'required' => true],
                    ['key' => 'chairperson', 'label' => 'Chủ trì', 'type' => 'string', 'required' => true],
                    ['key' => 'attendees', 'label' => 'Người tham dự', 'type' => 'list', 'required' => false],
                    ['key' => 'department', 'label' => 'Phòng ban', 'type' => 'string', 'required' => false],
                    ['key' => 'decisions', 'label' => 'Kết luận / Quyết định', 'type' => 'list', 'required' => false],
                ],
                'is_active' => true,
            ],
        ];

        $existingCodes = MetadataSchema::whereIn('code', array_column($defaults, 'code'))
            ->pluck('code')
            ->all();

        foreach ($defaults as $schema) {
            if (! in_array($schema['code'], $existingCodes, true)) {
                MetadataSchema::forceCreate($schema);
            }
        }

        return MetadataSchema::where('is_active', true)->orderBy('id')->get();
    }

    /**
     * Save typed metadata values scoped strictly to a document version.
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    public function saveVersionMetadata(
        int $actorId,
        Document $doc,
        DocumentVersion $version,
        int $schemaId,
        array $fields,
        string $status = 'draft',
        ?int $aiSuggestionId = null
    ): void {
        $schema = MetadataSchema::findOrFail($schemaId);
        $validStatus = in_array($status, ['draft', 'confirmed', 'rejected'], true) ? $status : 'draft';

        DB::transaction(function () use ($actorId, $doc, $version, $schema, $fields, $validStatus, $aiSuggestionId) {
            foreach ($fields as $entry) {
                $fieldKey = (string) ($entry['field_key'] ?? '');
                if ($fieldKey === '') {
                    continue;
                }
                $valueType = (string) ($entry['value_type'] ?? 'string');
                if (! in_array($valueType, self::VALID_VALUE_TYPES, true)) {
                    $valueType = 'string';
                }

                $rawValue = $entry['value'] ?? $entry['value_json'] ?? null;
                if ($valueType === 'absent' || $rawValue === null || $rawValue === '') {
                    $valueType = 'absent';
                    $valueJson = null;
                } elseif (is_array($rawValue)) {
                    $valueJson = $rawValue;
                } else {
                    $valueJson = ['value' => (string) $rawValue];
                }

                $row = MetadataValue::where([
                    'version_id' => $version->id,
                    'schema_id' => $schema->id,
                    'field_key' => $fieldKey,
                ])->first() ?? new MetadataValue;

                $row->forceFill([
                    'document_id' => $doc->id,
                    'version_id' => $version->id,
                    'schema_id' => $schema->id,
                    'field_key' => $fieldKey,
                    'value_type' => $valueType,
                    'value_json' => $valueJson,
                    'source_page' => isset($entry['source_page']) && $entry['source_page'] !== '' ? (int) $entry['source_page'] : null,
                    'source_line_start' => isset($entry['source_line_start']) && $entry['source_line_start'] !== '' ? (int) $entry['source_line_start'] : null,
                    'source_line_end' => isset($entry['source_line_end']) && $entry['source_line_end'] !== '' ? (int) $entry['source_line_end'] : null,
                    'status' => $validStatus,
                    'ai_suggestion_id' => $aiSuggestionId,
                    'updated_by' => $actorId,
                ])->save();
            }

            DB::table('doc_audit_logs')->insert([
                'entity_type' => 'document',
                'entity_id' => $doc->id,
                'actor_id' => $actorId,
                'action' => 'metadata_save',
                'after_state' => json_encode([
                    'version_id' => $version->id,
                    'schema_code' => $schema->code,
                    'field_count' => count($fields),
                    'status' => $validStatus,
                    'ai_suggestion_id' => $aiSuggestionId,
                ]),
                'created_at' => now(),
            ]);
        });
    }
}
