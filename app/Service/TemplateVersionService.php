<?php
namespace App\Service;

use App\Helper\Crypto;

/**
 * 公共模板 / 我的 JS 的文件版版本管理。
 * 当前文件仍保持 {name}.js / {name}.desc；版本快照与元数据存放在
 * DATA_PATH/template-versions/{scope}/{sha256(scope+"\0"+name)}/。
 */
class TemplateVersionService
{
    private const NAME_REGEX = '/(?!((^(con)$)|^(con)\..*|(^(prn)$)|^(prn)\..*|(^(aux)$)|^(aux)\..*|(^(nul)$)|(^(nul)\..*)|(^(com)[1-9]$)|^(com)[1-9]\..*|(^(lpt)[1-9]$)|^(lpt)[1-9]\..*)|^\s+|.*\s$)(^[^\/\\\:\*\?\"\<\>\|]{1,255}$)/';
    private const VERSION_REGEX = '/\A[0-9]{8}-[0-9]{6}-[0-9a-f]{8}\z/';
    private const DEFAULT_LIMIT = 20;

    private string $scope;
    private string $baseDir;
    private string $versionsRoot;
    private string $scopeDir;
    private int $limit;

    public function __construct(string $scope, string $basePath, string $dataPath, ?int $limit = null)
    {
        if ($scope !== 'template' && $scope !== 'myjs') {
            throw new \InvalidArgumentException('Invalid template scope');
        }
        $this->scope = $scope;
        $this->baseDir = rtrim(self::resolvePath($basePath), '/\\');
        $this->versionsRoot = rtrim(self::resolvePath($dataPath), '/\\') . '/template-versions';
        $this->scopeDir = $this->versionsRoot . '/' . $scope;
        $this->limit = ($limit !== null && $limit > 0) ? $limit : self::DEFAULT_LIMIT;
    }

