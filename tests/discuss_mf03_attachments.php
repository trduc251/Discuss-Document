<?php

// php tests/discuss_mf03_attachments.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Documents\Contracts\DocumentAccessContract;

$base = '/modules/discuss/api';

$chRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Tệp Tin',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id],
], 201);
$chId = (int) $chRes['channel']['id'];

// 1. Multiple valid files uploaded in one message
$tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$f1 = UploadedFile::fake()->createWithContent('anh-test.png', $tinyPng);
$f2 = UploadedFile::fake()->createWithContent('ghi-chu.txt', 'Nội dung tài liệu đính kèm');

$msgRes = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Gửi 2 tệp đính kèm',
    'client_req_id' => (string) Str::uuid(),
], 201, ['attachments' => [$f1, $f2]]);

check(count($msgRes['message']['attachments']) === 2, 'two attachments uploaded in single message');
$pngAtt = collect($msgRes['message']['attachments'])->firstWhere('mime_type', 'image/png');
$txtAtt = collect($msgRes['message']['attachments'])->firstWhere('mime_type', 'text/plain');
check($pngAtt !== null && $pngAtt['previewable'] === true && $pngAtt['size_bytes'] > 0, 'png attachment marked previewable with metadata');
check($txtAtt !== null && $txtAtt['previewable'] === false, 'txt attachment marked non-previewable');

// 2. Reject fake MIME (PHP content disguised as .png)
$fakeImg = UploadedFile::fake()->createWithContent('evil.png', '<?php echo "hacked"; ?>');
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Tệp giả mạo',
    'client_req_id' => (string) Str::uuid(),
], 422, ['attachments' => [$fakeImg]]);

// 3. Reject disallowed extension (.php / .exe)
$exeFile = UploadedFile::fake()->createWithContent('run.exe', 'MZfake');
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Tệp thực thi',
    'client_req_id' => (string) Str::uuid(),
], 422, ['attachments' => [$exeFile]]);

// 4. Reject exceeding max_files (6 > 5)
$tooMany = [];
for ($i = 1; $i <= 6; $i++) {
    $tooMany[] = UploadedFile::fake()->createWithContent("f{$i}.txt", "file {$i}");
}
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Quá số tệp',
    'client_req_id' => (string) Str::uuid(),
], 422, ['attachments' => $tooMany]);

// 5. Inline preview for authorized member + security headers
$inlineContent = html('b', 'GET', "/modules/discuss/api/attachments/{$pngAtt['id']}?inline=1", [], 200);
check($inlineContent === $tinyPng, 'inline preview serves exact png bytes');
check(str_contains((string) $lastResponse->headers->get('Content-Disposition'), 'inline'), 'Content-Disposition is inline');
check(str_contains((string) $lastResponse->headers->get('Cache-Control'), 'no-store') && $lastResponse->headers->get('X-Content-Type-Options') === 'nosniff', 'security headers enforced');

// Outsider 'd' cannot download or list files
html('d', 'GET', "/modules/discuss/api/attachments/{$pngAtt['id']}", [], 404);
api('d', 'GET', $base."/channels/{$chId}/files", [], 404);

// 6. Files panel lists shared attachments
$filesList = api('b', 'GET', $base."/channels/{$chId}/files", [], 200);
check(count($filesList['files']) === 2, 'files panel lists 2 shared files');

// 7. Revoke & reinstate download permission for user 'b'
api('a', 'POST', $base."/attachments/{$txtAtt['id']}/revoke", [
    'user_id' => $users['b']->id,
    'reinstate' => 0,
    'reason' => 'Tạm thu hồi để rà soát',
], 200);
html('b', 'GET', "/modules/discuss/api/attachments/{$txtAtt['id']}", [], 404);
$filesAfterRevoke = api('b', 'GET', $base."/channels/{$chId}/files", [], 200);
$revEntry = collect($filesAfterRevoke['files'])->firstWhere('id', $txtAtt['id']);
check($revEntry['revoked'] === true && $revEntry['allowed'] === false && $revEntry['download_url'] === null, 'revoked file hidden in files panel');

api('a', 'POST', $base."/attachments/{$txtAtt['id']}/revoke", [
    'user_id' => $users['b']->id,
    'reinstate' => 1,
    'reason' => 'Đã rà soát xong',
], 200);
check(html('b', 'GET', "/modules/discuss/api/attachments/{$txtAtt['id']}", [], 200) === 'Nội dung tài liệu đính kèm', 'reinstated file downloads again');

// 8. Documents reference fail-closed when DocumentAccessContract is unbound
$origBinding = app()->bound(DocumentAccessContract::class) ? app(DocumentAccessContract::class) : null;
app()->offsetUnset(DocumentAccessContract::class);
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Gắn tài liệu khi contract chưa bind',
    'client_req_id' => (string) Str::uuid(),
    'document_code' => 'DOC-NO-CONTRACT',
], 422);
if ($origBinding) {
    app()->instance(DocumentAccessContract::class, $origBinding);
}

// Check private storage (not in public disk)
$storedRow = DB::table('dsc_message_attachments')->where('id', $pngAtt['id'])->first();
check(Storage::disk('local')->exists($storedRow->storage_path) && str_starts_with($storedRow->storage_path, "discuss/{$chId}/"), 'file stored in private local disk scoped by channel');

echo "PASS $n\n";
