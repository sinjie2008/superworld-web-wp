<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Files are never added to the public Media Library or served by a public URL. */
final class Attachments
{
    public const MAX_BYTES = 6291456;
    private const TYPES = [
        'pdf' => 'application/pdf', 'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    ];

    public function validate(?array $file): array|\WP_Error
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        if (!isset($file['error'], $file['size'], $file['name'], $file['tmp_name']) || !is_int($file['error'])
            || $file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_string($file['name'])
            || !is_uploaded_file($file['tmp_name'])) {
            return self::invalid('The attachment could not be uploaded. Please choose it again.');
        }
        $size = filesize($file['tmp_name']);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            return self::invalid('The attachment must be no larger than 6 MB.');
        }
        $filename = sanitize_file_name(wp_basename($file['name']));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$extension]) || strlen($filename) > 200) {
            return self::invalid('Choose a PDF, Word, Excel, PNG or JPEG attachment.');
        }
        if (!class_exists(\finfo::class) || (in_array($extension, ['docx', 'xlsx'], true) && !class_exists(\ZipArchive::class))) {
            return new \WP_Error('superworld_form_attachment_unavailable', 'Attachment validation is unavailable. Please contact the website administrator.', ['status' => 503, 'fields' => ['attachment' => 'Attachment validation is unavailable.']]);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        $prefix = file_get_contents($file['tmp_name'], false, null, 0, 8);
        $valid = false;
        if (in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            $image = @getimagesize($file['tmp_name']);
            $valid = is_array($image) && ($image['mime'] ?? '') === self::TYPES[$extension]
                && $mime === self::TYPES[$extension] && $image[0] <= 20000 && $image[1] <= 20000;
        } elseif ($extension === 'pdf') {
            $valid = $mime === 'application/pdf' && is_string($prefix) && str_starts_with($prefix, '%PDF-');
        } elseif (in_array($extension, ['docx', 'xlsx'], true)) {
            $valid = in_array($mime, [self::TYPES[$extension], 'application/zip', 'application/x-zip-compressed'], true)
                && $this->validOfficeArchive($file['tmp_name'], $extension);
        } elseif (in_array($extension, ['doc', 'xls'], true)) {
            $valid = $prefix === "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1"
                && in_array($mime, [self::TYPES[$extension], 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/octet-stream'], true)
                && $this->validOleDocument($file['tmp_name'], $extension);
        }
        if (!$valid) {
            return self::invalid('The attachment content does not match its file type.');
        }
        $hash = hash_file('sha256', $file['tmp_name']);
        if (!is_string($hash)) {
            return self::invalid('The attachment could not be read. Please choose it again.');
        }
        return ['filename' => $filename, 'mime' => self::TYPES[$extension], 'size' => $size, 'sha256' => $hash, 'temporary' => $file['tmp_name']];
    }

    private function validOfficeArchive(string $path, string $extension): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            if ($zip->numFiles < 3 || $zip->numFiles > 2000 || $zip->locateName('[Content_Types].xml') === false
                || $zip->locateName($extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml') === false) {
                return false;
            }
            $total = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                if (!is_array($entry) || str_contains($entry['name'], '..') || str_contains($entry['name'], '\\')
                    || str_starts_with($entry['name'], '/') || preg_match('/(?:vbaProject\.bin|\.(?:exe|dll|php|js|vbs))$/i', $entry['name'])) {
                    return false;
                }
                $total += $entry['size'];
                if ($total > 40 * 1048576) {
                    return false;
                }
            }
            return true;
        } finally {
            $zip->close();
        }
    }

    /** Verify compound-file directory structure, rather than accepting a forged magic prefix. */
    private function validOleDocument(string $path, string $extension): bool
    {
        $content = file_get_contents($path);
        if (!is_string($content) || strlen($content) < 1536 || substr($content, 28, 2) !== "\xfe\xff") {
            return false;
        }
        $version = unpack('v', substr($content, 26, 2))[1];
        $shift = unpack('v', substr($content, 30, 2))[1];
        if (!(($version === 3 && $shift === 9) || ($version === 4 && $shift === 12))
            || unpack('v', substr($content, 32, 2))[1] !== 6) {
            return false;
        }
        $sectorSize = 1 << $shift;
        $sectorCount = intdiv(strlen($content), $sectorSize) - 1;
        $fatCount = unpack('V', substr($content, 44, 4))[1];
        $directory = unpack('V', substr($content, 48, 4))[1];
        // At the advertised six-megabyte limit the header's 109 FAT entries suffice.
        if ($fatCount < 1 || $fatCount > 109 || $directory >= $sectorCount) {
            return false;
        }
        $fat = [];
        for ($index = 0; $index < $fatCount; $index++) {
            $sector = unpack('V', substr($content, 76 + $index * 4, 4))[1];
            if ($sector >= $sectorCount) {
                return false;
            }
            array_push($fat, ...array_values(unpack('V*', substr($content, ($sector + 1) * $sectorSize, $sectorSize))));
        }
        $seen = [];
        $expected = $extension === 'doc' ? ['WordDocument'] : ['Workbook', 'Book'];
        while ($directory !== 0xfffffffe) {
            if ($directory >= $sectorCount || isset($seen[$directory]) || count($seen) > 128 || !isset($fat[$directory])) {
                return false;
            }
            $seen[$directory] = true;
            $bytes = substr($content, ($directory + 1) * $sectorSize, $sectorSize);
            for ($offset = 0; $offset + 128 <= strlen($bytes); $offset += 128) {
                $entry = substr($bytes, $offset, 128);
                $nameLength = unpack('v', substr($entry, 64, 2))[1];
                if (ord($entry[66]) !== 2 || $nameLength < 2 || $nameLength > 64 || $nameLength % 2 !== 0) {
                    continue;
                }
                foreach ($expected as $name) {
                    if (substr($entry, 0, $nameLength - 2) === implode("\0", str_split($name)) . "\0") {
                        return true;
                    }
                }
            }
            $directory = $fat[$directory];
        }
        return false;
    }

    public function store(array $validated): array|\WP_Error
    {
        if ($validated === []) {
            return [];
        }
        $directory = $this->directory(true);
        if (is_wp_error($directory)) {
            return $directory;
        }
        $id = bin2hex(random_bytes(16));
        $filename = $id . '.bin';
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($validated['temporary'], $destination)) {
            return self::invalid('The attachment could not be stored. Your form has not been submitted.');
        }
        @chmod($destination, 0600);
        unset($validated['temporary']);
        return array_merge($validated, ['id' => $id, 'path' => $filename]);
    }

    /** Call only after checking the admin's capability and the submission association. */
    public function path(array $attachment): string|\WP_Error
    {
        $relative = $attachment['path'] ?? '';
        if (!is_string($relative) || preg_match('/\A[a-f0-9]{32}\.bin\z/D', $relative) !== 1) {
            return new \WP_Error('superworld_form_attachment', 'Attachment not found.', ['status' => 404]);
        }
        $directory = $this->directory(false);
        if (is_wp_error($directory)) {
            return $directory;
        }
        $path = $directory . '/' . $relative;
        $resolved = realpath($path);
        if ($resolved === false || !is_file($resolved) || is_link($path) || !self::inside($resolved, $directory)) {
            return new \WP_Error('superworld_form_attachment', 'Attachment not found.', ['status' => 404]);
        }
        return $resolved;
    }

    public function delete(array $attachment): bool|\WP_Error
    {
        $relative = $attachment['path'] ?? '';
        if (!is_string($relative) || preg_match('/\A[a-f0-9]{32}\.bin\z/D', $relative) !== 1) {
            return new \WP_Error('superworld_form_attachment_delete', 'The private attachment record is invalid.');
        }
        $directory = $this->directory(false);
        if (is_wp_error($directory)) {
            return $directory;
        }
        $candidate = $directory . '/' . $relative;
        if (is_link($candidate)) {
            return new \WP_Error('superworld_form_attachment_delete', 'The private attachment path is invalid.');
        }
        if (!file_exists($candidate)) {
            return true;
        }
        $path = $this->path($attachment);
        if (is_wp_error($path)) {
            return $path;
        }
        wp_delete_file($path);
        return !file_exists($path) ? true : new \WP_Error('superworld_form_attachment_delete', 'The private attachment could not be removed.');
    }

    private function directory(bool $create): string|\WP_Error
    {
        $documentValue = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $documentRoot = $documentValue !== '' ? realpath($documentValue) : false;
        $wordpressRoot = realpath(ABSPATH);
        $base = $documentRoot !== false && $documentRoot !== '' ? dirname($documentRoot) : dirname(rtrim(ABSPATH, '/\\'), 2);
        $directory = defined('SUPERWORLD_FORMS_PRIVATE_DIR') ? (string) SUPERWORLD_FORMS_PRIVATE_DIR
            : $base . '/superworld-private/' . substr(hash('sha256', ABSPATH . home_url('/')), 0, 20);
        if (str_contains($directory, "\0") || !path_is_absolute(str_replace('/', DIRECTORY_SEPARATOR, $directory))) {
            return self::unavailable();
        }
        if ($create && !is_dir($directory) && !wp_mkdir_p($directory)) {
            return self::unavailable();
        }
        $resolved = realpath($directory);
        if ($resolved === false || ($documentRoot !== false && self::inside($resolved, $documentRoot))
            || ($wordpressRoot !== false && self::inside($resolved, $wordpressRoot))) {
            return self::unavailable();
        }
        if ($create) {
            @chmod($resolved, 0700);
            // Defense in depth if an administrator later changes a web server alias.
            if (!is_file($resolved . '/.htaccess')) {
                file_put_contents($resolved . '/.htaccess', "Require all denied\nDeny from all\n");
            }
            if (!is_file($resolved . '/web.config')) {
                file_put_contents($resolved . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>');
            }
        }
        return str_replace('\\', '/', $resolved);
    }

    private static function inside(string $path, string $root): bool
    {
        $path = strtolower(str_replace('\\', '/', $path));
        $root = strtolower(rtrim(str_replace('\\', '/', $root), '/'));
        return $path === $root || str_starts_with($path, $root . '/');
    }

    private static function unavailable(): \WP_Error
    {
        return new \WP_Error('superworld_form_private_storage', 'Private attachment storage is unavailable. Please contact the website administrator.', ['status' => 503, 'fields' => ['attachment' => 'Private attachment storage is unavailable.']]);
    }

    private static function invalid(string $message): \WP_Error
    {
        return new \WP_Error('superworld_form_attachment', $message, ['status' => 422, 'fields' => ['attachment' => $message]]);
    }
}
