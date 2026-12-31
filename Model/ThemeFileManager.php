<?php

namespace Magepow\Theme\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Theme\Model\Theme;
use Magepow\Theme\Model\Exception\FileConflictException;

/**
 * Safe read/write access to source files of a frontend theme.
 */
class ThemeFileManager
{
    public const MAX_FILE_SIZE = 2097152;
    private const KEEP_BACKUPS = 20;

    private const ALLOWED_EXTENSIONS = [
        'xml',
        'phtml',
        'php',
        'html',
        'htm',
        'css',
        'less',
        'scss',
        'js',
        'json',
        'csv',
        'txt',
        'md',
        'svg'
    ];

    private const IGNORED_NAMES = [
        '.git',
        '.svn',
        'node_modules',
        'vendor'
    ];

    private const PROTECTED_THEMES = [
        'Magento/blank',
        'Magento/luma',
        'Magento/backend',
        'Alothemes/framework'
    ];

    private const LANGUAGE_BY_EXTENSION = [
        'xml' => 'xml',
        'svg' => 'xml',
        'phtml' => 'application/x-httpd-php',
        'php' => 'application/x-httpd-php',
        'html' => 'htmlmixed',
        'htm' => 'htmlmixed',
        'css' => 'css',
        'less' => 'text/x-less',
        'scss' => 'text/x-scss',
        'js' => 'javascript',
        'json' => 'application/json',
        'md' => 'markdown'
    ];

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var FileDriver
     */
    private $driver;

    /**
     * @var ComponentRegistrar
     */
    private $componentRegistrar;

    public function __construct(
        Filesystem $filesystem,
        FileDriver $driver,
        ComponentRegistrar $componentRegistrar
    ) {
        $this->filesystem = $filesystem;
        $this->driver = $driver;
        $this->componentRegistrar = $componentRegistrar;
    }

    /**
     * Default Magento themes and themes installed outside app/design/frontend are read-only.
     */
    public function isThemeReadOnly(Theme $theme): bool
    {
        $themePath = (string)$theme->getThemePath();
        if (in_array($themePath, self::PROTECTED_THEMES, true) || strpos($themePath, 'Magento/') === 0) {
            return true;
        }

        try {
            $root = $this->getThemeRoot($theme);
            $frontendBase = $this->getFrontendBase();
        } catch (LocalizedException $e) {
            return true;
        }

        return !$this->isPathInside($root, $frontendBase);
    }

