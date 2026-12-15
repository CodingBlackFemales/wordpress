<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

/** One physical-file inventory shared by rule generation and request authorization. */
class AttachmentFiles
{
    private static $indexes = [];
    private static $deadline = 0;
    private static $memoryLimit = 0;

    public static function beginBuild()
    {
        $limit = (int) ini_get('max_execution_time');
        // Leave time for serialization and writing the finished rules.
        $seconds = $limit > 0 ? min(20, $limit / 2) : 20;
        self::$deadline = PHP_SAPI === 'cli' && !$limit ? 0 : hrtime(true) + $seconds * 1000000000;
        self::$memoryLimit = wp_convert_hr_to_bytes(ini_get('memory_limit'));
    }

    public static function endBuild()
    {
        self::$deadline = 0;
        self::$memoryLimit = 0;
        self::$indexes = [];
    }

    public static function checkBudget()
    {
        if ((self::$deadline && hrtime(true) >= self::$deadline)
            || (self::$memoryLimit > 0 && memory_get_usage(true) >= self::$memoryLimit * 0.70)
        ) {
            throw new FileRuleBuildLimit('File rules rebuild exceeded its time or memory budget.');
        }
    }

    private static function stem($filename)
    {
        return strtolower(preg_replace('/(?:-e[0-9]+|-scaled|-[0-9]+x[0-9]+|-pdf)+$/i', '', $filename));
    }

