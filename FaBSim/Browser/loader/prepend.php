<?php
// Browser build shims: settings the server would normally provide, and APCu in userland.
putenv('FAB_ROGUELIKE_CONTENT_PACK_1=1');
putenv('DEVENV=true');
if (!function_exists('apcu_store')) {
    function __apcu_path(string $key): string { @mkdir('/tmp/apcu', 0777, true); return '/tmp/apcu/' . md5($key); }
    function apcu_enabled(): bool { return true; }
    function apcu_fetch($key, &$success = null) {
        $file = __apcu_path((string)$key);
        if (!is_file($file)) { $success = false; return false; }
        [$expires, $value] = unserialize(file_get_contents($file));
        if ($expires && $expires < time()) { @unlink($file); $success = false; return false; }
        $success = true; return $value;
    }
    function apcu_store($key, $value = null, int $ttl = 0) {
        if (is_array($key)) { foreach ($key as $k => $v) apcu_store($k, $v, $ttl); return []; }
        return file_put_contents(__apcu_path((string)$key), serialize([$ttl ? time() + $ttl : 0, $value])) !== false;
    }
    function apcu_add($key, $value = null, int $ttl = 0) { apcu_fetch($key, $ok); return $ok ? false : apcu_store($key, $value, $ttl); }
    function apcu_exists($key) { apcu_fetch($key, $ok); return $ok; }
    function apcu_delete($key) { return @unlink(__apcu_path((string)$key)); }
    function apcu_inc($key, int $step = 1, &$success = null, int $ttl = 0) { $v = intval(apcu_fetch($key, $ok)) + $step; $success = apcu_store($key, $v, $ttl); return $v; }
}
if (!empty($_SERVER['SCRIPT_FILENAME'])) chdir(dirname($_SERVER['SCRIPT_FILENAME']));
if (!function_exists('shmop_open')) {
    // Shared-memory update cache, kept as small files instead.
    final class __ShmopBlock { public function __construct(public string $file, public int $size) {} }
    function shmop_open($key, string $mode, int $permissions, int $size) {
        @mkdir('/tmp/shmop', 0777, true); $file = '/tmp/shmop/' . $key;
        if (($mode === 'a' || $mode === 'w') && !is_file($file)) return false;
        if ($mode === 'c' && !is_file($file)) file_put_contents($file, str_repeat("\0", $size));
        return new __ShmopBlock($file, $size ?: filesize($file));
    }
    function shmop_read($block, int $offset, int $size): string { return rtrim(substr((string)@file_get_contents($block->file), $offset, $size), "\0"); }
    function shmop_write($block, string $data, int $offset): int {
        $current = str_pad((string)@file_get_contents($block->file), $block->size, "\0");
        file_put_contents($block->file, substr_replace($current, $data, $offset, strlen($data))); return strlen($data);
    }
    function shmop_size($block): int { return $block->size ?: filesize($block->file); }
    function shmop_delete($block): bool { return @unlink($block->file); }
    function shmop_close($block): void {}
}
