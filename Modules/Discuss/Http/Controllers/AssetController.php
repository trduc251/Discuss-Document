<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AssetController
{
    private const ALLOWED = [
        'css/discuss.css' => 'text/css; charset=utf-8',
        'js/discuss-ui.js' => 'application/javascript; charset=utf-8',
        'js/discuss-transport.js' => 'application/javascript; charset=utf-8',
        'js/discuss-outbox.js' => 'application/javascript; charset=utf-8',
        'js/discuss-mentions.js' => 'application/javascript; charset=utf-8',
        'js/discuss-app.js' => 'application/javascript; charset=utf-8',
    ];

    public function serve(Request $request, string $type, string $file): Response
    {
        $key = $type.'/'.$file;
        abort_unless(isset(self::ALLOWED[$key]), 404);

        $path = __DIR__.'/../../Resources/assets/'.$key;
        abort_unless(is_file($path), 404);

        $content = file_get_contents($path);
        abort_if($content === false, 500);

        $etag = '"'.sha1($content).'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=300',
            ]);
        }

        return response($content, 200, [
            'Content-Type' => self::ALLOWED[$key],
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
