<?php

namespace App\Services\Webmail;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * An attachment as a download. Only pictures can open in the browser, and
 * nothing in the file can run there.
 */
final class AttachmentResponse
{
    /** @param array{filename: string, contentType: string, contents: string} $file from MailStore::attachment() */
    public static function make(array $file, bool $inline): Response
    {
        $type = $file['contentType'] ?: 'application/octet-stream';
        $image = in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        $inline = $image && $inline;
        $fallback = Str::ascii($file['filename']) ?: 'attachment';

        return response($file['contents'], 200, [
            'Content-Type' => $image ? $type : 'application/octet-stream',
            'Content-Length' => (string) strlen($file['contents']),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $file['filename'],
                str_replace(['%', '/', '\\'], '_', $fallback),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
