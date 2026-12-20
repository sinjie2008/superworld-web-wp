<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Core\Installer;

final class Media
{
    private const TYPES = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',
        'image/avif'=>'avif','image/bmp'=>'bmp','application/pdf'=>'pdf'];
    private const MAX_BYTES = 20971520;
    private const RETRY_DELAYS_US = [200000, 500000];

    private static function alias(string $url): string
    {
        $prefix = '/api/media/public.php?path=';
        $path = rawurldecode(substr($url, strlen($prefix)));
        if (!str_starts_with($url,$prefix) || str_contains($url,'&')
            || !preg_match('~^__library__/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}/[^/\\\\%\x00-\x1f?#]+$~iD', $path)
            || in_array(basename($path), ['.','..'], true)) {
            throw new \RuntimeException('media — unsupported or unsafe public file reference.');
        }
        return $path;
    }

    /** Only Laravel's public media links authorize a download, never a raw metadata path. */
    public static function references(array $data): array
    {
        $refs = [];
        self::walk($data, static function (string $url, string $mime) use (&$refs) {
            self::alias($url);
            if ($mime !== '' && !isset(self::TYPES[$mime])) throw new \RuntimeException('media — unsupported file type.');
            if (!isset($refs[$url]) || $mime !== '') $refs[$url] = $mime;
            return $url;
        });
        return $refs;
    }

    private static function walk(array &$row, callable $map): void
    {
        foreach ($row as $key=>&$value) {
            if ($key === 'media' && is_array($value)) {
                foreach ($value as $field=>&$url) {
                    if ($url === null || $url === '') continue;
                    $mime = $row['mediaDetails'][$field]['mimeType'] ?? '';
                    if (!is_string($url) || !is_string($mime)) throw new \RuntimeException('media — malformed reference.');
                    $url = $map($url, $mime);
                }
                unset($url);
            } elseif (($key === 'seriesImage' || $key === 'pdfDownload') && is_string($value) && $value !== '') {
                $value = $map($value, $key === 'pdfDownload' ? 'application/pdf' : '');
            } elseif (is_array($value)) {
                self::walk($value,$map);
            }
        }
        unset($value);
    }

    public static function register(int $id, array $data, string $group): void
    {
        $t = Installer::table('media');
        foreach (self::references($data) as $url=>$mime) {
            SnapshotStore::execute("INSERT INTO $t (snapshot,alias_hash,alias_path,collection,mime) VALUES (%d,%s,%s,%s,%s)
                ON DUPLICATE KEY UPDATE mime=IF(mime='',%s,mime)", $id, hash('sha256',$url), $url, $group, $mime, $mime);
        }
    }

    public static function download(Connection $connection, array $refs): array
    {
        $files = [];
        foreach (self::transfers($connection,$refs) as $url=>$file) {
            if (is_wp_error($file)) throw new \RuntimeException($file->get_error_message());
            $files[$url] = $file;
        }
        return $files;
    }

    /** Yield successes before waiting on retries. Never expose request URLs or response bodies in logs. */
    private static function transfers(Connection $connection, array $refs): \Generator
    {
        $requests = [];
        foreach ($refs as $url=>$mime) {
            $endpoint = $connection->url . '/media/public.php?path=' . rawurlencode(self::alias($url));
            $requests[$url] = [$endpoint, ['method'=>'GET','timeout'=>max(5,$connection->timeout),
                'headers'=>['Accept-Encoding'=>'identity'],'limit_response_size'=>self::MAX_BYTES+1,
                'reject_unsafe_urls'=>!Connection::development(),'superworld_pinned'=>true]];
        }
        for ($round = 0; $requests; ++$round) {
            if ($round) usleep(self::RETRY_DELAYS_US[$round-1]);
            $responses = HttpBatch::request($requests);
            foreach ($requests as $url=>$request) {
                $response = $responses[$url] ?? new \WP_Error('missing_response');
                $name = basename(self::alias($url));
                $status = (int)wp_remote_retrieve_response_code($response);
                if (is_wp_error($response) || $status !== 200) {
                    if (is_wp_error($response)) {
                        $code = (string)$response->get_error_code();
                        $curl = preg_match('/^http_request_failed_(\d+)$/D',$code,$match) ? (int)$match[1] : null;
                        $reason = $curl !== null ? "cURL $curl" : 'transport ' . sanitize_key($code);
                        $transient = in_array($curl,[6,7,16,18,28,35,52,55,56,92],true)
                            || in_array($code,['timeout','http_request_timeout','missing_response'],true);
                    } else {
                        $reason = "HTTP $status";
                        $transient = in_array($status,[0,408,425,429,500,502,503,504],true);
                    }
                    if ($transient && isset(self::RETRY_DELAYS_US[$round])) {
                        $requests[$url][1]['timeout'] = min(5,$request[1]['timeout']);
                        continue;
                    }
                    $attempts = $round + 1;
                    yield $url => new \WP_Error('media_failed',"media/public.php — $name ($reason, attempts: $attempts).");
                } else {
                    yield $url => self::validateFile($response,$refs[$url],$name);
                }
                unset($requests[$url]);
            }
            unset($responses, $response);
        }
    }

    private static function validateFile(array $response, string $required, string $name): array|\WP_Error
    {
        $bytes = $response['body'] ?? '';
        $length = strlen($bytes);
        $expected = $response['headers']['content-length'] ?? null;
        $mime = $length ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : '';
        $declared = strtolower(trim(explode(';',$response['headers']['content-type'] ?? '')[0]));
        if (!$length || $length > self::MAX_BYTES || ($expected !== null && (!ctype_digit((string)$expected) || $length !== (int)$expected))
            || !isset(self::TYPES[$mime]) || $declared !== $mime || ($required && $required !== $mime)
            || ($mime === 'application/pdf' ? (!str_starts_with($bytes,'%PDF-') || !str_contains(substr($bytes,-2048),'%%EOF'))
                : !@getimagesizefromstring($bytes))) {
            return new \WP_Error('media_invalid',"media/public.php — invalid MIME, size or file data for $name (HTTP 200).");
        }
        return [$bytes,$mime,hash('sha256',$bytes)];
    }

    public static function step(Connection $connection, int $id, string &$after = ''): bool
    {
        global $wpdb;
        $t = Installer::table('media');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE snapshot=%d AND verified=0
            AND alias_hash>%s ORDER BY alias_hash LIMIT 3",$id,$after),ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('Media queue read failed.');
        if (!$rows) return false;
        $byUrl = array_column($rows,null,'alias_path');
        foreach (self::transfers($connection,array_column($rows,'mime','alias_path')) as $url=>$fileData) {
            $row = $byUrl[$url];
            if (is_wp_error($fileData)) {
                $connection->store()->log('error',$fileData->get_error_code(),$fileData->get_error_message(),$id);
                // Leave the alias unverified. Move past this batch for this pass only.
                $after = $rows[array_key_last($rows)]['alias_hash'];
                continue;
            }
            [$body,$mime,$hash] = $fileData;
            $kind = $mime === 'application/pdf' ? 'pdf' : 'images';
            $group = $row['collection'];
            if (!in_array($group,['categories','banners','series','products','applications'],true)) throw new \RuntimeException('Invalid media collection.');
            $folder = $connection->environment . "/$kind/$group/" . substr($connection->store()->source(),0,24);
            $base = Installer::directory();
            $dir = $base;
            foreach (explode('/',$folder) as $segment) {
                $dir .= "/$segment";
                if (is_link($dir) || (!is_dir($dir) && !wp_mkdir_p($dir)) || !Installer::protect($dir)) {
                    throw new \RuntimeException('Media directory is not writable or safe.');
                }
            }
            $source = $connection->store()->source();
            $existing = $wpdb->get_var($wpdb->prepare("SELECT m.relative_path FROM $t m JOIN " . Installer::table('snapshots') .
                " s ON s.id=m.snapshot WHERE s.source=%s AND m.checksum=%s AND m.verified=1 LIMIT 1",$source,$hash));
            $relative = $existing && self::safe($existing,$connection->store()) && is_file("$base/$existing")
                ? $existing : $folder . '/' . $hash . '.' . self::TYPES[$mime];
            $file = "$base/$relative";
            // Reserve the destination first so cancellation can reclaim an interrupted write.
            SnapshotStore::execute("UPDATE $t SET relative_path=%s WHERE snapshot=%d AND alias_hash=%s AND verified=0",
                $relative,$id,$row['alias_hash']);
            if (!file_exists($file)) {
                $tmp = $file . '.tmp';
                if (is_link($tmp) || is_link($file)) throw new \RuntimeException('Unsafe media destination.');
                try {
                    if (file_put_contents($tmp,$body,LOCK_EX) !== strlen($body) || hash_file('sha256',$tmp) !== $hash
                        || !rename($tmp,$file)) throw new \RuntimeException('Could not safely write media.');
                } finally {
                    if (is_file($tmp)) unlink($tmp);
                }
            }
            if (is_link($file) || hash_file('sha256',$file) !== $hash) throw new \RuntimeException('Stored file checksum mismatch.');
            if (!SnapshotStore::execute("UPDATE $t SET mime=%s,relative_path=%s,checksum=%s,bytes=%d,verified=1 WHERE snapshot=%d AND alias_hash=%s",
                $mime,$relative,$hash,strlen($body),$id,$row['alias_hash'])) throw new \RuntimeException('Media registry write failed.');
        }
        return true;
    }

    private static function safe(string $path, SnapshotStore $store): bool
    {
        $dir = Installer::directory();
        if (is_link($dir)) return false;
        foreach (explode('/',dirname($path)) as $segment) {
            $dir .= '/' . $segment;
            if ($segment==='..' || is_link($dir)) return false;
        }
        return str_starts_with($path,$store->environment.'/')
            && preg_match('~^(production|staging)/(images|pdf)/(categories|series|products|applications|banners)/'
                . substr($store->source(),0,24) . '/[a-f0-9]{64}\.(pdf|jpg|png|bmp|webp|avif|gif)$~D',$path)
            && !is_link(Installer::directory().'/'.$path);
    }

    public static function verify(int $id, SnapshotStore $store): bool
    {
        global $wpdb;
        $t = Installer::table('media');
        $rows = $wpdb->get_results("SELECT DISTINCT relative_path,checksum,bytes,verified FROM $t WHERE snapshot=$id");
        if (!$rows) return false;
        foreach ($rows as $row) {
            $path = Installer::directory() . '/' . $row->relative_path;
            if (!$row->verified || !self::safe($row->relative_path,$store) || !is_file($path)
                || filesize($path) !== (int)$row->bytes || hash_file('sha256',$path) !== $row->checksum) return false;
        }
        return true;
    }

    public static function localize(int $id, SnapshotStore $store, array $data): array
    {
        global $wpdb;
        $refs = self::references($data);
        $paths = [];
        $t = Installer::table('media');
        foreach (array_chunk(array_keys($refs), 200) as $chunk) {
            $hashes = implode(',',array_fill(0,count($chunk),'%s'));
            $rows = $wpdb->get_results($wpdb->prepare("SELECT alias_path,relative_path,bytes FROM $t
                WHERE snapshot=$id AND verified=1 AND alias_hash IN ($hashes)", ...array_map(static fn($s)=>hash('sha256',$s),$chunk)));
            foreach ($rows as $row) {
                $path = Installer::directory() . '/' . $row->relative_path;
                if (self::safe($row->relative_path,$store) && is_file($path) && filesize($path) === (int)$row->bytes) {
                    $paths[$row->alias_path] = wp_get_upload_dir()['baseurl'].'/superworld-catalog/'.$row->relative_path;
                }
            }
        }
        self::walk($data,static fn($url)=>$paths[$url] ?? throw new \RuntimeException('Local snapshot file is missing.'));
        return $data;
    }

    public static function collect(int $id, SnapshotStore $store): bool
    {
        global $wpdb;
        $t = Installer::table('media');
        $rows = $wpdb->get_results("SELECT alias_hash,relative_path FROM $t WHERE snapshot=$id LIMIT 100");
        foreach ($rows as $row) {
            $path = $row->relative_path;
            if (self::safe($path,$store) && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE relative_path=%s AND snapshot<>%d LIMIT 1",$path,$id))
                && !$wpdb->last_error && is_file(Installer::directory().'/'.$path)) {
                if (!@unlink(Installer::directory().'/'.$path)) throw new \RuntimeException('Retired file cleanup failed.');
            }
            $tmp = Installer::directory().'/'.$path.'.tmp';
            if (self::safe($path,$store) && !is_link($tmp) && is_file($tmp)) @unlink($tmp);
            SnapshotStore::execute("DELETE FROM $t WHERE snapshot=%d AND alias_hash=%s", $id,$row->alias_hash);
        }
        return count($rows) < 100;
    }
}
