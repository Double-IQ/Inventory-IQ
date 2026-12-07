<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$userId = iq_require_user();
$db = inventory_iq_database();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$repo = 'Double-IQ/Inventory-IQ';
$releaseApi = 'https://api.github.com/repos/' . $repo . '/releases/latest';
$dataDirectory = getenv('INVENTORY_IQ_DATA_DIR') ?: dirname(__DIR__) . '/storage';
$versionFile = rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'app-version.json';

function iq_update_request(string $url, ?string $destination = null): string
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required for application updates.');
    }
    $handle = curl_init($url);
    $options = [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_USERAGENT => 'Inventory-IQ-Updater',
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ];
    if ($destination !== null) {
        $file = fopen($destination, 'wb');
        if ($file === false) throw new RuntimeException('Unable to create the update download file.');
        $options[CURLOPT_FILE] = $file;
    } else {
        $options[CURLOPT_RETURNTRANSFER] = true;
    }
    curl_setopt_array($handle, $options);
    $result = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if (isset($file) && is_resource($file)) fclose($file);
    if ($result === false || $status < 200 || $status >= 300) {
        if ($destination !== null && is_file($destination)) @unlink($destination);
        throw new RuntimeException('GitHub update request failed (' . $status . '). ' . $error);
    }
    return is_string($result) ? $result : '';
}

function iq_latest_release(): array
{
    global $releaseApi;
    $json = iq_update_request($releaseApi);
    $release = json_decode($json, true);
    if (!is_array($release) || empty($release['tag_name']) || empty($release['zipball_url'])) {
        throw new RuntimeException('GitHub did not return a valid Inventory-IQ release.');
    }
    if (!preg_match('/^v[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/', (string)$release['tag_name'])) {
        throw new RuntimeException('The latest release has an invalid version tag.');
    }
    return $release;
}

function iq_installed_version(): string
{
    global $versionFile;
    if (!is_file($versionFile)) return '0.0.0';
    $data = json_decode((string)file_get_contents($versionFile), true);
    return is_array($data) && isset($data['version']) && is_string($data['version']) ? $data['version'] : '0.0.0';
}

function iq_update_allowed(string $path): bool
{
    if (str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('~(^|/)\.\.?(/|$)~', $path)) return false;
    foreach (['app/', 'api/', 'assets/', 'database/'] as $prefix) {
        if (str_starts_with($path, $prefix)) return true;
    }
    return in_array($path, [
        'index.php', 'login.php', 'setup.php', 'manifest.json', 'sw.js',
        'README.md',
    ], true);
}

function iq_update_cleanup(string $path): void
{
    if (!is_dir($path)) return;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }
    @rmdir($path);
}

