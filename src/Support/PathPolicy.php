<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Support;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Redacted;

/**
 * How filesystem paths appear in snapshots. Paths under the declared project root are shown relative to it with "/"
 * separators; any other path (home directories, vendor caches, system folders) is redacted. Without a project root
 * every path is redacted.
 */
final class PathPolicy
{
    private readonly ?string $root;

    public function __construct(?string $projectRoot = null)
    {
        if ($projectRoot === null) {
            $this->root = null;

            return;
        }
        $real = realpath($projectRoot);
        if ($real === false || !is_dir($real)) {
            throw new InvalidConfigurationException('The project root must be an existing directory.');
        }
        $this->root = rtrim(str_replace('\\', '/', $real), '/');
    }

    public function display(string $path): string|Redacted
    {
        if ($this->root === null) {
            return new Redacted('path_without_project_root');
        }
        $real = realpath($path);
        $candidate = str_replace('\\', '/', $real === false ? $path : $real);
        $prefix = $this->root . '/';
        $matches = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp($candidate, $prefix, strlen($prefix)) === 0
            : str_starts_with($candidate, $prefix);
        if (!$matches || str_contains(substr($candidate, strlen($prefix)), '..')) {
            return new Redacted('path_outside_project_root');
        }

        return substr($candidate, strlen($prefix));
    }

    public function root(): ?string
    {
        return $this->root;
    }
}
