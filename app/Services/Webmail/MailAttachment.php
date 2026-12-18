<?php

namespace App\Services\Webmail;

/**
 * An attachment of an opened message.
 */
final class MailAttachment
{
    public function __construct(
        public readonly int $index,
        public readonly string $filename,
        public readonly string $contentType,
        public readonly int $size,
        public readonly ?string $contentId = null,
        public readonly bool $inline = false,
    ) {}

    public function isImage(): bool
    {
        return in_array(strtolower($this->contentType), ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    }

    public function icon(): string
    {
        $type = strtolower($this->contentType);

        return match (true) {
            str_starts_with($type, 'image/') => 'bi-file-earmark-image',
            $type === 'application/pdf' => 'bi-file-earmark-pdf',
            str_contains($type, 'word') || str_contains($type, 'opendocument.text') => 'bi-file-earmark-word',
            str_contains($type, 'sheet') || str_contains($type, 'excel') || $type === 'text/csv' => 'bi-file-earmark-spreadsheet',
            str_contains($type, 'presentation') || str_contains($type, 'powerpoint') => 'bi-file-earmark-slides',
            str_contains($type, 'zip') || str_contains($type, 'compressed') || str_contains($type, 'rar') => 'bi-file-earmark-zip',
            str_starts_with($type, 'text/') => 'bi-file-earmark-text',
            default => 'bi-file-earmark',
        };
    }
}