    /**
     * @return array{path: string, entries: array}
     * @throws LocalizedException
     */
    public function listDirectory(Theme $theme, string $relativePath = ''): array
    {
        $root = $this->getThemeRoot($theme);
        $relativePath = $this->normalizeRelativePath($relativePath, true);
        $directory = $relativePath === ''
            ? $root
            : $this->resolveExistingPath($theme, $relativePath, true)['absolute'];

        try {
            $paths = $this->driver->readDirectory($directory);
        } catch (\Exception $e) {
            throw new LocalizedException(
                __('Unable to read directory "%1".', $relativePath === '' ? '/' : $relativePath),
                $e
            );
        }

        $entries = [];
        foreach ($paths as $fullPath) {
            $name = basename($fullPath);
            if ($name === '' || $name[0] === '.' || $this->isIgnoredName($name) || is_link($fullPath)) {
                continue;
            }

            $entryRelative = $relativePath === '' ? $name : $relativePath . '/' . $name;

            if ($this->driver->isDirectory($fullPath)) {
                $entries[] = [
                    'name' => $name,
                    'path' => $entryRelative,
                    'type' => 'dir',
                    'editable' => false
                ];
                continue;
            }

            if (!$this->driver->isFile($fullPath)) {
                continue;
            }

            try {
                $stat = $this->driver->stat($fullPath);
            } catch (\Exception $e) {
                continue;
            }

            $size = isset($stat['size']) ? (int)$stat['size'] : 0;
            $entries[] = [
                'name' => $name,
                'path' => $entryRelative,
                'type' => 'file',
                'editable' => $this->isEditableFile($entryRelative) && $size <= self::MAX_FILE_SIZE,
                'size' => $size
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'dir' ? -1 : 1;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return [
            'path' => $relativePath,
            'entries' => $entries
        ];
    }

    /**
     * @return array
     * @throws LocalizedException
     */
    public function readFile(Theme $theme, string $relativePath): array
    {
        $resolved = $this->resolveExistingPath($theme, $relativePath, false);
        $path = $resolved['absolute'];

        if (!$this->isEditableFile($resolved['relative'])) {
            throw new LocalizedException(__('This file type cannot be edited in the browser.'));
        }

        try {
            $stat = $this->driver->stat($path);
            $size = isset($stat['size']) ? (int)$stat['size'] : 0;
            if ($size > self::MAX_FILE_SIZE) {
                throw new LocalizedException(
                    __('This file is too large to edit (maximum %1 MB).', self::MAX_FILE_SIZE / 1048576)
                );
            }

            if (!$this->driver->isReadable($path)) {
                throw new LocalizedException(__('The file is not readable by the web server.'));
            }

            $content = $this->driver->fileGetContents($path);
        } catch (LocalizedException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new LocalizedException(__('Unable to read file "%1".', $relativePath), $e);
        }

        if (strlen($content) > self::MAX_FILE_SIZE) {
            throw new LocalizedException(
                __('This file is too large to edit (maximum %1 MB).', self::MAX_FILE_SIZE / 1048576)
            );
        }
        if (!$this->isTextContent($content)) {
            throw new LocalizedException(__('This file is not a valid UTF-8 text file.'));
        }

        $mtime = isset($stat['mtime']) ? (int)$stat['mtime'] : 0;

        return [
            'path' => $resolved['relative'],
            'content' => $content,
            'language' => $this->getLanguage($resolved['relative']),
            'language_label' => $this->getLanguageLabel($resolved['relative']),
            'mtime' => $mtime,
            'size' => strlen($content),
            'hash' => hash('sha256', $content),
            'writable' => !$this->isThemeReadOnly($theme)
                && $this->driver->isWritable($path)
                && $this->driver->isWritable(dirname($path))
        ];
    }

    /**
     * @return array
     * @throws LocalizedException
     */
    public function saveFile(Theme $theme, string $relativePath, string $content, string $expectedHash): array
    {
        if ($this->isThemeReadOnly($theme)) {
            throw new LocalizedException(__('This theme is read-only and cannot be modified.'));
        }

        $resolved = $this->resolveExistingPath($theme, $relativePath, false);
        $path = $resolved['absolute'];

        if (!$this->isEditableFile($resolved['relative'])) {
            throw new LocalizedException(__('This file type cannot be edited in the browser.'));
        }
        if (strlen($content) > self::MAX_FILE_SIZE) {
            throw new LocalizedException(
                __('The content is too large to save (maximum %1 MB).', self::MAX_FILE_SIZE / 1048576)
            );
        }
        if (!$this->isTextContent($content)) {
            throw new LocalizedException(__('The content is not valid UTF-8 text.'));
        }
        if (!$this->driver->isWritable($path) || !$this->driver->isWritable(dirname($path))) {
            throw new LocalizedException(__('The file or its directory is not writable by the web server.'));
        }

        try {
            $currentContent = $this->driver->fileGetContents($path);
        } catch (\Exception $e) {
            throw new LocalizedException(__('Unable to read the current file before saving.'), $e);
        }

        $currentHash = hash('sha256', $currentContent);
        if ($expectedHash === '' || !hash_equals($currentHash, $expectedHash)) {
            throw new FileConflictException(
                __('The file was changed on disk after it was opened. Reload it before saving.')
            );
        }

        try {
            $stat = $this->driver->stat($path);
            $mode = isset($stat['mode']) ? ((int)$stat['mode'] & 0777) : 0;
        } catch (\Exception $e) {
            $mode = 0;
        }

        $this->createBackup($theme, $resolved['relative'], $path);

        $temporaryPath = dirname($path) . DIRECTORY_SEPARATOR
            . '.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            $bytesWritten = $this->driver->filePutContents($temporaryPath, $content, LOCK_EX);
            if ($bytesWritten !== strlen($content)) {
                throw new LocalizedException(__('The file could not be written completely.'));
            }

            $this->driver->rename($temporaryPath, $path);
            $temporaryPath = null;

            if ($mode) {
                try {
                    $this->driver->changePermissions($path, $mode);
                } catch (\Exception $permissionError) {
                    // Keep the default permissions if chmod is not permitted.
                }
            }
        } catch (LocalizedException $e) {
            $this->removeTemporaryFile($temporaryPath);
            throw $e;
        } catch (\Exception $e) {
            $this->removeTemporaryFile($temporaryPath);
            throw new LocalizedException(__('Unable to save file "%1".', $relativePath), $e);
        }

        clearstatcache(true, $path);

        return $this->readFile($theme, $resolved['relative']);
    }

    private function createBackup(Theme $theme, string $relativePath, string $sourcePath): void
    {
        try {
            $varPath = rtrim(
                $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR)->getAbsolutePath(),
                DIRECTORY_SEPARATOR
            );
            $backupDirectory = $varPath . DIRECTORY_SEPARATOR . 'magepow_theme'
                . DIRECTORY_SEPARATOR . 'backups'
                . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string)$theme->getThemePath());

