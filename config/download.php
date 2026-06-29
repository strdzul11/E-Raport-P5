<?php

function streamDownloadFile(string $filepath, ?string $contentType = null): void
{
    if (!is_file($filepath)) {
        throw new RuntimeException('File not found.');
    }

    $filename = basename($filepath);
    $mime = $contentType;
    if ($mime === null && function_exists('mime_content_type')) {
        $detected = mime_content_type($filepath);
        $mime = $detected ?: 'application/octet-stream';
    }
    $mime = $mime ?: 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($filepath));
    readfile($filepath);
    exit;
}
