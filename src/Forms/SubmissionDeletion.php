<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Private file work for a single locked submission. No paths come from the admin request. */
final class SubmissionDeletion
{
    private array $owned = [];
    private array $removed = [];

    public function __construct(private Attachments $store) {}

    public static function error(): \WP_Error
    {
        return new \WP_Error('superworld_form_file_delete',
            __('Private attachment could not be verified or removed. Submission retained.', 'superworld-core'));
    }

    public function prepare(string $associations, array $others): bool|\WP_Error
    {
        $files = json_decode($associations, true);
        if (!is_array($files) || !array_is_list($files)) return self::error();
        foreach ($files as $file) {
            if (!is_array($file) || !is_string($file['id'] ?? null)
                || !preg_match('/\A[a-f0-9]{32}\z/D', $file['id'])
                || ($file['path'] ?? null) !== $file['id'] . '.bin') {
                return self::error();
            }
            $this->owned[$file['path']] = $file;
        }
        foreach ($others as $json) {
            $links = json_decode($json, true);
            if (!is_array($links) || !array_is_list($links)) return self::error();
            foreach ($links as $link) {
                if (!is_array($link) || !is_string($link['path'] ?? null)) return self::error();
                unset($this->owned[strtolower($link['path'])]);
            }
        }
        return true;
    }

    /** Keep the validated bytes only until commit so a later failure can restore the original file. */
    public function remove(): bool
    {
        foreach ($this->owned as $file) {
            $path = $this->store->path($file);
            if (is_wp_error($path) || !is_readable($path)) return false;
            $bytes = @file_get_contents($path, false, null, 0, Attachments::MAX_BYTES + 1);
            if (!is_string($bytes) || strlen($bytes) > Attachments::MAX_BYTES
                || strlen($bytes) !== (int) ($file['size'] ?? -1)
                || !hash_equals(hash('sha256', $bytes), (string) ($file['sha256'] ?? ''))) {
                return false;
            }
            $this->removed[$path] = $bytes;
            if ($this->store->delete($file) !== true) return false;
        }
        return true;
    }

    public function restore(): bool
    {
        $ok = true;
        foreach ($this->removed as $path => $bytes) {
            if (is_file($path)) continue;
            $handle = @fopen($path, 'xb');
            if (!$handle) {
                $ok = false;
                continue;
            }
            @chmod($path, 0600);
            if (@fwrite($handle, $bytes) !== strlen($bytes)) $ok = false;
            if (!fclose($handle)) $ok = false;
        }
        return $ok;
    }
}
