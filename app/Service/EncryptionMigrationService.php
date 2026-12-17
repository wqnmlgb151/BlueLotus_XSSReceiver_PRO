<?php
namespace App\Service;

use App\Helper\Crypto;
use App\Storage\RecordId;

/**
 * 将旧格式（无加密 / RC4 / AES-CTR）与已有 v2 数据迁移到 BLS2 认证加密。
 * 所有写入使用同目录临时文件 + 原子 rename；备份目录带 SHA-256 清单。
 */
class EncryptionMigrationService
{
    private string $dataPath;
    private string $myJsPath;
    private string $templatePath;
    private array $source;
    private string $targetPass;

    /**
     * @param array $source ['enable'=>bool, 'pass'=>string, 'type'=>string]
     */
    public function __construct(string $dataPath, string $myJsPath, string $templatePath, array $source, string $targetPass)
    {
        $this->dataPath = rtrim(self::resolvePath($dataPath), '/\\');
        $this->myJsPath = rtrim(self::resolvePath($myJsPath), '/\\');
        $this->templatePath = rtrim(self::resolvePath($templatePath), '/\\');
        $this->source = [
            'enable' => !empty($source['enable']),
            'pass' => (string) ($source['pass'] ?? ''),
            'type' => (string) ($source['type'] ?? 'RC4'),
        ];
        $this->targetPass = $targetPass;
    }

    private static function resolvePath(string $path): string
    {
        if (strpos($path, '/') === 0 || (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Za-z]:[\\\\\\/]/', $path))) {
            return $path;
        }
        return dirname(__DIR__, 2) . '/' . $path;
    }

    /** 扫描待迁移和已迁移文件。 */
    public function scan(): array
    {
        $items = [];
        $records = glob($this->dataPath . '/*.php');
        if (is_array($records)) {
            sort($records, SORT_STRING);
            foreach ($records as $file) {
                $id = basename($file, '.php');
                if (RecordId::isValid($id)) {
                    $items[] = $this->inspect('record', $file, 'data/' . basename($file));
                }
            }
        }
        $forbidden = $this->dataPath . '/forbiddenIPList.dat';
        if (is_file($forbidden)) {
            $items[] = $this->inspect('forbidden', $forbidden, 'data/' . basename($forbidden));
        }
        foreach ([[$this->myJsPath, 'myjs'], [$this->templatePath, 'template']] as [$dir, $scope]) {
            $jsFiles = glob($dir . '/*.js');
            if (!is_array($jsFiles)) {
                continue;
            }
            sort($jsFiles, SORT_STRING);
            foreach ($jsFiles as $js) {
                $name = basename($js, '.js');
                $desc = $dir . '/' . $name . '.desc';
                if (is_file($desc)) {
                    $items[] = $this->inspect('desc', $desc, $scope . '/' . $name . '.desc');
                }
            }
        }
        // JS 模板版本快照中的描述同样使用 Crypto 加密，需一并纳入迁移。
        $versionDescs = glob($this->dataPath . '/template-versions/*/*/v-*.desc');
        if (is_array($versionDescs)) {
            sort($versionDescs, SORT_STRING);
            foreach ($versionDescs as $desc) {
                if (!preg_match('/\Av-[0-9]{8}-[0-9]{6}-[0-9a-f]{8}\.desc\z/', basename($desc))) {
                    continue;
                }
                $relative = substr(str_replace('\\', '/', $desc), strlen(str_replace('\\', '/', $this->dataPath)) + 1);
                $items[] = $this->inspect('desc', $desc, $relative);
            }
        }
        return $items;
    }

    private function inspect(string $kind, string $path, string $backupRelative): array
    {
        $item = [
            'kind' => $kind,
            'path' => $path,
            'backup_relative' => $backupRelative,
            'status' => 'invalid',
            'reason' => '',
        ];
        $raw = @file_get_contents($path);
        if ($raw === false) {
            $item['reason'] = 'unreadable';
            return $item;
        }
        if ($kind === 'record') {
            if (strncmp($raw, '<?php exit();?>', 15) !== 0) {
                $item['reason'] = 'missing record prefix';
                return $item;
            }
            $raw = substr($raw, 15);
        }
        $isV2 = strncmp($raw, Crypto::V2_PREFIX, strlen(Crypto::V2_PREFIX)) === 0;
        if ($isV2) {
            $plain = Crypto::decryptV2($raw, $this->source['pass']);
            if ($plain === null) {
                $item['reason'] = 'v2 decryption failed';
                return $item;
            }
            $valid = $this->isValidPlain($kind, $plain);
            if (!$valid) {
                $item['reason'] = 'invalid plaintext';
                return $item;
            }
            $item['status'] = ($this->source['pass'] === $this->targetPass) ? 'already_v2' : 'pending';
            if ($item['status'] === 'pending') {
                $item['reason'] = 'v2 passphrase change';
            }
            return $item;
        }
        $plain = Crypto::decryptLegacy($raw, $this->source['enable'], $this->source['pass'], $this->source['type']);
        if (!$this->isValidPlain($kind, $plain)) {
            $item['reason'] = 'legacy decryption or validation failed';
            return $item;
        }
        $item['status'] = 'pending';
        $item['reason'] = 'legacy';
        return $item;
    }