            $relativeDirectory = dirname($relativePath);
            if ($relativeDirectory !== '.' && $relativeDirectory !== '') {
                $backupDirectory .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
            }

            $this->driver->createDirectory($backupDirectory, 0775);

            $fileName = basename($relativePath);
            $backupFile = $backupDirectory . DIRECTORY_SEPARATOR . $fileName . '.'
                . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.bak';

            $this->driver->copy($sourcePath, $backupFile);
            $this->pruneBackups($backupDirectory, $fileName);
        } catch (\Exception $e) {
            throw new LocalizedException(
                __('Unable to create a backup before saving "%1".', $relativePath),
                $e
            );
        }
    }

    private function pruneBackups(string $backupDirectory, string $fileName): void
    {
        try {
            $files = $this->driver->readDirectory($backupDirectory);
        } catch (\Exception $e) {
            return;
        }

        $prefix = $fileName . '.';
        $backups = [];
        foreach ($files as $file) {
            $baseName = basename($file);
            if (strpos($baseName, $prefix) === 0 && substr($baseName, -4) === '.bak') {
                $backups[] = $file;
            }
        }

        sort($backups);
        while (count($backups) > self::KEEP_BACKUPS) {
            $oldest = array_shift($backups);
            try {
                $this->driver->deleteFile($oldest);
            } catch (\Exception $e) {
                continue;
            }
        }
    }

    private function removeTemporaryFile(?string $temporaryPath): void
    {
        if ($temporaryPath === null) {
            return;
        }

        try {
            if ($this->driver->isExists($temporaryPath)) {
                $this->driver->deleteFile($temporaryPath);
            }
        } catch (\Exception $e) {
            // Nothing else can be done if temp file cleanup fails.
        }
    }

    /**
     * @return array{root: string, relative: string, absolute: string}
     * @throws LocalizedException
     */
    private function resolveExistingPath(Theme $theme, string $relativePath, bool $expectDirectory): array
    {
        $root = $this->getThemeRoot($theme);
        $relativePath = $this->normalizeRelativePath($relativePath, $expectDirectory);

        if ($relativePath === '' && !$expectDirectory) {
            throw new LocalizedException(__('A file path is required.'));
        }

        $currentPath = $root;
        if ($relativePath !== '') {
            foreach (explode('/', $relativePath) as $segment) {
                $currentPath .= DIRECTORY_SEPARATOR . $segment;
                if (is_link($currentPath)) {
                    throw new LocalizedException(__('Symbolic links cannot be accessed from the theme editor.'));
                }
            }
        }

        $realPath = $this->driver->getRealPath($currentPath);
        if ($realPath === false || !$this->isPathInside($realPath, $root)) {
            throw new LocalizedException(__('The requested path does not exist inside this theme.'));
        }

        if ($expectDirectory) {
            if (!$this->driver->isDirectory($realPath)) {
                throw new LocalizedException(__('The requested path is not a directory.'));
            }
        } elseif (!$this->driver->isFile($realPath)) {
            throw new LocalizedException(__('The requested path is not a file.'));
        }

        return [
            'root' => $root,
            'relative' => $relativePath,
            'absolute' => $realPath
        ];
    }

    /**
     * @throws LocalizedException
     */
    private function getThemeRoot(Theme $theme): string
    {
        $themePath = trim((string)$theme->getThemePath());
        if ($themePath === '' || !preg_match('/^[A-Za-z0-9_-]+\\/[A-Za-z0-9_-]+$/', $themePath)) {
            throw new LocalizedException(__('The theme has an invalid theme path.'));
        }

        $frontendBase = $this->getFrontendBase();
        $candidate = $frontendBase . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $themePath);
        $root = $this->driver->getRealPath($candidate);

        if ($root !== false && $this->driver->isDirectory($root) && $this->isPathInside($root, $frontendBase)) {
            return $root;
        }

        $registeredPath = $this->componentRegistrar->getPath(
            ComponentRegistrar::THEME,
            'frontend/' . $themePath
        );
        if (is_string($registeredPath) && $registeredPath !== '') {
            $root = $this->driver->getRealPath($registeredPath);
            if ($root !== false && $this->driver->isDirectory($root)) {
                return $root;
            }
        }

        throw new LocalizedException(__('The theme directory "%1" was not found.', $themePath));
    }

    /**
     * @throws LocalizedException
     */
    private function getFrontendBase(): string
    {
        $appPath = rtrim(
            $this->filesystem->getDirectoryRead(DirectoryList::APP)->getAbsolutePath(),
            DIRECTORY_SEPARATOR
        );
        $frontendBase = $this->driver->getRealPath(
            $appPath . DIRECTORY_SEPARATOR . 'design' . DIRECTORY_SEPARATOR . 'frontend'
        );
        if ($frontendBase === false) {
            throw new LocalizedException(__('The Magento frontend design directory was not found.'));
        }

        return $frontendBase;
    }

    /**
     * @throws LocalizedException
     */
    private function normalizeRelativePath(string $relativePath, bool $allowEmpty): string
    {
        if ($relativePath === '') {
            if ($allowEmpty) {
                return '';
            }
            throw new LocalizedException(__('A file path is required.'));
        }

        if ($relativePath[0] === '/'
            || strpos($relativePath, '\\') !== false
            || strpos($relativePath, "\0") !== false
            || preg_match('/[\x00-\x1F\x7F]/', $relativePath)
        ) {
            throw new LocalizedException(__('The requested path is not valid.'));
        }

        $segments = explode('/', $relativePath);
        foreach ($segments as $segment) {
            if ($segment === ''
                || $segment === '.'
                || $segment === '..'
                || $segment[0] === '.'
                || $this->isIgnoredName($segment)
            ) {
                throw new LocalizedException(__('The requested path is not valid.'));
            }
        }

        return implode('/', $segments);
    }

    private function isIgnoredName(string $name): bool
    {
        return in_array(strtolower($name), self::IGNORED_NAMES, true);
    }

    private function isPathInside(string $path, string $root): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);

        return $path === $root || strpos($path, $root . DIRECTORY_SEPARATOR) === 0;
    }

    private function isEditableFile(string $relativePath): bool
    {
        $extension = strtolower((string)pathinfo($relativePath, PATHINFO_EXTENSION));

        return in_array($extension, self::ALLOWED_EXTENSIONS, true);
    }

    private function isTextContent(string $content): bool
    {
        return strpos($content, "\0") === false && preg_match('//u', $content) === 1;
    }

    public function getLanguage(string $relativePath): ?string
    {
        $extension = strtolower((string)pathinfo($relativePath, PATHINFO_EXTENSION));

        return self::LANGUAGE_BY_EXTENSION[$extension] ?? null;
    }

    public function getLanguageLabel(string $relativePath): string
    {
        $extension = strtolower((string)pathinfo($relativePath, PATHINFO_EXTENSION));

        switch ($extension) {
            case 'xml':
                return (string)__('XML');
            case 'svg':
                return (string)__('SVG / XML');
            case 'phtml':
                return (string)__('PHP / PHTML');
            case 'php':
                return (string)__('PHP');
            case 'html':
            case 'htm':
                return (string)__('HTML');
            case 'css':
                return (string)__('CSS');
            case 'less':
                return (string)__('LESS');
            case 'scss':
                return (string)__('SCSS');
            case 'js':
                return (string)__('JavaScript');
            case 'json':
                return (string)__('JSON');
            case 'csv':
                return (string)__('CSV');
            case 'md':
                return (string)__('Markdown');
            default:
                return (string)__('Plain Text');
        }
    }
}
