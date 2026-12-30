<?php

// php tests/discuss_mf05_search.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

$base = '/modules/discuss/api';

$ch1 = (int) api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Kinh Doanh',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id],
], 201)['channel']['id'];

$ch2 = (int) api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Kỹ Thuật',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id],
], 201)['channel']['id'];

$chSecret = (int) api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Bí Mật Chỉ A',
    'visibility' => 'private',
], 201)['channel']['id'];

// Messages across channels
api('a', 'POST', $base."/channels/{$ch1}/messages", [
    'body' => 'Báo cáo Quý 4 đạt 100% doanh số',
    'client_req_id' => (string) Str::uuid(),
], 201);

$fileMsgId = (int) api('b', 'POST', $base."/channels/{$ch2}/messages", [
    'body' => 'Đính kèm báo cáo kiến trúc kỹ thuật',
    'client_req_id' => (string) Str::uuid(),
], 201, ['attachments' => [UploadedFile::fake()->createWithContent('arch.txt', 'spec')]])['message']['id'];

api('a', 'POST', $base."/channels/{$chSecret}/messages", [
    'body' => 'Báo cáo MẬT không được lộ cho B',
    'client_req_id' => (string) Str::uuid(),
], 201);

$retractedId = (int) api('a', 'POST', $base."/channels/{$ch1}/messages", [
    'body' => 'Báo cáo đã thu hồi',
    'client_req_id' => (string) Str::uuid(),
], 201)['message']['id'];
api('a', 'POST', $base."/messages/{$retractedId}/retract", ['edit_version' => 1, 'reason' => 'Sai số liệu'], 200);

// 1. Cross-channel case-insensitive search as B -> sees ch1 & ch2, NEVER chSecret or retracted
$resAll = api('b', 'GET', $base.'/search?scope=all&q='.urlencode('báo cáo'), [], 200);
check(count($resAll['results']) === 2, 'cross-channel search finds 2 authorized non-retracted messages');
check(! str_contains(json_encode($resAll), 'MẬT không được lộ'), 'unauthorized channel never leaked in search');
check(! str_contains(json_encode($resAll), 'đã thu hồi'), 'retracted message excluded from search');

// 2. Highlight segments are structured & case-insensitive
$first = $resAll['results'][0];
check(collect($first['segments'])->contains('match', true), 'search returns structured highlight segments');
check(str_contains($first['jump_url'], 'around='), 'search result links directly to message context');

// 3. Filter by author
$byB = api('b', 'GET', $base.'/search?scope=all&q='.urlencode('báo cáo')."&author_id={$users['b']->id}", [], 200);
check(count($byB['results']) === 1 && (int) $byB['results'][0]['id'] === $fileMsgId, 'filter by author_id works');

// 4. Filter by has_attachments
$withFile = api('b', 'GET', $base.'/search?scope=all&has_attachments=1', [], 200);
check(count($withFile['results']) === 1 && (int) $withFile['results'][0]['id'] === $fileMsgId, 'filter by has_attachments=1 works');

// 5. Scope channel strictly limits to chosen channel & returns empty for unauthorized channel
$onlyCh1 = api('b', 'GET', $base."/search?scope=channel&channel_id={$ch1}&q=".urlencode('báo cáo'), [], 200);
check(count($onlyCh1['results']) === 1 && (int) $onlyCh1['results'][0]['channel_id'] === $ch1, 'scope=channel filters to single channel');
$unauthCh = api('b', 'GET', $base."/search?scope=channel&channel_id={$chSecret}&q=".urlencode('báo cáo'), [], 200);
check(count($unauthCh['results']) === 0, 'searching unauthorized channel returns empty results');

// 6. Wildcard escaping (100% does not match 1000)
api('a', 'POST', $base."/channels/{$ch1}/messages", [
    'body' => 'Doanh số 1000 tỷ',
    'client_req_id' => (string) Str::uuid(),
], 201);
$pct = api('b', 'GET', $base."/search?scope=channel&channel_id={$ch1}&q=".urlencode('100%'), [], 200);
check(count($pct['results']) === 1 && str_contains($pct['results'][0]['body'], '100%'), 'search escapes LIKE % wildcard');

// 7. Pagination works
for ($i = 1; $i <= 5; $i++) {
    api('a', 'POST', $base."/channels/{$ch1}/messages", [
        'body' => "Trang tìm kiếm item {$i}",
        'client_req_id' => (string) Str::uuid(),
    ], 201);
}
$p1 = api('b', 'GET', $base.'/search?scope=all&q='.urlencode('Trang tìm kiếm').'&per_page=2', [], 200);
check(count($p1['results']) === 2 && $p1['has_more'] === true, 'search pagination returns page 1 with has_more');

// 8. After B is removed from ch2, B can no longer find ch2 messages
api('a', 'DELETE', $base."/channels/{$ch2}/members/{$users['b']->id}", [], 200);
$afterRemove = api('b', 'GET', $base.'/search?scope=all&q='.urlencode('kiến trúc'), [], 200);
check(count($afterRemove['results']) === 0, 'removed member loses search visibility immediately');

echo "PASS $n\n";