    private function isValidPlain(string $kind, string $plain): bool
    {
        if ($kind === 'record') {
            $decoded = json_decode($plain, true);
            return is_array($decoded) && isset($decoded['request_time']);
        }
        if ($kind === 'forbidden') {
            if ($plain === '') {
                return true;
            }
            return is_array(json_decode($plain, true));
        }
        // desc: 必须为有效 UTF-8（错误密钥通常产生非法字节）
        return json_encode($plain) !== false;
    }

    public static function summarize(array $items): array
    {
        $summary = ['total' => count($items), 'pending' => 0, 'already_v2' => 0, 'invalid' => 0, 'by_kind' => [], 'invalid_items' => []];
        foreach ($items as $item) {
            $kind = $item['kind'];
            if (!isset($summary['by_kind'][$kind])) {
                $summary['by_kind'][$kind] = ['pending' => 0, 'already_v2' => 0, 'invalid' => 0];
            }
            $summary[$item['status']]++;
            $summary['by_kind'][$kind][$item['status']]++;
            if ($item['status'] === 'invalid') {
                $summary['invalid_items'][] = ['path' => $item['backup_relative'], 'reason' => $item['reason']];
            }
        }
        return $summary;
    }

    /**
     * 备份待迁移条目（含已存在清单时的续跑校验），写入 manifest.json。
     */
    public function backup(array $items, string $backupDir): array
    {
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0777, true) && !is_dir($backupDir)) {
            throw new \RuntimeException('Cannot create backup directory');
        }
        $manifestPath = $backupDir . '/manifest.json';
        $entries = [];
        if (is_file($manifestPath)) {
            $existing = json_decode((string) @file_get_contents($manifestPath), true);
            if (!is_array($existing) || !isset($existing['entries']) || !is_array($existing['entries'])) {
                throw new \RuntimeException('Existing backup manifest is invalid');
            }
            foreach ($existing['entries'] as $entry) {
                if (!isset($entry['path'], $entry['backup'], $entry['sha256'])) {
                    throw new \RuntimeException('Existing backup manifest entry is invalid');
                }
                $entries[$entry['path']] = $entry;
            }
        }
        foreach ($items as $item) {
            if ($item['status'] !== 'pending') {
                continue;
            }
            $path = $item['path'];
            if (isset($entries[$path])) {
                $backupFile = $backupDir . '/' . $entries[$path]['backup'];
                if (!is_file($backupFile) || hash_file('sha256', $backupFile) !== $entries[$path]['sha256']) {
                    throw new \RuntimeException('Existing backup file verification failed: ' . $entries[$path]['backup']);
                }
                continue;
            }
            $source = @file_get_contents($path);
            if ($source === false) {
                throw new \RuntimeException('Cannot read file for backup: ' . $item['backup_relative']);
            }
            $relative = $item['backup_relative'];
            $target = $backupDir . '/' . $relative;
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create backup subdirectory');
            }
            if (@file_put_contents($target, $source) === false) {
                throw new \RuntimeException('Cannot write backup file: ' . $relative);
            }
            $hash = hash('sha256', $source);
            if (hash_file('sha256', $target) !== $hash) {
                throw new \RuntimeException('Backup verification failed: ' . $relative);
            }
            $entries[$path] = [
                'path' => $path,
                'backup' => $relative,
                'kind' => $item['kind'],
                'sha256' => $hash,
                'size' => strlen($source),
            ];
        }
        $manifest = [
            'version' => 1,
            'created_at' => date('c'),
            'source' => ['enable' => $this->source['enable'], 'type' => $this->source['type']],
            'target' => 'BLS2',
            'entries' => array_values($entries),
        ];
        $this->atomicWrite($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
        return $manifest;
    }

    /**
     * 执行迁移；返回 ['migrated'=>int, 'skipped'=>int, 'failed'=>array]。
     */
    public function migrate(array $items): array
    {
        $result = ['migrated' => 0, 'skipped' => 0, 'failed' => []];
        foreach ($items as $item) {
            if ($item['status'] === 'already_v2') {
                $result['skipped']++;
                continue;
            }
            if ($item['status'] !== 'pending') {
                $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => $item['reason']];
                continue;
            }
            $raw = @file_get_contents($item['path']);
            if ($raw === false) {
                $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => 'unreadable'];
                continue;
            }
            $prefix = '';
            if ($item['kind'] === 'record') {
                if (strncmp($raw, '<?php exit();?>', 15) !== 0) {
                    $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => 'missing record prefix'];
                    continue;
                }
                $prefix = substr($raw, 0, 15);
                $raw = substr($raw, 15);
            }
            if (strncmp($raw, Crypto::V2_PREFIX, strlen(Crypto::V2_PREFIX)) === 0) {
                $plain = Crypto::decryptV2($raw, $this->source['pass']);
            } else {
                $plain = Crypto::decryptLegacy($raw, $this->source['enable'], $this->source['pass'], $this->source['type']);
            }
            if ($plain === null || !$this->isValidPlain($item['kind'], $plain)) {
                $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => 'decrypt or validation failed'];
                continue;
            }
            $encrypted = Crypto::encryptV2($plain, $this->targetPass);
            if ($encrypted === null) {
                $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => 'encryption failed'];
                continue;
            }
            try {
                $this->atomicWrite($item['path'], $prefix . $encrypted);
                $result['migrated']++;
            } catch (\Throwable $e) {
                $result['failed'][] = ['path' => $item['backup_relative'], 'reason' => 'write failed'];
            }
        }
        return $result;
    }

    /**
     * 从备份目录恢复原文件；先校验全部备份哈希，再逐个原子恢复。
     */
    public function restore(string $backupDir): array
    {
        $manifestPath = $backupDir . '/manifest.json';
        $manifest = json_decode((string) @file_get_contents($manifestPath), true);
        if (!is_array($manifest) || !isset($manifest['entries']) || !is_array($manifest['entries'])) {
            throw new \RuntimeException('Backup manifest is missing or invalid');
        }
        $result = ['restored' => 0, 'failed' => []];
        $verified = [];
        foreach ($manifest['entries'] as $entry) {
            if (!isset($entry['path'], $entry['backup'], $entry['sha256'])
                || !is_string($entry['path']) || !is_string($entry['backup']) || !is_string($entry['sha256'])) {
                throw new \RuntimeException('Backup manifest entry is invalid');
            }
            if (strpos($entry['backup'], '..') !== false || strpos($entry['backup'], ':') !== false || strpos($entry['backup'], '\\') !== false) {
                throw new \RuntimeException('Unsafe backup path in manifest');
            }
            $backupFile = $backupDir . '/' . $entry['backup'];
            if (!is_file($backupFile) || !hash_equals($entry['sha256'], (string) hash_file('sha256', $backupFile))) {
                $result['failed'][] = ['path' => $entry['backup'], 'reason' => 'backup hash mismatch'];
                continue;
            }
            $verified[] = [$entry['path'], $backupFile, $entry['sha256'], $entry['backup']];
        }
        if (count($result['failed']) > 0) {
            return $result;
        }
        foreach ($verified as [$path, $backupFile, $sha, $label]) {
            $contents = @file_get_contents($backupFile);
            if ($contents === false) {
                $result['failed'][] = ['path' => $label, 'reason' => 'backup unreadable'];
                continue;
            }
            try {
                $this->atomicWrite($path, $contents);
                if (!hash_equals($sha, (string) hash_file('sha256', $path))) {
                    $result['failed'][] = ['path' => $label, 'reason' => 'restored hash mismatch'];
                    continue;
                }
                $result['restored']++;
            } catch (\Throwable $e) {
                $result['failed'][] = ['path' => $label, 'reason' => 'restore write failed'];
            }
        }
        return $result;
    }

    private function atomicWrite(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new \RuntimeException('Directory unavailable');
        }
        $tmp = $dir . '/.migrate-' . bin2hex(random_bytes(12)) . '.tmp';
        $handle = @fopen($tmp, 'xb');
        if ($handle === false) {
            throw new \RuntimeException('Temporary file creation failed');
        }
        $ok = @fwrite($handle, $contents) === strlen($contents);
        $ok = @fflush($handle) && $ok;
        $ok = fclose($handle) && $ok;
        if (!$ok) {
            @unlink($tmp);
            throw new \RuntimeException('Write failed');
        }
        $renamed = @rename($tmp, $path);
        // Windows may briefly reject replacing a newly written file (sharing/AV scan); retry before failing.
        for ($attempt = 0; !$renamed && $attempt < 4; $attempt++) {
            usleep(20000);
            $renamed = @rename($tmp, $path);
        }
        if (!$renamed) {
            @unlink($tmp);
            throw new \RuntimeException('Atomic replace failed');
        }
    }
}
