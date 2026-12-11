<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * Maildir where Postfix drops the notices of one application (one file per notice, written as the application's user).
 * A notice is deleted once read; one that cannot be processed is set aside in `failed/` and forgotten after some days.
 */
final class Maildir
{
    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return rtrim($this->path, '/');
    }

    /**
     * Notices waiting, oldest first.
     *
     * @return list<string> file paths
     */
    public function waiting(int $limit): array
    {
        $files = array_merge(glob($this->path().'/new/*') ?: [], glob($this->path().'/cur/*') ?: []);
        usort($files, static fn (string $a, string $b): int => basename($a) <=> basename($b));

        return array_slice($files, 0, max(1, $limit));
    }

    public function read(string $file): string
    {
        if (! is_file($file)) {
            throw new \RuntimeException('Not a file: '.basename($file));
        }
        $contents = file_get_contents($file, false, null, 0, DeliveryStatusReport::MAX_BYTES);
        if ($contents === false) {
            throw new \RuntimeException('Unreadable notice: '.basename($file));
        }

        return $contents;
    }

    public function delete(string $file): void
    {
        if (! @unlink($file) && file_exists($file)) {
            throw new \RuntimeException('Cannot delete notice: '.basename($file));
        }
    }

    /** Moves a notice to `failed/`, or deletes it when that is not possible. */
    public function setAside(string $file): void
    {
        $failed = $this->path().'/failed';
        if (! is_dir($failed)) {
            @mkdir($failed, 0770, true);
        }
        if (! @rename($file, $failed.'/'.basename($file))) {
            @unlink($file);
        }
    }

    /** Forgets notices set aside for more than $days days. */
    public function purgeFailed(int $days, ?int $now = null): int
    {
        $limit = ($now ?? time()) - max(1, $days) * 86400;
        $purged = 0;
        foreach (glob($this->path().'/failed/*') ?: [] as $file) {
            if ((int) @filemtime($file) < $limit && @unlink($file)) {
                $purged++;
            }
        }

        return $purged;
    }
}
