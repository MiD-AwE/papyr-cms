<?php
declare(strict_types=1);

namespace Papyr\Core;

class NavBuilder
{
    /**
     * Drafts are excluded by default — that is the nav contract. Callers that
     * deliberately show drafts (e.g. the admin's 3D site map) opt in, and get
     * a `draft` flag on each page node so they can render them distinctly.
     */
    public static function tree(array $pages, bool $includeDrafts = false): array
    {
        $tree = [];
        ksort($pages);

        foreach ($pages as $relPath => $page) {
            if (!$includeDrafts && !empty($page['draft'])) continue;

            $parts = explode('/', $relPath);
            self::insert($tree, $parts, $relPath, $page);
        }

        return $tree;
    }

    private static function insert(array &$node, array $parts, string $fullPath, array $page): void
    {
        $part = array_shift($parts);

        if (empty($parts)) {
            $node[$part] = [
                'path'        => $fullPath,
                'title'       => $page['title'] ?? self::humanize($part),
                'cms_managed' => $page['cms_managed'] ?? false,
                'mtime'       => $page['mtime'] ?? null,
                'draft'       => !empty($page['draft']),
                // ADR-005: carried, not acted on. The sort above stays alphabetical
                // for every consumer; only the site's nav.php reorders by pin.
                'tags'        => array_values(array_filter((array) ($page['tags'] ?? []), 'is_string')),
                'pin'         => self::pin($page['pin'] ?? false),
                'is_dir'      => false,
                'children'    => [],
            ];
        } else {
            if (!isset($node[$part])) {
                $node[$part] = [
                    'path'    => '',
                    'title'   => self::humanize($part),
                    'is_dir'  => true,
                    'children' => [],
                ];
            }
            self::insert($node[$part]['children'], $parts, $fullPath, $page);
        }
    }

    /** false | true | 1–99 — anything else in a (hand-edited) manifest reads as no pin. */
    private static function pin(mixed $pin): bool|int
    {
        if ($pin === true) return true;
        if (is_int($pin) && $pin >= 1 && $pin <= 99) return $pin;
        return false;
    }

    private static function humanize(string $name): string
    {
        $name = pathinfo($name, PATHINFO_FILENAME);
        $name = preg_replace('/[-_]+/', ' ', $name) ?? $name;
        return ucwords($name);
    }
}