    private static function directoryEntries($directory)
    {
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            self::checkBudget();
            $name = $entry->getFilename();
            if ('.' !== $name[0] && '' !== pathinfo($name, PATHINFO_EXTENSION)) {
                yield $name;
            }
        }
    }

    private static function candidates($directory, $stem)
    {
        if (!array_key_exists($directory, self::$indexes)) {
            if (count(self::$indexes) >= 2) {
                array_shift(self::$indexes);
            }

            $index = [];
            $count = 0;
            foreach (self::directoryEntries($directory) as $name) {
                if (++$count > 8192) {
                    // Stream oversized folders instead of keeping a partial index.
                    $index = null;
                    break;
                }
                $index[self::stem(pathinfo($name, PATHINFO_FILENAME))][] = $name;
            }
            self::$indexes[$directory] = $index;
        }

        $index = self::$indexes[$directory];
        if (null === $index) {
            yield from self::directoryEntries($directory);
        } else {
            $names = $index[$stem] ?? [];
            sort($names, SORT_STRING);
            yield from $names;
        }
    }

    public static function relativePath($path)
    {
        if (!is_string($path) || '' === $path || strpbrk($path, "\0\r\n") !== false) {
            return false;
        }
        $path = str_replace('\\', '/', $path);
        if ('/' === $path[0] || preg_match('~(^|/)\.\.?(/|$)|^[a-z]+:~i', $path)) {
            return false;
        }
        return $path;
    }

    public static function paths($id, $guid = '', $discover = true)
    {
        $uploads = FileAccess::getUploadInfo();
        $paths = [];
        $add = static function($file) use (&$paths) {
            if ($file = self::relativePath($file)) {
                $paths[$file] = $file;
            }
        };
        $attached = get_post_meta($id, '_wp_attached_file', true);
        $meta = (array) wp_get_attachment_metadata($id);
        $main = !empty($meta['file']) ? $meta['file'] : $attached;
        $dir = ($main && '.' !== dirname($main)) ? dirname($main) . '/' : '';
        $add($attached);
        $add($main);
        $prefix = trailingslashit($uploads['baseurl']);
        if (!$guid) {
            $guid = get_post_field('guid', $id);
        }
        if (is_string($guid) && 0 === strpos($guid, $prefix)) {
            $add(rawurldecode(substr($guid, strlen($prefix))));
        }
        if (!empty($meta['original_image'])) {
            $add($dir . $meta['original_image']);
        }
        $walk = static function($entries) use (&$walk, $add, $dir) {
            foreach ((array) $entries as $key => $value) {
                if ('file' === $key && is_string($value)) {
                    $add($dir . $value);
                } elseif (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk($meta['sizes'] ?? []);
        $walk($meta['sources'] ?? []);
        $walk(get_post_meta($id, '_wp_attachment_backup_sizes', true));
        if (!$discover) {
            return array_values($paths);
        }
        $extensions = array_map('strtolower', array_map(static function($file) {
            return pathinfo($file, PATHINFO_EXTENSION);
        }, array_values($paths)));
        if (array_intersect($extensions, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'pdf'])) {
            $extensions = array_merge($extensions, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic']);
        }
        // Keep retained files from older edits even when metadata no longer lists them.
        foreach (array_values($paths) as $file) {
            $stem = preg_replace('/(?:-e[0-9]+|-scaled|-[0-9]+x[0-9]+|-pdf)+$/i', '', pathinfo($file, PATHINFO_FILENAME));
            $directory = '.' === dirname($file) ? '' : dirname($file) . '/';
            $absolute = realpath(trailingslashit($uploads['basedir']) . $directory);
            $root = realpath($uploads['basedir']);
            if (!$absolute || !$root || ($absolute !== $root && 0 !== strpos($absolute, $root . DIRECTORY_SEPARATOR))) {
                continue;
            }
            foreach (self::candidates($absolute, strtolower($stem)) as $candidate) {
                self::checkBudget();
                if (in_array(strtolower(pathinfo($candidate, PATHINFO_EXTENSION)), $extensions, true)
                    && preg_match('/^' . preg_quote($stem, '/') . '(?:-e[0-9]+|-scaled|-[0-9]+x[0-9]+|-pdf)*\.[^.]+$/i', basename($candidate))) {
                    $add($directory . basename($candidate));
                }
            }
        }
        return array_values($paths);
    }

    /** Match only requested stems while streaming each physical directory once. */
    private static function discoverByDirectory(array $paths_by_id)
    {
        $uploads = FileAccess::getUploadInfo();
        $root = realpath($uploads['basedir']);
        if (!$root) {
            return $paths_by_id;
        }

        $directories = [];
        $resolved = [];
        foreach ($paths_by_id as $id => $paths) {
            self::checkBudget();
            $extensions = [];
            foreach ($paths as $path) {
                $extensions[strtolower(pathinfo($path, PATHINFO_EXTENSION))] = true;
            }
            $images = array_fill_keys(['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic'], true);
            if (isset($extensions['pdf']) || array_intersect_key($extensions, $images)) {
                $extensions += $images;
            }

            foreach ($paths as $path) {
                $directory = dirname($path);
                if (!array_key_exists($directory, $resolved)) {
                    $resolved[$directory] = realpath($root . DIRECTORY_SEPARATOR . $directory);
                }
                $absolute = $resolved[$directory];
                if (!$absolute || ($absolute !== $root && strpos($absolute, $root . DIRECTORY_SEPARATOR) !== 0)) {
                    continue;
                }
                $stem = self::stem(pathinfo($path, PATHINFO_FILENAME));
                $directories[$absolute][$stem][$directory][$id] = $extensions;
            }
        }

        foreach ($directories as $absolute => $stems) {
            foreach (self::directoryEntries($absolute) as $name) {
                $stem = self::stem(pathinfo($name, PATHINFO_FILENAME));
                if (!isset($stems[$stem])) {
                    continue;
                }
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                foreach ($stems[$stem] as $directory => $attachments) {
                    $path = self::relativePath(('.' === $directory ? '' : $directory . '/') . $name);
                    if (!$path) {
                        continue;
                    }
                    foreach ($attachments as $id => $extensions) {
                        self::checkBudget();
                        if (isset($extensions[$extension])) {
                            $paths_by_id[$id][] = $path;
                        }
                    }
                }
            }
        }

        return $paths_by_id;
    }

    public static function inventory($rows, &$explicit = null, &$saved_paths = null, $save_paths = false)
    {
        self::$indexes = [];
        global $wpdb;
        // Include public attachments so a guessed variant cannot capture another upload.
        $protected = array_column((array) $rows, null, 'ID');
        $protected_ids = array_fill_keys(array_keys($protected), true);
        $explicit = [];
        $paths_by_id = [];
        $lastId = 0;
        do {
            self::checkBudget();
            $batch = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current attachment ownership in bounded batches.
                "SELECT ID, guid FROM $wpdb->posts WHERE post_type = 'attachment' AND ID > %d ORDER BY ID LIMIT 100",
                $lastId
            ));
            if ($wpdb->last_error || !is_array($batch)) {
                throw new \RuntimeException('Unable to read attachment ownership. Existing file rules were not replaced.');
            }
            if (!$batch) {
                break;
            }
            $lastId = (int) end($batch)->ID;
            $uncached = [];
            foreach ($batch as $row) {
                wp_cache_get($row->ID, 'post_meta', false, $found);
                if (!$found) {
                    $uncached[] = $row->ID;
                }
            }
            update_meta_cache('post', array_column($batch, 'ID'));
            foreach ($batch as $row) {
                self::checkBudget();
                $guid = isset($protected[$row->ID]) ? $protected[$row->ID]->guid : $row->guid;
                unset($protected[$row->ID]);
                $paths = self::paths($row->ID, $guid, false);
                if ($save_paths || isset($protected_ids[$row->ID])) {
                    $paths_by_id[$row->ID] = $paths;
                }
                foreach ($paths as $path) {
                    $explicit[$path] = isset($explicit[$path]) && $explicit[$path] !== (int) $row->ID ? 0 : (int) $row->ID;
                }
            }
            // Do not retain the entire media library's metadata in this request's cache.
            foreach ($uncached as $id) {
                wp_cache_delete($id, 'post_meta');
            }
        } while (count($batch) === 100);

        // Preserve explicit ownership for rows supplied by the protected attachment filter.
        foreach ($protected as $row) {
            self::checkBudget();
            $paths_by_id[$row->ID] = self::paths($row->ID, $row->guid, false);
            foreach ($paths_by_id[$row->ID] as $path) {
                $explicit[$path] = isset($explicit[$path]) && $explicit[$path] !== (int) $row->ID ? 0 : (int) $row->ID;
            }
        }

        $paths_by_id = self::discoverByDirectory($paths_by_id);
        if ($save_paths) {
            $saved_paths = $paths_by_id;
        }

        $owners = [];
        foreach ($rows as $row) {
            self::checkBudget();
            if ('0' === (string) get_post_meta($row->ID, '_pp_file_filtering', true)) {
                continue;
            }
            foreach ($paths_by_id[$row->ID] ?? [] as $path) {
                if (array_key_exists($path, $explicit)) {
                    // Explicit metadata wins over guesses. A genuinely shared path stays denied.
                    if ($explicit[$path] && $explicit[$path] !== (int) $row->ID) {
                        continue;
                    }
                    $owners[$path] = $explicit[$path];
                    continue;
                }
                // A duplicate row never creates an alternative authorization path.
                $owners[$path] = isset($owners[$path]) && $owners[$path] !== (int) $row->ID ? 0 : (int) $row->ID;
            }
        }
        self::checkBudget();
        return $owners;
    }
}

class FileRuleBuildLimit extends \RuntimeException
{
}
