<?php
declare(strict_types=1);

namespace Superworld\Core\Core;

/** Stable request-local URL namespaces shared by every API island type. */
final class ComponentKeys
{
    private static array $used = [];

    public static function allocate(string $base): string
    {
        $key = $base;
        $suffix = 1;
        while (isset(self::$used[$key])) {
            $key = $base . '-' . ++$suffix;
        }
        self::$used[$key] = true;
        return $key;
    }
}