    private static function resolvePath(string $path): string
    {
        if (strpos($path, '/') === 0 || (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Za-z]:[\\\\\\/]/', $path))) {
            return $path;
        }
        return dirname(__DIR__, 2) . '/' . $path;
    }

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_REGEX, $name) === 1;
    }

    public static function isValidVersionId(string $versionId): bool
    {
        return preg_match(self::VERSION_REGEX, $versionId) === 1;
    }

    public function listHistory(string $name): array
    {
        if (!self::isValidName($name)) {
            return [];
        }
        try {
            [$exists, $meta] = $this->readMeta($name);
            if (!$exists) {
                return [];
            }
            if ($meta === null) {
                error_log('XSSReceiver: template version metadata invalid');
                return [];
            }
            $out = [];
            foreach ($meta['versions'] as $version) {
                if (!is_array($version) || !isset($version['id']) || !is_string($version['id'])) {
                    continue;
                }
                $out[] = [
                    'id' => $version['id'],
                    'created_at' => (string) ($version['created_at'] ?? ''),
                    'operation' => (string) ($version['operation'] ?? ''),
                    'js_bytes' => (int) ($version['js_bytes'] ?? 0),
                    'desc_bytes' => (int) ($version['desc_bytes'] ?? 0),
                    'is_current' => $version['id'] === ($meta['current_version'] ?? ''),
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version history read failed');
            return [];
        }
    }

    public function getVersion(string $name, string $versionId): ?array
    {
        if (!self::isValidName($name) || !self::isValidVersionId($versionId)) {
            return null;
        }
        try {
            [$exists, $meta] = $this->readMeta($name);
            if (!$exists || $meta === null) {
                return null;
            }
            $entry = $this->findVersion($meta, $versionId);
            if ($entry === null) {
                return null;
            }
            $paths = $this->snapshotPaths($name, $versionId);
            if (!is_file($paths['js']) || !is_file($paths['desc'])) {
                return null;
            }
            $content = @file_get_contents($paths['js']);
            $descStored = @file_get_contents($paths['desc']);
            if ($content === false || $descStored === false) {
                error_log('XSSReceiver: template version snapshot unreadable');
                return null;
            }
            $desc = Crypto::decryptChecked($descStored);
            return [
                'id' => $versionId,
                'content' => $content,
                'description' => $desc === null ? '' : $desc,
                'created_at' => (string) ($entry['created_at'] ?? ''),
                'operation' => (string) ($entry['operation'] ?? ''),
                'is_current' => $versionId === ($meta['current_version'] ?? ''),
            ];
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version read failed');
            return null;
        }
    }

    public function add(string $name, string $desc, string $content): bool
    {
        if (!self::isValidName($name)) {
            return false;
        }
        try {
            return $this->withLock(function () use ($name, $desc, $content) {
                return $this->saveEntryLocked($name, $desc, $content, 'add', true);
            });
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version add failed');
            return false;
        }
    }

    public function modify(string $oldName, string $name, string $desc, string $content): bool
    {
        if (!self::isValidName($oldName) || !self::isValidName($name)) {
            return false;
        }
        try {
            return $this->withLock(function () use ($oldName, $name, $desc, $content) {
                if ($oldName === $name) {
                    return $this->saveEntryLocked($name, $desc, $content, 'modify', true);
                }
                if (!is_file($this->currentPath($oldName, 'js'))) {
                    return false;
                }
                if (!$this->saveEntryLocked($name, $desc, $content, 'rename', true, ['renamed_from' => $oldName])) {
                    return false;
                }
                if (is_file($this->currentPath($oldName, 'desc')) && !@unlink($this->currentPath($oldName, 'desc'))) {
                    error_log('XSSReceiver: template rename old description cleanup failed');
                }
                if (!@unlink($this->currentPath($oldName, 'js'))) {
                    error_log('XSSReceiver: template rename old file cleanup failed');
                    return false;
                }
                $this->removeDir($this->entryDir($oldName));
                return true;
            });
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version modify failed');
            return false;
        }
    }

    public function restore(string $name, string $versionId): bool
    {
        if (!self::isValidName($name) || !self::isValidVersionId($versionId)) {
            return false;
        }
        try {
            return $this->withLock(function () use ($name, $versionId) {
                [$exists, $meta] = $this->readMeta($name);
                if (!$exists || $meta === null || $this->findVersion($meta, $versionId) === null) {
                    return false;
                }
                $paths = $this->snapshotPaths($name, $versionId);
                if (!is_file($paths['js']) || !is_file($paths['desc'])) {
                    return false;
                }
                $content = @file_get_contents($paths['js']);
                $descStored = @file_get_contents($paths['desc']);
                if ($content === false || $descStored === false) {
                    return false;
                }
                $desc = Crypto::decryptChecked($descStored);
                if ($desc === null) {
                    error_log('XSSReceiver: template version description decrypt failed');
                    return false;
                }
                return $this->saveEntryLocked($name, $desc, $content, 'restore', true);
            });
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version restore failed');
            return false;
        }
    }

    public function delete(string $name): bool
    {
        if (!self::isValidName($name)) {
            return false;
        }
        try {
            return $this->withLock(function () use ($name) {
                $js = $this->currentPath($name, 'js');
                if (!is_file($js)) {
                    return false;
                }
                if (is_file($this->currentPath($name, 'desc'))) {
                    @unlink($this->currentPath($name, 'desc'));
                }
                if (!@unlink($js)) {
                    error_log('XSSReceiver: template delete failed');
                    return false;
                }
                $this->removeDir($this->entryDir($name));
                return true;
            });
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version delete failed');
            return false;
        }
    }

    public function clearAll(): bool
    {
        try {
            return $this->withLock(function () {
                $success = true;
                foreach (['desc', 'js'] as $ext) {
                    $files = glob($this->baseDir . '/*.' . $ext);
                    if ($files === false) {
                        $success = false;
                        continue;
                    }
                    foreach ($files as $file) {
                        if (is_file($file) && !@unlink($file)) {
                            $success = false;
                            error_log('XSSReceiver: template clear failed');
                        }
                    }
                }
                if (!$this->removeDir($this->scopeDir)) {
                    $success = false;
                }
                return $success;
            });
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version clear failed');
            return false;
        }
    }

    /**
     * 在已持有锁的情况下写入版本快照与当前文件。
     */
    private function saveEntryLocked(
        string $name,
        string $desc,
        string $content,
        string $operation,
        bool $captureLegacy,
        array $extra = []
    ): bool {
        if (!is_dir($this->baseDir)) {
            error_log('XSSReceiver: template directory unavailable');
            return false;
        }
        $descStored = Crypto::encryptChecked($desc);
        if ($descStored === null) {
            error_log('XSSReceiver: template description encryption failed');
            return false;
        }
        [$metaExists, $meta] = $this->readMeta($name);
        if ($metaExists && $meta === null) {
            error_log('XSSReceiver: template version metadata invalid');
            return false;
        }
        $entryDir = $this->entryDir($name);
        $entryWasEmpty = !is_dir($entryDir);
        $currentJs = $this->currentPath($name, 'js');
        $currentDesc = $this->currentPath($name, 'desc');
        $hadCurrent = is_file($currentJs) || is_file($currentDesc);
        $oldCurrentJs = is_file($currentJs) ? @file_get_contents($currentJs) : null;
        $oldCurrentDesc = is_file($currentDesc) ? @file_get_contents($currentDesc) : null;
        if ($oldCurrentJs === false || $oldCurrentDesc === false) {
            error_log('XSSReceiver: template current file unreadable');
            return false;
        }
        $createdSnapshots = [];
        $createdLegacy = false;
        $metaCreated = false;
        try {
            if ($meta === null) {
                $meta = ['schema' => 1, 'scope' => $this->scope, 'name' => $name, 'current_version' => null, 'versions' => []];
                if ($captureLegacy && $hadCurrent) {
                    $legacyJs = $oldCurrentJs === null ? '' : $oldCurrentJs;
                    $legacyDesc = $oldCurrentDesc;
                    if ($legacyDesc === null) {
                        $legacyDesc = Crypto::encryptChecked('');
                        if ($legacyDesc === null) {
                            return false;
                        }
                    }
                    $legacyId = $this->newVersionId($meta);
                    if (!$this->writeSnapshot($name, $legacyId, $legacyJs, $legacyDesc)) {
                        return false;
                    }
                    $createdSnapshots[] = $legacyId;
                    $createdLegacy = true;
                    $meta['current_version'] = $legacyId;
                    $meta['versions'][] = [
                        'id' => $legacyId,
                        'created_at' => date('c'),
                        'operation' => 'legacy',
                        'js_bytes' => strlen($legacyJs),
                        'desc_bytes' => strlen($legacyDesc),
                    ];
                }
            }
            $entryExisted = $hadCurrent || $metaExists || count($meta['versions']) > 0;
            if ($operation === 'add') {
                $operation = $entryExisted ? 'modify' : 'create';
            }
            $newId = $this->newVersionId($meta);
            if (!$this->writeSnapshot($name, $newId, $content, $descStored)) {
                $this->cleanupNewEntry($name, $createdSnapshots, $entryWasEmpty);
                return false;
            }
            $createdSnapshots[] = $newId;
            if (!$this->writeCurrentFiles($name, $content, $descStored, $oldCurrentJs, $oldCurrentDesc)) {
                $this->cleanupNewEntry($name, $createdSnapshots, $entryWasEmpty);
                return false;
            }
            $record = [
                'id' => $newId,
                'created_at' => date('c'),
                'operation' => $operation,
                'js_bytes' => strlen($content),
                'desc_bytes' => strlen($descStored),
            ];
            foreach ($extra as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $record[$key] = $value;
                }
            }
            array_unshift($meta['versions'], $record);
            $meta['current_version'] = $newId;
            $this->trimVersions($meta);
            $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if ($metaJson === false || !$this->atomicWrite($this->metaPath($name), $metaJson . "\n")) {
                $this->restoreCurrentFiles($currentJs, $currentDesc, $oldCurrentJs, $oldCurrentDesc);
                $this->cleanupNewEntry($name, $createdSnapshots, $entryWasEmpty || $createdLegacy || !$metaExists);
                return false;
            }
            $metaCreated = true;
            return true;
        } catch (\Throwable $e) {
            error_log('XSSReceiver: template version save failed');
            return false;
        } finally {
            unset($metaCreated);
        }
    }

    private function writeCurrentFiles(
        string $name,
        string $content,
        string $descStored,
        ?string $oldJs,
        ?string $oldDesc
    ): bool {
        $js = $this->currentPath($name, 'js');
        $desc = $this->currentPath($name, 'desc');
        if (!$this->atomicWrite($js, $content)) {
            return false;
        }
        if (!$this->atomicWrite($desc, $descStored)) {
            $this->restoreCurrentFiles($js, $desc, $oldJs, $oldDesc);
            return false;
        }
        return true;
    }

    private function restoreCurrentFiles(string $js, string $desc, ?string $oldJs, ?string $oldDesc): void
    {
        if ($oldJs === null) {
            if (is_file($js)) {
                @unlink($js);
            }
        } else {
            $this->atomicWrite($js, $oldJs);
        }
        if ($oldDesc === null) {
            if (is_file($desc)) {
                @unlink($desc);
            }
        } else {
            $this->atomicWrite($desc, $oldDesc);
        }
    }

    private function cleanupNewEntry(string $name, array $snapshotIds, bool $removeEntryDir): void
    {
        foreach ($snapshotIds as $id) {
            if (!self::isValidVersionId($id)) {
                continue;
            }
            $paths = $this->snapshotPaths($name, $id);
            if (is_file($paths['js'])) {
                @unlink($paths['js']);
            }
            if (is_file($paths['desc'])) {
                @unlink($paths['desc']);
            }
        }
        if ($removeEntryDir && !is_file($this->metaPath($name))) {
            $this->removeDir($this->entryDir($name));
        }
    }

    private function trimVersions(array &$meta): void
    {
        while (count($meta['versions']) > $this->limit) {
            $removed = array_pop($meta['versions']);
            $id = is_array($removed) && isset($removed['id']) && is_string($removed['id']) ? $removed['id'] : '';
            if ($id !== '' && $id !== ($meta['current_version'] ?? '') && self::isValidVersionId($id)) {
                $paths = $this->snapshotPaths($meta['name'], $id);
                if (is_file($paths['js'])) {
                    @unlink($paths['js']);
                }
                if (is_file($paths['desc'])) {
                    @unlink($paths['desc']);
                }
            }
        }
    }

    private function findVersion(array $meta, string $versionId): ?array
    {
        foreach ($meta['versions'] as $version) {
            if (is_array($version) && isset($version['id']) && $version['id'] === $versionId) {
                return $version;
            }
        }
        return null;
    }

    private function newVersionId(array $meta): string
    {
        $existing = [];
        foreach ($meta['versions'] as $version) {
            if (is_array($version) && isset($version['id']) && is_string($version['id'])) {
                $existing[$version['id']] = true;
            }
        }
        for ($i = 0; $i < 20; $i++) {
            $id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
            if (!isset($existing[$id])) {
                return $id;
            }
            usleep(1000);
        }
        throw new \RuntimeException('Cannot generate unique version id');
    }

    private function writeSnapshot(string $name, string $versionId, string $content, string $descStored): bool
    {
        $paths = $this->snapshotPaths($name, $versionId);
        if (!$this->atomicWrite($paths['js'], $content)) {
            return false;
        }
        if (!$this->atomicWrite($paths['desc'], $descStored)) {
            @unlink($paths['js']);
            return false;
        }
        return true;
    }

    private function atomicWrite(string $path, string $contents): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $dir . '/.tmp-' . bin2hex(random_bytes(12));
        $handle = @fopen($tmp, 'xb');
        if ($handle === false) {
            return false;
        }
        $ok = @fwrite($handle, $contents) === strlen($contents);
        $ok = @fflush($handle) && $ok;
        $ok = fclose($handle) && $ok;
        if (!$ok) {
            @unlink($tmp);
            return false;
        }
        $renamed = @rename($tmp, $path);
        for ($i = 0; !$renamed && $i < 4; $i++) {
            usleep(20000);
            $renamed = @rename($tmp, $path);
        }
        if (!$renamed) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * @return array{0:bool,1:?array} [meta 文件是否存在, 元数据或 null]
     */
    private function readMeta(string $name): array
    {
        $path = $this->metaPath($name);
        if (!is_file($path)) {
            return [false, null];
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return [true, null];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['schema'] ?? null) !== 1
            || !isset($data['versions']) || !is_array($data['versions'])
            || !isset($data['name']) || $data['name'] !== $name
            || ($data['scope'] ?? null) !== $this->scope) {
            return [true, null];
        }
        return [true, $data];
    }

    private function entryDir(string $name): string
    {
        return $this->scopeDir . '/' . hash('sha256', $this->scope . "\0" . $name);
    }

    private function metaPath(string $name): string
    {
        return $this->entryDir($name) . '/meta.json';
    }

    private function snapshotPaths(string $name, string $versionId): array
    {
        $dir = $this->entryDir($name);
        return [
            'js' => $dir . '/v-' . $versionId . '.js',
            'desc' => $dir . '/v-' . $versionId . '.desc',
        ];
    }

    private function currentPath(string $name, string $ext): string
    {
        return $this->baseDir . '/' . $name . '.' . $ext;
    }

    private function withLock(callable $fn)
    {
        if (!is_dir($this->versionsRoot) && !@mkdir($this->versionsRoot, 0777, true) && !is_dir($this->versionsRoot)) {
            throw new \RuntimeException('Cannot create template version directory');
        }
        $lockFile = $this->versionsRoot . '/.lock';
        $handle = @fopen($lockFile, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open template version lock');
        }
        if (!@flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new \RuntimeException('Cannot acquire template version lock');
        }
        try {
            return $fn();
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function removeDir(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            $success = true;
            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    if (!@rmdir($item->getPathname())) {
                        $success = false;
                    }
                } elseif (!@unlink($item->getPathname())) {
                    $success = false;
                }
            }
            if ($success && !@rmdir($dir)) {
                $success = false;
            }
            return $success;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