try {
    if ($method === 'GET') {
        $release = iq_latest_release();
        $installed = iq_installed_version();
        $latest = ltrim((string)$release['tag_name'], 'v');
        iq_json([
            'installed_version' => $installed,
            'latest_version' => $latest,
            'update_available' => version_compare($latest, ltrim($installed, 'v'), '>'),
            'release_name' => (string)($release['name'] ?? $release['tag_name']),
            'release_notes' => (string)($release['body'] ?? ''),
            'release_url' => (string)($release['html_url'] ?? ''),
        ]);
    }

    if ($method !== 'POST') iq_json(['error' => 'Method not allowed.'], 405);
    iq_require_csrf();

    $release = iq_latest_release();
    $tag = (string)$release['tag_name'];
    $latest = ltrim($tag, 'v');
    if (!version_compare($latest, ltrim(iq_installed_version(), 'v'), '>')) {
        iq_json(['message' => 'Inventory-IQ is already up to date.', 'version' => $latest]);
    }
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('PHP ZipArchive is required. Enable the PHP ZIP extension in cPanel.');
    }
    if (!is_dir($dataDirectory) && !mkdir($dataDirectory, 0770, true) && !is_dir($dataDirectory)) {
        throw new RuntimeException('The private data directory is not writable.');
    }
    $updateLock = fopen(rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.update.lock', 'c');
    if ($updateLock === false || !flock($updateLock, LOCK_EX | LOCK_NB)) {
        if (is_resource($updateLock)) fclose($updateLock);
        throw new RuntimeException('Another application update is already running. Wait for it to finish and try again.');
    }

    $work = rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'update-' . bin2hex(random_bytes(8));
    if (!mkdir($work, 0700, true)) throw new RuntimeException('Unable to create a private update workspace.');
    $archivePath = $work . '/release.zip';
    $extractPath = $work . '/source';
    if (!mkdir($extractPath, 0700)) throw new RuntimeException('Unable to create update staging directory.');

    $zipUrl = (string)$release['zipball_url'];
    if (!str_starts_with($zipUrl, 'https://api.github.com/repos/' . $repo . '/')) {
        throw new RuntimeException('GitHub returned an unexpected release archive URL.');
    }
    iq_update_request($zipUrl, $archivePath);

    $zip = new ZipArchive();
    if ($zip->open($archivePath) !== true) throw new RuntimeException('The GitHub release archive is not a valid ZIP file.');
    $rootPrefix = '';
    $files = [];
    $expandedBytes = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!$stat || !is_string($stat['name'] ?? null)) continue;
        $name = str_replace('\\', '/', $stat['name']);
        $parts = explode('/', trim($name, '/'));
        if (count($parts) < 2 || $parts[0] === '' || $parts[0] === '.' || $parts[0] === '..') continue;
        if ($rootPrefix === '') $rootPrefix = $parts[0] . '/';
        if (!str_starts_with($name, $rootPrefix)) throw new RuntimeException('The release archive contains files outside its expected root folder.');
        $relative = substr($name, strlen($rootPrefix));
        if ($relative === '' || str_ends_with($relative, '/')) continue;
        $segments = explode('/', $relative);
        if (str_contains($relative, "\0") || str_contains($relative, ':') ||
            in_array('.', $segments, true) || in_array('..', $segments, true) || str_contains($relative, '//')) {
            throw new RuntimeException('The release archive contains an unsafe path.');
        }
        $opsys = 0;
        $attributes = 0;
        if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) &&
            $opsys === ZipArchive::OPSYS_UNIX &&
            (($attributes >> 16) & 0170000) === 0120000) {
            throw new RuntimeException('The release archive contains a symbolic link.');
        }
        if (isset($files[$relative])) throw new RuntimeException('The release archive contains duplicate file paths.');
        $expandedBytes += (int)($stat['size'] ?? 0);
        if ($expandedBytes > 100 * 1024 * 1024) throw new RuntimeException('The release archive exceeds the 100 MB extraction limit.');
        if (!iq_update_allowed($relative)) continue;
        $files[$relative] = $i;
    }
    if (!$files || !isset($files['index.php'], $files['api/update.php'])) {
        throw new RuntimeException('The release archive is missing required application files.');
    }

    $zip->extractTo($extractPath, array_values(array_map(
        static fn(int $index): string => $zip->getNameIndex($index),
        $files
    )));
    $zip->close();

    $sourceRoot = $extractPath . DIRECTORY_SEPARATOR . rtrim($rootPrefix, '/');
    if (!is_dir($sourceRoot)) throw new RuntimeException('The extracted release directory is missing.');

    $backupRoot = $work . '/previous';
    if (!mkdir($backupRoot, 0700)) throw new RuntimeException('Unable to create update rollback directory.');
    $installedFiles = [];
    try {
        foreach (array_keys($files) as $relative) {
            $source = $sourceRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $targetRoot = dirname(__DIR__);
            $target = $targetRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $targetCursor = $targetRoot;
            foreach (array_slice(explode('/', $relative), 0, -1) as $segment) {
                $targetCursor .= DIRECTORY_SEPARATOR . $segment;
                if (is_link($targetCursor)) {
                    throw new RuntimeException('The application contains a symbolic-link directory; refusing to install through it.');
                }
            }
            if (is_link($target)) {
                throw new RuntimeException('The application contains a symbolic-link file; refusing to replace it.');
            }
            if (!is_file($source) || is_link($source)) continue;
            $backup = $backupRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (is_file($target)) {
                if (!is_dir(dirname($backup))) mkdir(dirname($backup), 0700, true);
                if (!copy($target, $backup)) throw new RuntimeException('Unable to stage rollback copy for ' . $relative . '.');
            }
            $installedFiles[] = ['relative' => $relative, 'existed' => is_file($target)];
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                throw new RuntimeException('Unable to prepare application folder for ' . $relative . '.');
            }
            if (!copy($source, $target)) throw new RuntimeException('Unable to install application file ' . $relative . '.');
            @chmod($target, 0644);
        }
        $versionData = json_encode(['version' => $latest, 'tag' => $tag, 'installed_at' => gmdate(DATE_ATOM)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $versionTemp = $versionFile . '.tmp';
        if (file_put_contents($versionTemp, $versionData, LOCK_EX) === false || !rename($versionTemp, $versionFile)) {
            throw new RuntimeException('Application files were updated but the installed version could not be recorded.');
        }
    } catch (Throwable $installError) {
        $rollbackComplete = true;
        foreach (array_reverse($installedFiles) as $entry) {
            $relative = $entry['relative'];
            $target = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $backup = $backupRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if ($entry['existed']) {
                if (!is_file($backup) || !@copy($backup, $target)) $rollbackComplete = false;
            } elseif (is_file($target) && !@unlink($target)) {
                $rollbackComplete = false;
            }
        }
        if (!$rollbackComplete) {
            $preserveWorkspace = true;
            throw new RuntimeException(
                $installError->getMessage() . ' Automatic rollback was incomplete. Recovery copies remain in the private update workspace: ' . $work . '. Do not delete that folder.',
                0,
                $installError
            );
        }
        throw $installError;
    }
    iq_update_cleanup($work);
    iq_json(['message' => 'Inventory-IQ updated successfully. Reloading the application…', 'version' => $latest]);
} catch (Throwable $error) {
    if (isset($work) && empty($preserveWorkspace)) iq_update_cleanup($work);
    iq_json(['error' => $error->getMessage()], 500);
}
